<?php
// LOCAL TESTING ONLY. Stands in for the real private/bootstrap.php of the members system.
// Same contract as the real one (as used by agency-report/photos.php): returns [$config, $pdo, $me] and ends
// the request itself with 401/403 for signed-out people and for writes that do not come from the site.
function dev_users(): array
{
    // Same shape as the real members row after authenticate_member(): ints for id / is_admin / is_active / is_team_admin.
    $row = fn(int $id, string $email, string $name, int $admin = 0, int $team = 0) =>
        ['id' => $id, 'email' => $email, 'name' => $name, 'is_admin' => $admin, 'is_active' => 1, 'is_team_admin' => $team, 'upline_id' => null];
    return [
        'alan'      => $row(11, 'alan@example.com', 'Alan'),
        'brenda'    => $row(12, 'brenda@example.com', 'Brenda'),
        'carol'     => $row(13, 'carol@example.com', 'Carol'),
        'erin'      => $row(14, 'erin@example.com', 'Erin'),
        'dora'      => $row(16, 'dora@example.com', 'Dora'),
        'fred'      => $row(19, 'fred@example.com', 'Fred'),
        'teamadmin' => $row(15, 'ta@example.com', 'Team Admin', 0, 1),
        'notool'    => $row(17, 'nt@example.com', 'No Tool'),
        'boss'      => $row(1, 'boss@example.com', 'Boss', 1),
        'gone'      => ['is_active' => 0] + $row(18, 'gone@example.com', 'Gone', 1),
    ];
}
/** A tiny SQLite stand-in for the members database (members table + tool ticks), built fresh for each request. */
function dev_pdo(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('CREATE TABLE members (id INTEGER PRIMARY KEY, email TEXT, name TEXT, upline_id INTEGER NULL, is_admin INTEGER, is_active INTEGER, is_team_admin INTEGER)');
    $pdo->exec('CREATE TABLE tool_access (member_id INTEGER, tool_key TEXT)');
    // Team shape: boss leads carol; carol leads alan and brenda; alan leads dora. erin, teamadmin and notool sit in other teams (nobody above or below them); gone is an inactive member under boss.
    $up = [13 => 1, 11 => 13, 12 => 13, 16 => 11, 18 => 1];
    $ins = $pdo->prepare('INSERT INTO members VALUES (?,?,?,?,?,?,?)');
    foreach (dev_users() as $u) {
        $ins->execute([$u['id'], $u['email'], $u['name'], $up[$u['id']] ?? null, $u['is_admin'], $u['is_active'], $u['is_team_admin']]);
    }
    $tick = $pdo->prepare('INSERT INTO tool_access VALUES (?, ?)');
    foreach (defined('DEV_TICKS') ? DEV_TICKS : [] as $id) {
        $tick->execute([$id, 'hnw-coach']);
    }
    return $pdo;
}
function dev_fail(int $code, string $msg): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    exit(json_encode(['error' => $msg]));
}
function boot_member_request(): array
{
    $u = dev_users()[strtolower($_SERVER['HTTP_X_DEV_USER'] ?? '')] ?? null;
    if (!$u) dev_fail(401, 'sign in');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') dev_fail(403, 'missing header');
        if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) dev_fail(403, 'wrong content type');
        $o = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($o !== '' && strcasecmp(parse_url($o, PHP_URL_HOST) . (($p = parse_url($o, PHP_URL_PORT)) ? ':' . $p : ''), (string) $_SERVER['HTTP_HOST']) !== 0) dev_fail(403, 'wrong origin');
    }
    return [[], dev_pdo(), $u];
}
