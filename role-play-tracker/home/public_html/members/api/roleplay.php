<?php
declare(strict_types=1);

/**
 * Role Play Tracker (members only). Every call is checked against the Cloudflare login, the tool tick and the team tree.
 *   GET                              overview: me, criteria, topics, who I can score, my own results, my team, outside scores waiting for me
 *   GET  ?agent=N                    one agent: every topic they started, sessions, weakest skill   (the agent, their uplines, the super admin)
 *   GET  ?session=N                  one session with every evaluation side by side
 *   GET  ?find=1&agent_id&topic_id&date    sessions I could join instead of starting a new one
 *   POST {action:'topic_check', agent_id, topic_id}                          warning when moving on with another topic not passed
 *   POST {action:'add_evaluation', agent_id, topic_id, date, session_id?, scores, notes?, comment?, takeaway?}
 *   POST {action:'update_evaluation'|'delete_evaluation', id, ...}           the evaluator who wrote it, or the super admin
 *   POST {action:'confirm'|'reject', id}                                     an outside evaluation: the agent's uplines or the super admin
 *   POST {action:'set_reflection', session_id, text}                         the agent only
 *   POST {action:'create_invite', session_id} | {action:'revoke_invite', id} the agent, their uplines, the super admin (at most 3 evaluators per session)
 *   POST {action:'request_outside', topic_id, date, agent_id?}               makes the session and the outside link together (the agent for themselves, or a leader for an agent)
 *   POST {action:'set_recruiter', intern_id, recruiter_id}                   who took an intern in (0 = nobody); any leader or the super admin
 *   POST {action:'save_rubric', skills, pass_mark} | {action:'topic_add', name} | {action:'topic_rename', id, name} | {action:'topic_active', id, active}   super admin
 */
require_once __DIR__ . '/../../../private/bootstrap.php';
require_once __DIR__ . '/../../../private/lib/tools.php';
require_once __DIR__ . '/../../../private/lib/roleplay.php';

[$config, $pdo, $me] = boot_member_request();

try {
    if (!can_use_tool($pdo, $me, RP_TOOL_KEY)) {
        throw new HttpError(403, "You don't have access to the Role Play Tracker.");
    }
    $map = rp_apply_intern_links($pdo, load_member_map($pdo));
    $self = $map[(int)$me['id']] ?? $me;
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        if ((int)($_GET['session'] ?? 0) > 0) {
            json_response(200, rp_session_view($pdo, $map, $self, (int)$_GET['session']));
        }
        if ((int)($_GET['agent'] ?? 0) > 0) {
            json_response(200, rp_agent_detail($pdo, $map, $self, (int)$_GET['agent']));
        }
        if (($_GET['find'] ?? '') === '1') {
            json_response(200, ['sessions' => rp_find_sessions($pdo, $map, $self, (int)($_GET['agent_id'] ?? 0), (int)($_GET['topic_id'] ?? 0), (string)($_GET['date'] ?? ''))]);
        }
        json_response(200, rp_overview($pdo, $map, $self));
    }
    if ($method !== 'POST') {
        throw new HttpError(405, 'Method not allowed.');
    }
    $in = json_body();
    $action = (string)($in['action'] ?? '');
    $id = (int)($in['id'] ?? 0);

    switch ($action) {
        case 'topic_check':
            rp_require_can_score($map, $self, (int)($in['agent_id'] ?? 0));
            json_response(200, ['warning' => rp_new_topic_warning($pdo, (int)$in['agent_id'], (int)($in['topic_id'] ?? 0))]);
        case 'add_evaluation':
            json_response(200, rp_add_evaluation($pdo, $map, $self, $in));
        case 'update_evaluation':
            json_response(200, rp_update_evaluation($pdo, $map, $self, $id, $in));
        case 'delete_evaluation':
            json_response(200, rp_delete_evaluation($pdo, $map, $self, $id));
        case 'confirm':
        case 'reject':
            json_response(200, rp_decide_evaluation($pdo, $map, $self, $id, $action === 'confirm'));
        case 'set_reflection':
            json_response(200, ['reflection' => rp_set_reflection($pdo, $self, (int)($in['session_id'] ?? 0), $in['text'] ?? '')]);
        case 'create_invite':
            json_response(200, rp_create_invite($pdo, $config, $map, $self, (int)($in['session_id'] ?? 0)));
        case 'revoke_invite':
            rp_revoke_invite($pdo, $map, $self, $id);
            json_response(200, ['revoked' => true]);
        case 'request_outside':
            json_response(200, rp_start_outside($pdo, $config, $map, $self, $in));
        case 'set_recruiter':
            json_response(200, rp_set_recruiter($pdo, $map, $self, (int)($in['intern_id'] ?? 0), (int)($in['recruiter_id'] ?? 0)));
        case 'save_rubric':
            json_response(200, ['rubric' => rp_save_rubric($pdo, $self, $in)]);
        case 'topic_add':
            json_response(200, ['topics' => rp_topic_add($pdo, $self, $in['name'] ?? '')]);
        case 'topic_rename':
            json_response(200, ['topics' => rp_topic_rename($pdo, $self, $id, $in['name'] ?? '')]);
        case 'topic_active':
            json_response(200, ['topics' => rp_topic_set_active($pdo, $self, $id, !empty($in['active']))]);
        default:
            throw new HttpError(400, 'Unknown action.');
    }
} catch (HttpError $e) {
    json_response($e->status, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('roleplay.php: ' . $e->getMessage());
    json_response(500, ['error' => 'Server error.']);
}
