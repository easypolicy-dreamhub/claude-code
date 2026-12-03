<?php
// The ONE place where the HNW Coach touches the rest of the members site.
//
// It uses the members system in the private/ folder, the same way photos.php and
// drafts.php do in agency-report: boot_member_request() checks sign-in, the request
// itself, and that the member is active and not paused; can_use_tool() checks the
// "HNW Coach" tool switch in Members & Access. Nobody is listed in this file.

const HNWCOACH_TOOL_KEY = 'hnw-coach';

$GLOBALS['coach_ctx'] = null;

/** Fails closed: anything missing or broken ends the request with a clear message. */
function coach_boot(): array
{
    if ($GLOBALS['coach_ctx'] !== null) {
        return $GLOBALS['coach_ctx'];
    }
    // public_html/members/hnw-coach -> ../../../private (HNWCOACH_PRIVATE_DIR is only ever set by the local test stand-in)
    $private = defined('HNWCOACH_PRIVATE_DIR') ? HNWCOACH_PRIVATE_DIR : dirname(__DIR__, 3) . '/private';
    if (!is_file($private . '/bootstrap.php') || !is_file($private . '/lib/tools.php')) {
        coach_bridge_fail(500, 'members_system_missing');
    }
    require_once $private . '/bootstrap.php';
    require_once $private . '/lib/tools.php';

    $page = defined('HNWCOACH_PAGE');
    if ($page && is_file($private . '/lib/gate.php')) {
        require_once $private . '/lib/gate.php'; // your standard "no access" page: render_denied() and boot_member_page()
    }
    if ($page && function_exists('boot_member_page') && function_exists('render_denied')) {
        // The page: same checks as boot_member_request(), but a proper page instead of JSON, like every other tool page.
        $config = [];
        try {
            [$config, $pdo, $me] = boot_member_page();
        } catch (HttpError $e) {
            render_denied($e->status === 401 ? 401 : 403, $e->status === 401 ? 'Please sign in' : 'No access', $e->getMessage(), $config);
        } catch (Throwable $e) {
            error_log('hnw-coach boot: ' . $e->getMessage());
            render_denied(500, 'Something went wrong', 'Please try again in a moment.', $config);
        }
    } else {
        // The API: ends the request itself (401/403, JSON) if not a signed-in, active, unpaused member,
        // or if a write does not come from this site.
        [$config, $pdo, $me] = boot_member_request();
    }
    try {
        $allowed = can_use_tool($pdo, $me, HNWCOACH_TOOL_KEY);
    } catch (Throwable $e) {
        error_log('hnw-coach access check: ' . $e->getMessage());
        coach_bridge_fail(500, 'The members system could not check your access. Please tell your admin.');
    }
    if (!$allowed) {
        if ($page && function_exists('render_denied')) {
            render_denied(403, "You don't have access to HNW Coach", 'Ask the super admin if you need it.', $config);
        }
        coach_bridge_fail(403, 'Your account does not have the HNW Coach tool switched on. Ask your admin to switch it on in Members & Access.');
    }
    $m = is_array($me) ? $me : [];
    $id = (string) ($m['id'] ?? '');
    if ($id === '') {
        coach_bridge_fail(401, 'Please sign in.');
    }
    $email = strtolower((string) ($m['email'] ?? ''));
    $name = trim((string) ($m['name'] ?? ''));

    // Settings (the Gemini key, the leader's WhatsApp number): a NEW file next to config.php, so config.php itself is never edited.
    $cfg = [];
    $extra = $private . '/hnw-coach-config.php';
    if (is_file($extra)) {
        $x = require $extra;
        if (is_array($x)) {
            $cfg = $x;
        }
    }
    if (is_array($config['hnw_coach'] ?? null)) {
        $cfg += $config['hnw_coach'];
    }
    $GLOBALS['coach_cfg'] = $cfg;

    return $GLOBALS['coach_ctx'] = [
        'id' => $id, // memory is keyed by the signed-in member's id, never by anything the browser sends
        'name' => $name !== '' ? $name : (string) strstr($email, '@', true),
        'raw' => $m,
        'pdo' => $pdo,
    ];
}

/**
 * True only for the SUPER admin: the same rule as tool_is_super() in private/lib/tools.php
 * (is_admin and active). Team admins (is_team_admin) and ordinary members do NOT pass.
 */
function coach_is_super_admin(array $member): bool
{
    $m = $member['raw'];
    return !empty($m['is_admin']) && !empty($m['is_active']);
}

/** Server-side gate for every upload / save / delete / restore / usage action. */
function coach_require_super_admin(array $member): void
{
    if (!coach_is_super_admin($member)) {
        coach_bridge_fail(403, 'Only the super admin can do this.');
    }
}

