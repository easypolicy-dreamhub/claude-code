<?php
declare(strict_types=1);
/** Shared by the tests: builds a throwaway SQLite database from the REAL schema file, with a small team tree. */

function rp_sqlite_from_mysql(string $sql): array
{
    $sql = preg_replace('/^--.*$/m', '', $sql) ?? '';
    preg_match_all('/CREATE TABLE IF NOT EXISTS (\w+) \((.*?)\n\)\s*ENGINE[^;]*;/s', $sql, $m, PREG_SET_ORDER);
    $out = [];
    foreach ($m as [, $table, $body]) {
        $cols = [];
        $idx = [];
        foreach (explode("\n", $body) as $line) {
            $line = rtrim(trim($line), ',');
            if ($line === '' || str_starts_with($line, 'PRIMARY KEY')) {
                continue;
            }
            if (preg_match('/^UNIQUE KEY (\w+) \((.+)\)$/', $line, $k)) {
                $idx[] = "CREATE UNIQUE INDEX IF NOT EXISTS {$k[1]} ON $table ({$k[2]})";
            } elseif (preg_match('/^KEY (\w+) \((.+)\)$/', $line, $k)) {
                $idx[] = "CREATE INDEX IF NOT EXISTS {$k[1]} ON $table ({$k[2]})";
            } elseif (preg_match('/^(\w+)\s+INT UNSIGNED NOT NULL AUTO_INCREMENT$/', $line, $c)) {
                $cols[] = "{$c[1]} INTEGER PRIMARY KEY AUTOINCREMENT";
            } else {
                $cols[] = $line;
            }
        }
        $out[] = "CREATE TABLE IF NOT EXISTS $table (\n  " . implode(",\n  ", $cols) . "\n)";
        array_push($out, ...$idx);
    }
    return $out;
}

function rp_test_db(string $dsn = 'sqlite::memory:'): PDO
{
    $pdo = new PDO($dsn, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('CREATE TABLE IF NOT EXISTS members (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT, name TEXT, rank_label TEXT DEFAULT "agent", upline_id INTEGER NULL,
        is_admin INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, is_suspended INTEGER DEFAULT 0, member_type TEXT DEFAULT "team", whatsapp TEXT NULL, is_team_admin INTEGER DEFAULT 0, referral_code TEXT)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS tool_access (member_id INTEGER, tool_key TEXT)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, actor_id INTEGER NULL, action TEXT, subject_id INTEGER NULL, detail TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    foreach (['roleplay_schema.sql', 'roleplay_schema_update1.sql'] as $f) {
        foreach (rp_sqlite_from_mysql((string)file_get_contents(__DIR__ . '/../home/private/sql/' . $f)) as $stmt) {
            $pdo->exec($stmt);
        }
    }
    return $pdo;
}

/** The test team. [id, name, type, rank, upline, is_admin, active] */
function rp_test_members(PDO $pdo): void
{
    $rows = [
        [1, 'Owner', 'admin', 'group_manager', null, 1, 1],     // super admin
        [2, 'Gina GM', 'team', 'group_manager', 1, 0, 1],
        [3, 'Uma UM', 'team', 'unit_manager', 2, 0, 1],
        [4, 'Ahmad', 'team', 'agent', 3, 0, 1],                   // an agent who has Ivy below him: an unofficial leader
        [5, 'Sharon', 'team', 'agent', 3, 0, 1],
        [6, 'Ivy Intern', 'intern', 'agent', 4, 0, 1],
        [7, 'Quintus UM', 'team', 'unit_manager', 1, 0, 1],       // another branch: not above Sharon
        [8, 'Sam', 'team', 'agent', 7, 0, 1],
        [9, 'Tess Tester', 'tester', 'agent', 7, 0, 1],
        [10, 'Gone Agent', 'team', 'agent', 3, 0, 0],             // removed
        [11, 'Tom Training', 'training', 'agent', 7, 0, 1],
    ];
    $st = $pdo->prepare('INSERT INTO members (id, name, email, member_type, rank_label, upline_id, is_admin, is_active) VALUES (?,?,?,?,?,?,?,?)');
    foreach ($rows as [$id, $name, $type, $rank, $up, $adm, $act]) {
        $st->execute([$id, $name, strtolower(explode(' ', $name)[0]) . '@test.local', $type, $rank, $up, $adm, $act]);
    }
}