/** Loads the team-tree helpers (load_member_map, downline_ids) from private/lib/tree.php, once. */
function coach_load_tree(): bool
{
    if (function_exists('load_member_map') && function_exists('downline_ids')) {
        return true;
    }
    $private = defined('HNWCOACH_PRIVATE_DIR') ? HNWCOACH_PRIVATE_DIR : dirname(__DIR__, 3) . '/private';
    if (is_file($private . '/lib/tree.php')) {
        require_once $private . '/lib/tree.php';
    }
    return function_exists('load_member_map') && function_exists('downline_ids');
}

/** Ids of members who have HNW Coach ticked in Members & Access (the super admin always has it). */
function coach_ticked_ids(PDO $pdo): array
{
    try {
        $st = $pdo->prepare('SELECT member_id FROM tool_access WHERE tool_key = ?');
        $st->execute([HNWCOACH_TOOL_KEY]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        error_log('hnw-coach ticked ids: ' . $e->getMessage());
        return [];
    }
}

/**
 * The member plus everyone below them in the upline chain (active people only), as hashed ids for the usage log
 * and a roster of team members who may use the coach (so people who never asked can still be listed).
 * Returns false if the tree cannot be read, or if there is nobody below them and $allowEmpty is false.
 */
function coach_team_scope(array $member, bool $allowEmpty)
{
    $ctx = $GLOBALS['coach_ctx'] ?? null;
    if (!$ctx || !($ctx['pdo'] ?? null) instanceof PDO || !coach_load_tree()) {
        return false;
    }
    try {
        $map = load_member_map($ctx['pdo']);
        $id = (int) $member['id'];
        if (!isset($map[$id])) {
            return false;
        }
        $team = array_values(array_filter(downline_ids($map, $id), fn($i) => !empty($map[$i]['is_active'])));
        if (!$team && !$allowEmpty) {
            return false;
        }
        $ticked = array_flip(coach_ticked_ids($ctx['pdo']));
        $mids = [coach_mid((string) $id)];
        $roster = [];
        foreach ($team as $i) {
            $mids[] = coach_mid((string) $i);
            if (isset($ticked[$i]) || !empty($map[$i]['is_admin'])) {
                $roster[] = ['id' => $i, 'name' => (string) $map[$i]['name']];
            }
        }
        return ['mids' => $mids, 'roster' => $roster];
    } catch (Throwable $e) {
        error_log('hnw-coach team scope: ' . $e->getMessage());
        return false;
    }
}

/**
 * Who may open Usage, and whose questions they may see (the same idea as the Team Activity page: you see yourself
 * and everyone below you in the upline chain, nothing else).
 *   null          = the super admin viewing everyone
 *   array         = a leader, or the super admin on "My team": ['mids' => ..., 'roster' => ...]
 *   false         = nobody under them (or the team tree cannot be read): no Usage. Fails closed.
 * $adminView is 'all' or 'team' and only matters for the super admin.
 */
function coach_usage_scope(array $member, string $adminView = 'all')
{
    if (coach_is_super_admin($member)) {
        return $adminView === 'team' ? coach_team_scope($member, true) : null;
    }
    return coach_team_scope($member, false);
}

/** For the super admin's Usage: everyone who may use the coach, so people who never asked still show up. */
function coach_list_members(): array
{
    $ctx = $GLOBALS['coach_ctx'] ?? null;
    if (!$ctx || !($ctx['pdo'] ?? null) instanceof PDO || !coach_load_tree()) {
        return [];
    }
    try {
        $map = load_member_map($ctx['pdo']);
        $ticked = array_flip(coach_ticked_ids($ctx['pdo']));
        $out = [];
        foreach ($map as $i => $m) {
            if (!empty($m['is_active']) && (isset($ticked[$i]) || !empty($m['is_admin']))) {
                $out[] = ['id' => $i, 'name' => (string) $m['name']];
            }
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

function coach_bridge_fail(int $code, string $message)
{
    http_response_code($code >= 500 ? 424 : $code); // see coach_fail(): hosts may hide the body of 5xx answers
    header('Cache-Control: no-store');
    if (defined('HNWCOACH_PAGE')) { // the page itself (index.php): a readable message instead of raw JSON
        header('Content-Type: text/html; charset=utf-8');
        $m = htmlspecialchars($message === 'members_system_missing' ? 'The members system could not be found. Please tell your admin.' : $message, ENT_QUOTES);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow"><title>HNW Coach</title>'
            . '<link rel="stylesheet" href="/members/e3-toolkit.css"></head><body>'
            . '<div class="e3-bar"><a href="/members/">E3 Toolkit</a><span class="e3-brand">Dream<span>Hub</span> E3</span></div>'
            . '<header class="topbar"><h1>HNW Coach<small>' . $m . '</small></h1></header></body></html>';
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{"error":"Server error"}';
    exit;
}
