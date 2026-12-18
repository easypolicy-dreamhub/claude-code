<?php
declare(strict_types=1);

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/tree.php';
require_once __DIR__ . '/members.php';
require_once __DIR__ . '/mailer.php';

/**
 * Role Play Tracker. Shared by the members tool (public_html/members/api/roleplay.php) and the outside evaluator's
 * public page (public_html/roleplay/api/*). Everything that matters is decided here, on the server: who may score
 * whom, who may see which scores, who may confirm an outside evaluator, and what counts as a pass.
 *
 * Structure: agent -> topic -> session (one role play) -> evaluation (one per evaluator, inside or outside).
 * Tables: rp_topics, rp_rubrics, rp_sessions, rp_evaluations, rp_invites, rp_hits (see private/sql/roleplay_schema.sql).
 * Every time is stored in UTC as 'Y-m-d H:i:s', the same as the rest of the site. Score edits go to audit_log.
 *
 * Function and constant names all start with rp_ / RP_ because other files are loaded into the same request.
 */

const RP_TOOL_KEY = 'role-play-tracker';
const RP_MEMBER_TYPES = ['team', 'admin', 'tester', 'intern', 'training'];   // same list as MEMBER_TYPES in tools.php
const RP_SCORED_TYPES = ['team', 'intern'];       // who can be scored
const RP_SCORER_TYPE = 'team';                    // who can score (and then only if a leader)
const RP_LEADER_RANKS = ['unit_manager', 'group_manager'];   // official leaders (UM, GM). Anyone with an agent below them is an unofficial leader.
const RP_INVITE_DAYS = 7;
const RP_MAX_OPEN_INVITES = 10;
const RP_MAX_EVALUATORS = 3;       // per session: scores (not rejected) plus open outside links
const RP_RATE_LIMIT = 60;          // public requests per address per window
const RP_RATE_WINDOW = 600;        // seconds
const RP_IDLE_DAYS = 30;
const RP_DASHBOARD_PATH = '/members/role-play-tracker/';
const RP_PUBLIC_PATH = '/roleplay/';
const RP_DEFAULT_PASS = 85;
const RP_DEFAULT_TOPICS = ['Income Protection', 'Medical Concept', 'Debt Cancellation', 'General Concept', 'Business Insurance', 'Child Growing Fund', 'Education Planning', 'Retirement Planning', 'Legacy Planning'];
const RP_DEFAULT_SKILLS = [
    ['key' => 'questioning', 'name_en' => 'Questioning', 'name_zh' => '提问', 'max' => 20, 'bands' => [
        ['lo' => 1, 'hi' => 5, 'text' => '没有提问，只是单向沟通而已。'], ['lo' => 6, 'hi' => 10, 'text' => '问题勉强相关，但不吸引人。'],
        ['lo' => 11, 'hi' => 15, 'text' => '问题相关，但可以更有深度。'], ['lo' => 16, 'hi' => 20, 'text' => '问题精准有深度，有启发性，能引发思考。']]],
    ['key' => 'listening', 'name_en' => 'Listening', 'name_zh' => '聆听', 'max' => 20, 'bands' => [
        ['lo' => 1, 'hi' => 5, 'text' => '有听，自顾自说，回应较少。'], ['lo' => 6, 'hi' => 10, 'text' => '能专注聆听，有简单回应。'],
        ['lo' => 11, 'hi' => 15, 'text' => '认真聆听，有适当反馈。'], ['lo' => 16, 'hi' => 20, 'text' => '完全专注，并给予高质量回应。']]],
    ['key' => 'tone', 'name_en' => 'Tone', 'name_zh' => '语调', 'max' => 10, 'bands' => [
        ['lo' => 0, 'hi' => 2, 'text' => '声音清楚但平淡单调。'], ['lo' => 3, 'hi' => 5, 'text' => '语气适中，有些变化。'],
        ['lo' => 6, 'hi' => 8, 'text' => '语速得当，有些感染力。'], ['lo' => 9, 'hi' => 10, 'text' => '语调丰富且具感染力和吸引力，让对方很想继续听。']]],
    ['key' => 'body', 'name_en' => 'Body language', 'name_zh' => '肢体语言', 'max' => 10, 'bands' => [
        ['lo' => 0, 'hi' => 2, 'text' => '少量肢体语言，但不自然。'], ['lo' => 3, 'hi' => 5, 'text' => '有一些自然的手势。'],
        ['lo' => 6, 'hi' => 8, 'text' => '眼神和手势得当，增强表达能力。'], ['lo' => 9, 'hi' => 10, 'text' => '充满自信，肢体语言完美配合。']]],
    ['key' => 'expression', 'name_en' => 'Expression', 'name_zh' => '表达', 'max' => 20, 'bands' => [
        ['lo' => 1, 'hi' => 5, 'text' => '言词清楚，但缺乏重点。'], ['lo' => 6, 'hi' => 10, 'text' => '言词清楚，有一定的条理。'],
        ['lo' => 11, 'hi' => 15, 'text' => '表达流畅，但偏向单向沟通。'], ['lo' => 16, 'hi' => 20, 'text' => '逻辑清晰，生动有力，极具说服力。']]],
    ['key' => 'objection', 'name_en' => 'Objection handling', 'name_zh' => '反对意见处理', 'max' => 20, 'bands' => [
        ['lo' => 1, 'hi' => 5, 'text' => '回避或忽视反对意见。'], ['lo' => 6, 'hi' => 10, 'text' => '回应模糊，无法有效处理。'],
        ['lo' => 11, 'hi' => 15, 'text' => '能够部分处理，但说服力不够。'], ['lo' => 16, 'hi' => 20, 'text' => '从容应对，化解反对意见，并强化自身观点。']]],
];

/* ------------------------------------------------------------------------------------------------ small helpers */

function rp_utc(int $ts): string
{
    return gmdate('Y-m-d H:i:s', $ts);
}

function rp_ts(?string $utc): ?int
{
    return $utc === null || $utc === '' ? null : (int)strtotime($utc . ' UTC');
}

function rp_iso(?string $utc): ?string
{
    $t = rp_ts($utc);
    return $t === null ? null : gmdate('Y-m-d\TH:i:s\Z', $t);
}

function rp_h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function rp_is_super(array $m): bool
{
    return !empty($m['is_admin']) && !empty($m['is_active']);
}

/** Active and not paused. A removed or paused member is never scored and never scores. */
function rp_active(array $m): bool
{
    return !empty($m['is_active']) && empty($m['is_suspended']);
}

function rp_member_type(array $m): string
{
    $t = (string)($m['member_type'] ?? 'team');
    return in_array($t, RP_MEMBER_TYPES, true) ? $t : 'team';
}

function rp_first_name(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    return (string)($parts[0] ?? '');
}

function rp_in(array $ids): string
{
    return implode(',', array_fill(0, count($ids), '?'));
}

/* ------------------------------------------------------------------------------------------------ who may do what */

/** Team members and interns, active, not paused. Admin, tester and training-committee labels alone do not make someone an agent. */
function rp_can_be_scored(array $m): bool
{
    return rp_active($m) && in_array(rp_member_type($m), RP_SCORED_TYPES, true);
}

/** Official leader (UM or GM) or unofficial leader (at least one agent below them), and a Team member. */
function rp_is_leader(array $map, array $m): bool
{
    if (!rp_active($m) || rp_member_type($m) !== RP_SCORER_TYPE) {
        return false;
    }
    if (in_array((string)($m['rank_label'] ?? ''), RP_LEADER_RANKS, true)) {
        return true;
    }
    return downline_ids($map, (int)$m['id']) !== [];
}

/** The super admin, or a leader. */
function rp_can_score_at_all(array $map, array $me): bool
{
    return rp_is_super($me) || rp_is_leader($map, $me);
}

/** May this person score this agent? Same team is enough: they do not need to be the agent's upline. Never yourself. */
function rp_can_score(array $map, array $me, int $agentId): bool
{
    if ($agentId === (int)$me['id'] || !isset($map[$agentId]) || !rp_can_be_scored($map[$agentId])) {
        return false;
    }
    return rp_can_score_at_all($map, $me);
}

function rp_require_can_score(array $map, array $me, int $agentId): void
{
    if ($agentId === (int)$me['id']) {
        throw new HttpError(403, 'You cannot score yourself.');
    }
    if (!isset($map[$agentId]) || !rp_can_be_scored($map[$agentId])) {
        throw new HttpError(422, 'That member cannot be scored. Only active Team members and Interns can.');
    }
    if (!rp_can_score_at_all($map, $me)) {
        throw new HttpError(403, 'Only leaders can score a role play.');
    }
}

/**
 * Interns are outside the team tree on purpose (in every tool), so this tool keeps its own "taken in by" link for them.
 * Adds 'rp_recruiter_id' to those interns. If the table is not there yet the tool still works, without it.
 */
function rp_apply_intern_links(PDO $pdo, array $map): array
{
    try {
        foreach ($pdo->query('SELECT member_id, recruiter_id FROM rp_intern_links')->fetchAll() as $r) {
            $id = (int)$r['member_id'];
            $rec = (int)$r['recruiter_id'];
            if (isset($map[$id], $map[$rec]) && rp_member_type($map[$id]) === 'intern') {
                $map[$id]['rp_recruiter_id'] = $rec;
            }
        }
    } catch (PDOException $e) {
        error_log('roleplay: intern links unavailable: ' . $e->getMessage());
    }
    return $map;
}

/** Who took this intern in (an active member), or null. Only interns have one. */
function rp_recruiter_of(array $map, int $agentId): ?int
{
    $m = $map[$agentId] ?? null;
    if (!$m || rp_member_type($m) !== 'intern' || !isset($m['rp_recruiter_id'])) {
        return null;
    }
    $r = (int)$m['rp_recruiter_id'];
    return isset($map[$r]) && rp_active($map[$r]) ? $r : null;
}

/**
 * The agent, everyone above them in the team tree, and the super admin.
 * Interns: every leader sees every intern, and whoever took the intern in (and everyone above that person) sees them too.
 */
function rp_can_view_agent(array $map, array $me, int $agentId): bool
{
    if (rp_is_super($me) || can_view_owner($map, (int)$me['id'], $agentId)) {
        return true;
    }
    if (isset($map[$agentId]) && rp_member_type($map[$agentId]) === 'intern') {
        if (rp_can_score_at_all($map, $me)) {
            return true;
        }
        $rec = rp_recruiter_of($map, $agentId);
        return $rec !== null && can_view_owner($map, (int)$me['id'], $rec);
    }
    return false;
}

/** Above the agent in the tree (not the agent), or the super admin. For an intern: whoever took them in, or anyone above that person. They confirm outside evaluators. */
function rp_can_confirm(array $map, array $me, int $agentId): bool
{
    if (rp_is_super($me)) {
        return true;
    }
    if ((int)$me['id'] === $agentId) {
        return false;
    }
    if (in_array($agentId, downline_ids($map, (int)$me['id']), true)) {
        return true;
    }
    $rec = rp_recruiter_of($map, $agentId);
    return $rec !== null && can_view_owner($map, (int)$me['id'], $rec);
}

/** @return list<array{id:int,name:string,rank:string}> everyone this person may score (not themselves) */
function rp_presenters(array $map, array $me): array
{
    if (!rp_can_score_at_all($map, $me)) {
        return [];
    }
    $out = [];
    foreach ($map as $m) {
        if ((int)$m['id'] !== (int)$me['id'] && rp_can_be_scored($m)) {
            $out[] = ['id' => (int)$m['id'], 'name' => (string)$m['name'], 'rank' => (string)($m['rank_label'] ?? ''), 'type' => rp_member_type($m)];
        }
    }
    usort($out, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
    return $out;
}

/* ------------------------------------------------------------------------------------------------ rubric, topics */

/** Puts in version 1 of the rubric and the nine topics the first time the tool is opened. Safe to call every time. */
function rp_seed(PDO $pdo): void
{
    try {
        if ((int)$pdo->query('SELECT COUNT(*) FROM rp_rubrics')->fetchColumn() === 0) {
            $pdo->prepare('INSERT INTO rp_rubrics (rubric_json, pass_mark, created_by, created_at) VALUES (?,?,NULL,?)')
                ->execute([json_encode(RP_DEFAULT_SKILLS, JSON_UNESCAPED_UNICODE), RP_DEFAULT_PASS, rp_utc(time())]);
        }
        if ((int)$pdo->query('SELECT COUNT(*) FROM rp_topics')->fetchColumn() === 0) {
            $ins = $pdo->prepare('INSERT INTO rp_topics (name, active, sort_order, created_at) VALUES (?,1,?,?)');
            foreach (RP_DEFAULT_TOPICS as $i => $name) {
                $ins->execute([$name, $i + 1, rp_utc(time())]);
            }
        }
    } catch (PDOException $e) {
        error_log('roleplay: seed skipped: ' . $e->getMessage());     // two people opening it at the same instant: the second one loses, harmlessly
    }
}

/** @return array{version:int,pass_mark:int,skills:list<array>} one version of the rubric (null = the newest) */
function rp_rubric(PDO $pdo, ?int $version = null): array
{
    if ($version === null) {
        $r = $pdo->query('SELECT version, rubric_json, pass_mark FROM rp_rubrics ORDER BY version DESC LIMIT 1')->fetch();
    } else {
        $st = $pdo->prepare('SELECT version, rubric_json, pass_mark FROM rp_rubrics WHERE version = ?');
        $st->execute([$version]);
        $r = $st->fetch();
    }
    if (!$r) {
        throw new HttpError(500, 'The scoring criteria are missing. Open the Role Play Tracker once as the super admin.');
    }
    $skills = json_decode((string)$r['rubric_json'], true);
    return ['version' => (int)$r['version'], 'pass_mark' => (int)$r['pass_mark'], 'skills' => is_array($skills) ? $skills : []];
}

function rp_rubric_max(array $rubric): int
{
    return array_sum(array_map(static fn (array $s): int => (int)$s['max'], $rubric['skills']));
}

/** @return list<array{id:int,name:string,active:bool}> */
function rp_topics(PDO $pdo): array
{
    $out = [];
    foreach ($pdo->query('SELECT id, name, active FROM rp_topics ORDER BY sort_order, id')->fetchAll() as $t) {
        $out[] = ['id' => (int)$t['id'], 'name' => (string)$t['name'], 'active' => (bool)$t['active']];
    }
    return $out;
}

/** @return array<int,string> topic id => name, every topic including retired ones */
function rp_topic_names(PDO $pdo): array
{
    $out = [];
    foreach (rp_topics($pdo) as $t) {
        $out[$t['id']] = $t['name'];
    }
    return $out;
}

/* ------------------------------------------------------------------------------------------------ cleaning what the browser sends */

/**
 * Every skill must be answered: a whole number from 0 to its maximum, or null for "not assessed". At least one must be scored.
 * @return array<string,int|null>
 */
function rp_clean_scores(array $skills, mixed $raw): array
{
    if (!is_array($raw)) {
        throw new HttpError(422, 'The scores are missing.');
    }
    $known = array_map(static fn (array $s): string => (string)$s['key'], $skills);
    foreach (array_keys($raw) as $k) {
        if (!in_array((string)$k, $known, true)) {
            throw new HttpError(422, 'Unknown skill in the scores.');
        }
    }
    $out = [];
    $any = false;
    foreach ($skills as $s) {
        $k = (string)$s['key'];
        if (!array_key_exists($k, $raw)) {
            throw new HttpError(422, 'Choose a score for ' . $s['name_en'] . ', or Not assessed.');
        }
        $v = $raw[$k];
        if ($v === null || $v === '') {
            $out[$k] = null;
            continue;
        }
        if (is_string($v) && preg_match('/^\d{1,3}$/', $v) === 1) {
            $v = (int)$v;
        } elseif (is_float($v) && floor($v) === $v) {
            $v = (int)$v;
        }
        if (!is_int($v) || $v < 0 || $v > (int)$s['max']) {
            throw new HttpError(422, $s['name_en'] . ' must be a whole number from 0 to ' . (int)$s['max'] . '.');
        }
        $out[$k] = $v;
        $any = true;
    }
    if (!$any) {
        throw new HttpError(422, 'Score at least one skill.');
    }
    return $out;
}

/** @return array<string,string> a note per skill, only the ones filled in */
function rp_clean_notes(array $skills, mixed $raw): array
{
    $out = [];
    if (!is_array($raw)) {
        return $out;
    }
    foreach ($skills as $s) {
        $k = (string)$s['key'];
        $v = isset($raw[$k]) && is_string($raw[$k]) ? trim($raw[$k]) : '';
        if ($v === '') {
            continue;
        }
        if (mb_strlen($v) > 300) {
            throw new HttpError(422, 'The note for ' . $s['name_en'] . ' can be up to 300 characters.');
        }
        $out[$k] = $v;
    }
    return $out;
}

function rp_clean_text(mixed $raw, int $max, string $label): ?string
{
    $v = is_string($raw) ? trim($raw) : '';
    if (mb_strlen($v) > $max) {
        throw new HttpError(422, "$label can be up to $max characters.");
    }
    return $v === '' ? null : $v;
}

/** YYYY-MM-DD, a real date, not more than a day ahead (Malaysian time runs ahead of UTC). */
function rp_clean_date(mixed $raw, int $now): string
{
    $d = is_string($raw) ? trim($raw) : '';
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) !== 1 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        throw new HttpError(422, 'Choose the date of the role play.');
    }
    if ($d > gmdate('Y-m-d', $now + 86400)) {
        throw new HttpError(422, 'The date cannot be in the future.');
    }
    if ($d < gmdate('Y-m-d', $now - 3 * 365 * 86400)) {
        throw new HttpError(422, 'That date is too far back.');
    }
    return $d;
}

/** Digits with an optional leading +, 8 to 15 digits. The outside evaluator's phone number. */
function rp_clean_phone(mixed $raw): string
{
    $v = preg_replace('/[\s().-]+/', '', is_string($raw) ? $raw : '') ?? '';
    if (preg_match('/^\+?\d{8,15}$/', $v) !== 1) {
        throw new HttpError(422, 'Enter your phone number, for example 012-345 6789.');
    }
    return $v;
}

/* ------------------------------------------------------------------------------------------------ totals, passing */

/**
 * A skill that was not assessed counts as 0 and the total stays out of the full marks (as on the paper form).
 * assessed_total / assessed_max show the score on what was actually assessed.
 * @param array<string,int|null> $scores
 * @return array{total:int,max:int,assessed_total:int,assessed_max:int,unassessed:list<string>}
 */
function rp_totals(array $skills, array $scores): array
{
    $total = $max = $aTotal = $aMax = 0;
    $skipped = [];
    foreach ($skills as $s) {
        $k = (string)$s['key'];
        $max += (int)$s['max'];
        $v = $scores[$k] ?? null;
        if ($v === null) {
            $skipped[] = $k;
            continue;
        }
        $total += (int)$v;
        $aTotal += (int)$v;
        $aMax += (int)$s['max'];
    }
    return ['total' => $total, 'max' => $max, 'assessed_total' => $aTotal, 'assessed_max' => $aMax, 'unassessed' => $skipped];
}

function rp_decode(?string $json): array
{
    $d = json_decode((string)$json, true);
    return is_array($d) ? $d : [];
}

/**
 * The score of a session: the average of its CONFIRMED evaluations, to one decimal. An outside evaluator's scores do not
 * count until confirmed. Passed means the average reaches the pass mark of the rubric the session was scored with.
 * @param list<array> $evalRows rows of rp_evaluations for one session
 * @return array{score:?float,passed:bool,confirmed:int,pending:int}
 */
function rp_session_score(array $rubric, array $evalRows): array
{
    $sum = $n = $pending = 0;
    foreach ($evalRows as $e) {
        if ($e['status'] === 'confirmed') {
            $sum += rp_totals($rubric['skills'], rp_decode($e['scores_json']))['total'];
            $n++;
        } elseif ($e['status'] === 'pending') {
            $pending++;
        }
    }
    return ['score' => $n > 0 ? round($sum / $n, 1) : null, 'passed' => $n > 0 && $sum >= $rubric['pass_mark'] * $n, 'confirmed' => $n, 'pending' => $pending];
}

/**
 * For each agent and each topic: the sessions, best score, latest score and whether the topic is passed.
 * Once passed, always passed: a later lower score never undoes it, and a changed pass mark never touches an earlier pass.
 * @param int[] $agentIds
 * @return array<int,array<int,array>> agentId => topicId => summary
 */
function rp_topic_summaries(PDO $pdo, array $agentIds): array
{
    $out = [];
    $agentIds = array_values(array_unique(array_map('intval', $agentIds)));
    if (!$agentIds) {
        return $out;
    }
    $rubrics = [];
    foreach (array_chunk($agentIds, 500) as $chunk) {
        $st = $pdo->prepare('SELECT * FROM rp_sessions WHERE agent_id IN (' . rp_in($chunk) . ') ORDER BY session_date, id');
        $st->execute($chunk);
        $sessions = $st->fetchAll();
        $evals = [];
        if ($sessions) {
            $sids = array_map(static fn (array $s): int => (int)$s['id'], $sessions);
            foreach (array_chunk($sids, 500) as $sc) {
                $es = $pdo->prepare('SELECT * FROM rp_evaluations WHERE session_id IN (' . rp_in($sc) . ') ORDER BY id');
                $es->execute($sc);
                foreach ($es->fetchAll() as $e) {
                    $evals[(int)$e['session_id']][] = $e;
                }
            }
        }
        foreach ($sessions as $s) {
            if (empty($evals[(int)$s['id']])) {
                continue;       // a session still waiting for its first evaluator (an outside link not used yet) is not a role play yet
            }
            $v = (int)$s['rubric_version'];
            $rubrics[$v] ??= rp_rubric($pdo, $v);
            $sc = rp_session_score($rubrics[$v], $evals[(int)$s['id']] ?? []);
            $a = (int)$s['agent_id'];
            $t = (int)$s['topic_id'];
            $out[$a][$t] ??= ['topic_id' => $t, 'sessions' => [], 'best' => null, 'latest' => null, 'passed' => false, 'count' => 0, 'last_date' => null, 'last_id' => 0];
            $row = &$out[$a][$t];
            $row['sessions'][] = ['id' => (int)$s['id'], 'date' => (string)$s['session_date'], 'score' => $sc['score'], 'passed' => $sc['passed'], 'confirmed' => $sc['confirmed'],
                'pending' => $sc['pending'], 'rubric_version' => $v, 'pass_mark' => $rubrics[$v]['pass_mark'], 'reflection' => $s['reflection']];
            $row['count']++;
            $row['last_date'] = (string)$s['session_date'];
            $row['last_id'] = (int)$s['id'];
            if ($sc['score'] !== null) {
                $row['best'] = $row['best'] === null ? $sc['score'] : max($row['best'], $sc['score']);
                $row['latest'] = $sc['score'];
            }
            $row['passed'] = $row['passed'] || $sc['passed'];
            unset($row);
        }
    }
    return $out;
}

/**
 * Shown (never blocking) when someone starts a topic the agent has not done yet while another topic has scores but is not passed.
 * @return array{topic_id:int,topic:string,best:float,pass_mark:int}|null
 */
function rp_new_topic_warning(PDO $pdo, int $agentId, int $topicId): ?array
{
    $topics = rp_topic_summaries($pdo, [$agentId])[$agentId] ?? [];
    if (isset($topics[$topicId])) {
        return null;                       // not a new topic for this agent
    }
    $names = rp_topic_names($pdo);
    foreach ($topics as $tid => $t) {
        if (!$t['passed'] && $t['best'] !== null) {
            return ['topic_id' => $tid, 'topic' => $names[$tid] ?? 'Another topic', 'best' => (float)$t['best'], 'pass_mark' => (int)rp_rubric($pdo)['pass_mark']];
        }
    }
    return null;
}

/* ------------------------------------------------------------------------------------------------ sessions and evaluations */

function rp_get_session(PDO $pdo, int $id): array
{
    $st = $pdo->prepare('SELECT * FROM rp_sessions WHERE id = ?');
    $st->execute([$id]);
    $s = $st->fetch();
    if (!$s) {
        throw new HttpError(404, 'Session not found.');
    }
    return $s;
}

function rp_get_evaluation(PDO $pdo, int $id): array
{
    $st = $pdo->prepare('SELECT * FROM rp_evaluations WHERE id = ?');
    $st->execute([$id]);
    $e = $st->fetch();
    if (!$e) {
        throw new HttpError(404, 'Evaluation not found.');
    }
    return $e;
}

function rp_session_evals(PDO $pdo, int $sessionId): array
{
    $st = $pdo->prepare('SELECT * FROM rp_evaluations WHERE session_id = ? ORDER BY id');
    $st->execute([$sessionId]);
    return $st->fetchAll();
}

function rp_active_topic(PDO $pdo, int $topicId): array
{
    $st = $pdo->prepare('SELECT * FROM rp_topics WHERE id = ?');
    $st->execute([$topicId]);
    $t = $st->fetch();
    if (!$t || !(int)$t['active']) {
        throw new HttpError(422, 'Choose a topic from the list.');
    }
    return $t;
}

/**
 * A leader (or the super admin) scores an agent. Starts a new session, or joins one (session_id) that the agent already has
 * for this topic. The evaluation counts straight away. Returns a warning, not an error, when the agent is moving on to a new
 * topic with another one not yet passed.
 * @param array{agent_id?:mixed,topic_id?:mixed,date?:mixed,session_id?:mixed,scores?:mixed,notes?:mixed,comment?:mixed,takeaway?:mixed} $in
 * @return array{session_id:int,evaluation_id:int,warning:?array}
 */
function rp_add_evaluation(PDO $pdo, array $map, array $me, array $in, ?int $now = null): array
{
    $now ??= time();
    $agentId = (int)($in['agent_id'] ?? 0);
    rp_require_can_score($map, $me, $agentId);
    $sid = (int)($in['session_id'] ?? 0);
    $warning = null;
    if ($sid > 0) {
        $session = rp_get_session($pdo, $sid);
        if ((int)$session['agent_id'] !== $agentId) {
            throw new HttpError(422, 'That session belongs to someone else.');
        }
        if (isset($in['topic_id']) && (int)$in['topic_id'] > 0 && (int)$in['topic_id'] !== (int)$session['topic_id']) {
            throw new HttpError(422, 'That session is for a different topic.');
        }
        $dup = $pdo->prepare('SELECT 1 FROM rp_evaluations WHERE session_id = ? AND evaluator_id = ?');
        $dup->execute([$sid, (int)$me['id']]);
        if ($dup->fetchColumn()) {
            throw new HttpError(409, 'You have already scored this session. Open it and edit your scores instead.');
        }
        rp_require_free_slot($pdo, $sid, $now);
        $rubric = rp_rubric($pdo, (int)$session['rubric_version']);
    } else {
        $topic = rp_active_topic($pdo, (int)($in['topic_id'] ?? 0));
        $date = rp_clean_date($in['date'] ?? '', $now);
        $rubric = rp_rubric($pdo);
        $warning = rp_new_topic_warning($pdo, $agentId, (int)$topic['id']);
    }
    $scores = rp_clean_scores($rubric['skills'], $in['scores'] ?? null);
    $notes = rp_clean_notes($rubric['skills'], $in['notes'] ?? null);
    $comment = rp_clean_text($in['comment'] ?? '', 2000, 'The comment');
    $takeaway = rp_clean_text($in['takeaway'] ?? '', 300, 'The key takeaway');

    $pdo->beginTransaction();
    try {
        if ($sid === 0) {
            $pdo->prepare('INSERT INTO rp_sessions (agent_id, topic_id, session_date, rubric_version, created_by, created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$agentId, (int)$topic['id'], $date, $rubric['version'], (int)$me['id'], rp_utc($now)]);
            $sid = (int)$pdo->lastInsertId();
        }
        $pdo->prepare('INSERT INTO rp_evaluations (session_id, evaluator_id, scores_json, notes_json, comment_text, takeaway, status, confirmed_at, created_at) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$sid, (int)$me['id'], json_encode($scores), json_encode($notes, JSON_UNESCAPED_UNICODE), $comment, $takeaway, 'confirmed', rp_utc($now), rp_utc($now)]);
        $eid = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    audit($pdo, (int)$me['id'], 'roleplay.evaluate', $agentId, ['session_id' => $sid, 'evaluation_id' => $eid, 'total' => rp_totals($rubric['skills'], $scores)['total']]);
    return ['session_id' => $sid, 'evaluation_id' => $eid, 'warning' => $warning];
}

/** Places used in a session: every score that is not rejected, plus every outside link still open. */
function rp_slots_used(PDO $pdo, int $sessionId, ?int $now = null): int
{
    $now ??= time();
    $e = $pdo->prepare("SELECT COUNT(*) FROM rp_evaluations WHERE session_id = ? AND status <> 'rejected'");
    $e->execute([$sessionId]);
    $i = $pdo->prepare('SELECT COUNT(*) FROM rp_invites WHERE session_id = ? AND revoked = 0 AND used_at IS NULL AND expires_at > ?');
    $i->execute([$sessionId, rp_utc($now)]);
    return (int)$e->fetchColumn() + (int)$i->fetchColumn();
}

function rp_require_free_slot(PDO $pdo, int $sessionId, ?int $now = null): void
{
    if (rp_slots_used($pdo, $sessionId, $now) >= RP_MAX_EVALUATORS) {
        throw new HttpError(409, 'This session already has ' . RP_MAX_EVALUATORS . ' evaluators (scores and open links together). Cancel a link or reject a score first.');
    }
}

/** Sessions of this agent and topic on this date that the person has not scored yet: the ones they could join. */
function rp_find_sessions(PDO $pdo, array $map, array $me, int $agentId, int $topicId, string $date): array
{
    rp_require_can_score($map, $me, $agentId);
    $st = $pdo->prepare('SELECT s.id, s.session_date, (SELECT COUNT(*) FROM rp_evaluations e WHERE e.session_id = s.id) AS evals,
        (SELECT COUNT(*) FROM rp_evaluations e2 WHERE e2.session_id = s.id AND e2.evaluator_id = ?) AS mine
        FROM rp_sessions s WHERE s.agent_id = ? AND s.topic_id = ? AND s.session_date = ? ORDER BY s.id');
    $st->execute([(int)$me['id'], $agentId, $topicId, $date]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        if ((int)$r['mine'] === 0) {
            $out[] = ['id' => (int)$r['id'], 'date' => (string)$r['session_date'], 'evaluations' => (int)$r['evals']];
        }
    }
    return $out;
}

/** May this person change this evaluation? The evaluator who wrote it (an inside one, while they may still score that agent) or the super admin. */
function rp_can_edit_eval(array $map, array $me, array $eval, int $agentId): bool
{
    if (rp_is_super($me)) {
        return true;
    }
    return $eval['evaluator_id'] !== null && (int)$eval['evaluator_id'] === (int)$me['id'] && rp_can_score($map, $me, $agentId);
}

/** Edit scores, notes, comment or takeaway. Every change is written to the audit log with the old and new values. */
function rp_update_evaluation(PDO $pdo, array $map, array $me, int $evalId, array $in, ?int $now = null): array
{
    $now ??= time();
    $e = rp_get_evaluation($pdo, $evalId);
    $s = rp_get_session($pdo, (int)$e['session_id']);
    if (!rp_can_edit_eval($map, $me, $e, (int)$s['agent_id'])) {
        throw new HttpError(403, 'Only the person who gave these scores can change them.');
    }
    $rubric = rp_rubric($pdo, (int)$s['rubric_version']);
    $scores = rp_clean_scores($rubric['skills'], $in['scores'] ?? null);
    $notes = rp_clean_notes($rubric['skills'], $in['notes'] ?? null);
    $comment = rp_clean_text($in['comment'] ?? '', 2000, 'The comment');
    $takeaway = rp_clean_text($in['takeaway'] ?? '', 300, 'The key takeaway');
    $pdo->prepare('UPDATE rp_evaluations SET scores_json = ?, notes_json = ?, comment_text = ?, takeaway = ?, updated_at = ?, updated_by = ? WHERE id = ?')
        ->execute([json_encode($scores), json_encode($notes, JSON_UNESCAPED_UNICODE), $comment, $takeaway, rp_utc($now), (int)$me['id'], $evalId]);
    audit($pdo, (int)$me['id'], 'roleplay.edit', (int)$s['agent_id'], ['evaluation_id' => $evalId, 'session_id' => (int)$s['id'],
        'before' => ['scores' => rp_decode($e['scores_json']), 'comment' => $e['comment_text'], 'takeaway' => $e['takeaway']],
        'after' => ['scores' => $scores, 'comment' => $comment, 'takeaway' => $takeaway]]);
    return ['session_id' => (int)$s['id']];
}

/** Deletes one evaluation. A session left with no evaluations (and its unused links) goes with it. */
function rp_delete_evaluation(PDO $pdo, array $map, array $me, int $evalId): array
{
    $e = rp_get_evaluation($pdo, $evalId);
    $s = rp_get_session($pdo, (int)$e['session_id']);
    if (!rp_can_edit_eval($map, $me, $e, (int)$s['agent_id'])) {
        throw new HttpError(403, 'Only the person who gave these scores can delete them.');
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM rp_evaluations WHERE id = ?')->execute([$evalId]);
        $left = $pdo->prepare('SELECT COUNT(*) FROM rp_evaluations WHERE session_id = ?');
        $left->execute([(int)$s['id']]);
        $sessionGone = (int)$left->fetchColumn() === 0;
        if ($sessionGone) {
            $pdo->prepare('DELETE FROM rp_invites WHERE session_id = ?')->execute([(int)$s['id']]);
            $pdo->prepare('DELETE FROM rp_sessions WHERE id = ?')->execute([(int)$s['id']]);
        }
        $pdo->commit();
    } catch (Throwable $t) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $t;
    }
    audit($pdo, (int)$me['id'], 'roleplay.delete', (int)$s['agent_id'], ['evaluation_id' => $evalId, 'session_id' => (int)$s['id'], 'session_deleted' => $sessionGone,
        'scores' => rp_decode($e['scores_json']), 'status' => $e['status']]);
    return ['session_deleted' => $sessionGone];
}

/** The agent's own one-line "what I will change next time". Only the agent can write it. */
function rp_set_reflection(PDO $pdo, array $me, int $sessionId, mixed $text): ?string
{
    $s = rp_get_session($pdo, $sessionId);
    if ((int)$s['agent_id'] !== (int)$me['id']) {
        throw new HttpError(403, 'Only the agent can write this.');
    }
    $v = rp_clean_text($text, 300, 'This line');
    $pdo->prepare('UPDATE rp_sessions SET reflection = ? WHERE id = ?')->execute([$v, $sessionId]);
    return $v;
}

/** Confirm or reject an outside evaluator's scores. Only someone above the agent in the tree, or the super admin. */
function rp_decide_evaluation(PDO $pdo, array $map, array $me, int $evalId, bool $confirm, ?int $now = null): array
{
    $now ??= time();
    $e = rp_get_evaluation($pdo, $evalId);
    $s = rp_get_session($pdo, (int)$e['session_id']);
    $agentId = (int)$s['agent_id'];
    if (!rp_can_confirm($map, $me, $agentId)) {
        throw new HttpError(403, 'Only the agent\'s leaders can confirm outside scores.');
    }
    if ($e['status'] !== 'pending') {
        throw new HttpError(409, 'These scores were already ' . $e['status'] . '.');
    }
    $pdo->prepare('UPDATE rp_evaluations SET status = ?, confirmed_by = ?, confirmed_at = ? WHERE id = ?')
        ->execute([$confirm ? 'confirmed' : 'rejected', (int)$me['id'], rp_utc($now), $evalId]);
    audit($pdo, (int)$me['id'], $confirm ? 'roleplay.confirm' : 'roleplay.reject', $agentId, ['evaluation_id' => $evalId, 'session_id' => (int)$s['id']]);
    return ['session_id' => (int)$s['id'], 'status' => $confirm ? 'confirmed' : 'rejected'];
}

/* ------------------------------------------------------------------------------------------------ views for the members' side */

function rp_eval_view(array $e, array $rubric, array $map, array $me, int $agentId, bool $seeAll): array
{
    $scores = rp_decode($e['scores_json']);
    $by = $e['evaluator_id'] !== null ? (string)($map[(int)$e['evaluator_id']]['name'] ?? 'A former member') : (string)$e['ext_name'];
    return [
        'id' => (int)$e['id'], 'by' => $by, 'external' => $e['evaluator_id'] === null, 'phone' => $seeAll && $e['evaluator_id'] === null ? $e['ext_phone'] : null,
        'mine' => $e['evaluator_id'] !== null && (int)$e['evaluator_id'] === (int)$me['id'], 'status' => (string)$e['status'],
        'scores' => $scores, 'notes' => rp_decode($e['notes_json']), 'comment' => $e['comment_text'], 'takeaway' => $e['takeaway'],
        'totals' => rp_totals($rubric['skills'], $scores), 'created_at' => rp_iso($e['created_at']), 'updated_at' => rp_iso($e['updated_at']),
        'can_edit' => rp_can_edit_eval($map, $me, $e, $agentId), 'can_confirm' => $e['status'] === 'pending' && rp_can_confirm($map, $me, $agentId),
    ];
}

/**
 * One session with every evaluation side by side. Someone who may view the agent sees everything. A leader outside the line
 * who scored the session sees only their own scores.
 */
function rp_session_view(PDO $pdo, array $map, array $me, int $id, ?int $now = null): array
{
    $now ??= time();
    $s = rp_get_session($pdo, $id);
    $agentId = (int)$s['agent_id'];
    $seeAll = rp_can_view_agent($map, $me, $agentId);
    $rows = rp_session_evals($pdo, $id);
    if (!$seeAll) {
        $rows = array_values(array_filter($rows, static fn (array $e): bool => $e['evaluator_id'] !== null && (int)$e['evaluator_id'] === (int)$me['id']));
        if (!$rows) {
            throw new HttpError(404, 'Session not found.');     // the same answer as for a session that does not exist
        }
    }
    $rubric = rp_rubric($pdo, (int)$s['rubric_version']);
    $names = rp_topic_names($pdo);
    $invites = [];
    if ($seeAll) {
        $st = $pdo->prepare('SELECT id, created_at, expires_at, used_at, revoked FROM rp_invites WHERE session_id = ? ORDER BY id DESC');
        $st->execute([$id]);
        foreach ($st->fetchAll() as $i) {
            $state = (int)$i['revoked'] ? 'revoked' : ($i['used_at'] !== null ? 'used' : ((rp_ts($i['expires_at']) ?? 0) <= $now ? 'expired' : 'open'));
            $invites[] = ['id' => (int)$i['id'], 'created_at' => rp_iso($i['created_at']), 'expires_at' => rp_iso($i['expires_at']), 'state' => $state];
        }
    }
    return [
        'session' => ['id' => $id, 'date' => (string)$s['session_date'], 'topic_id' => (int)$s['topic_id'], 'topic' => $names[(int)$s['topic_id']] ?? '?',
            'agent' => ['id' => $agentId, 'name' => (string)($map[$agentId]['name'] ?? '?')], 'reflection' => $s['reflection'], 'is_agent' => $agentId === (int)$me['id']],
        'rubric' => $rubric,
        'evaluations' => array_map(static fn (array $e): array => rp_eval_view($e, $rubric, $map, $me, $agentId, $seeAll), $rows),
        'summary' => rp_session_score($rubric, $rows) + ['pass_mark' => $rubric['pass_mark']],
        'can_invite' => $seeAll, 'invites' => $invites, 'slots' => ['used' => rp_slots_used($pdo, $id, $now), 'max' => RP_MAX_EVALUATORS],
    ];
}

/** Per skill, the agent's average as a share of the maximum across every confirmed evaluation, lowest first. */
function rp_skill_averages(PDO $pdo, array $currentSkills, int $agentId): array
{
    $st = $pdo->prepare("SELECT e.scores_json, s.rubric_version FROM rp_evaluations e JOIN rp_sessions s ON s.id = e.session_id WHERE s.agent_id = ? AND e.status = 'confirmed'");
    $st->execute([$agentId]);
    $sum = [];
    $max = [];
    $cache = [];
    foreach ($st->fetchAll() as $r) {
        $v = (int)$r['rubric_version'];
        $cache[$v] ??= rp_rubric($pdo, $v);
        $scores = rp_decode($r['scores_json']);
        foreach ($cache[$v]['skills'] as $sk) {
            $k = (string)$sk['key'];
            if (($scores[$k] ?? null) !== null) {
                $sum[$k] = ($sum[$k] ?? 0) + (int)$scores[$k];
                $max[$k] = ($max[$k] ?? 0) + (int)$sk['max'];
            }
        }
    }
    $out = [];
    foreach ($currentSkills as $sk) {
        $k = (string)$sk['key'];
        if (($max[$k] ?? 0) > 0) {
            $out[] = ['key' => $k, 'name_en' => $sk['name_en'], 'name_zh' => $sk['name_zh'], 'pct' => (int)round($sum[$k] * 100 / $max[$k])];
        }
    }
    usort($out, static fn (array $a, array $b): int => $a['pct'] <=> $b['pct']);
    return $out;
}

/** One agent: every topic they have started, its sessions, and their weakest skill. Needs permission to view the agent. */
function rp_agent_detail(PDO $pdo, array $map, array $me, int $agentId): array
{
    if (!isset($map[$agentId]) || !rp_can_view_agent($map, $me, $agentId)) {
        throw new HttpError(404, 'Member not found.');
    }
    $names = rp_topic_names($pdo);
    $topics = [];
    foreach (rp_topic_summaries($pdo, [$agentId])[$agentId] ?? [] as $tid => $t) {
        $t['topic'] = $names[$tid] ?? '?';
        $topics[] = $t;
    }
    usort($topics, static fn (array $a, array $b): int => $b['last_id'] <=> $a['last_id']);
    $skills = rp_skill_averages($pdo, rp_rubric($pdo)['skills'], $agentId);
    return ['agent' => ['id' => $agentId, 'name' => (string)$map[$agentId]['name']], 'topics' => $topics, 'skills' => $skills, 'weakest' => $skills[0] ?? null];
}

/** Evaluations waiting for this person to confirm or reject. @return list<array> */
function rp_pending_list(PDO $pdo, array $map, array $me): array
{
    $rows = $pdo->query("SELECT e.id AS eid, e.session_id, e.ext_name, e.scores_json, e.created_at, s.agent_id, s.topic_id, s.session_date, s.rubric_version
        FROM rp_evaluations e JOIN rp_sessions s ON s.id = e.session_id WHERE e.status = 'pending' ORDER BY e.id")->fetchAll();
    $names = rp_topic_names($pdo);
    $out = [];
    foreach ($rows as $r) {
        if (!rp_can_confirm($map, $me, (int)$r['agent_id'])) {
            continue;
        }
        $rubric = rp_rubric($pdo, (int)$r['rubric_version']);
        $out[] = ['evaluation_id' => (int)$r['eid'], 'session_id' => (int)$r['session_id'], 'agent' => (string)($map[(int)$r['agent_id']]['name'] ?? '?'),
            'topic' => $names[(int)$r['topic_id']] ?? '?', 'date' => (string)$r['session_date'], 'by' => (string)$r['ext_name'],
            'total' => rp_totals($rubric['skills'], rp_decode($r['scores_json']))['total'], 'max' => rp_rubric_max($rubric)];
    }
    return $out;
}

/**
 * Two lists. "agents": the Team members this person leads (super admin: every Team member). "interns": every intern this person may
 * see (every leader sees every intern). One row each: every topic's status, and the flags a leader wants to see.
 * @return array{agents:list<array>,interns:list<array>}|null
 */
function rp_team_table(PDO $pdo, array $map, array $me, ?int $now = null): ?array
{
    $now ??= time();
    $super = rp_is_super($me);
    $pool = $super ? array_map(static fn (array $m): int => (int)$m['id'], $map) : downline_ids($map, (int)$me['id']);
    $teamIds = array_values(array_filter($pool, static fn (int $i): bool => isset($map[$i]) && rp_can_be_scored($map[$i]) && rp_member_type($map[$i]) === 'team' && $i !== (int)$me['id']));
    $internIds = [];
    foreach ($map as $m) {
        if (rp_can_be_scored($m) && rp_member_type($m) === 'intern' && (int)$m['id'] !== (int)$me['id'] && rp_can_view_agent($map, $me, (int)$m['id'])) {
            $internIds[] = (int)$m['id'];
        }
    }
    if (!$teamIds && !$internIds && !$super) {
        return null;
    }
    $sum = rp_topic_summaries($pdo, array_merge($teamIds, $internIds));
    $pending = [];
    foreach (rp_pending_list($pdo, $map, $me) as $p) {
        $pending[$p['agent']] = ($pending[$p['agent']] ?? 0) + 1;
    }
    $names = rp_topic_names($pdo);
    $cut = gmdate('Y-m-d', $now - RP_IDLE_DAYS * 86400);
    $canSetRecruiter = rp_can_score_at_all($map, $me);
    $build = static function (array $ids, bool $intern) use ($map, $sum, $pending, $names, $cut, $canSetRecruiter): array {
        $rows = [];
        foreach ($ids as $id) {
            $t = $sum[$id] ?? [];
            $cells = [];
            $last = null;
            foreach ($t as $tid => $x) {
                $cells[$tid] = ['status' => $x['passed'] ? 'passed' : ($x['best'] !== null ? 'progress' : 'unscored'), 'best' => $x['best'], 'count' => $x['count']];
                $last = $last === null || $x['last_date'] > $last ? $x['last_date'] : $last;
            }
            $unpassed = array_filter($t, static fn (array $x): bool => !$x['passed'] && $x['best'] !== null);
            $movedOn = [];
            foreach ($unpassed as $tid => $x) {
                foreach ($t as $otherId => $o) {
                    if ($otherId !== $tid && $o['last_id'] > $x['last_id']) {
                        $movedOn[] = $names[$tid] ?? '?';
                        break;
                    }
                }
            }
            $row = ['id' => $id, 'name' => (string)$map[$id]['name'], 'topics' => $cells, 'last_date' => $last, 'idle' => $last === null || $last < $cut,
                'moved_on' => $movedOn, 'pending' => $pending[(string)$map[$id]['name']] ?? 0];
            if ($intern) {
                $rec = rp_recruiter_of($map, $id);
                $row['recruiter'] = $rec === null ? null : ['id' => $rec, 'name' => (string)$map[$rec]['name']];
                $row['can_set_recruiter'] = $canSetRecruiter;
            }
            $rows[] = $row;
        }
        usort($rows, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        return $rows;
    };
    return ['agents' => $build($teamIds, false), 'interns' => $build($internIds, true)];
}

/** Sessions still waiting for their first evaluator because an outside link was made and not used yet. Only ones this person may see. */
function rp_open_requests(PDO $pdo, array $map, array $me, ?int $now = null): array
{
    $now ??= time();
    $st = $pdo->prepare('SELECT s.id, s.agent_id, s.topic_id, s.session_date,
        (SELECT COUNT(*) FROM rp_invites i WHERE i.session_id = s.id AND i.revoked = 0 AND i.used_at IS NULL AND i.expires_at > ?) AS open_links
        FROM rp_sessions s WHERE NOT EXISTS (SELECT 1 FROM rp_evaluations e WHERE e.session_id = s.id) ORDER BY s.id DESC');
    $st->execute([rp_utc($now)]);
    $names = rp_topic_names($pdo);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        if ((int)$r['open_links'] > 0 && rp_can_view_agent($map, $me, (int)$r['agent_id'])) {
            $out[] = ['session_id' => (int)$r['id'], 'agent' => (string)($map[(int)$r['agent_id']]['name'] ?? '?'), 'topic' => $names[(int)$r['topic_id']] ?? '?',
                'date' => (string)$r['session_date'], 'open_links' => (int)$r['open_links']];
        }
        if (count($out) >= 50) {
            break;
        }
    }
    return $out;
}

/** Everything the tool's first screen needs. */
function rp_overview(PDO $pdo, array $map, array $me): array
{
    rp_seed($pdo);
    $id = (int)$me['id'];
    $mine = rp_can_view_agent($map, $me, $id) ? rp_agent_detail($pdo, $map, $me, $id) : null;
    $canScore = rp_can_score_at_all($map, $me);
    $team = rp_team_table($pdo, $map, $me);
    $recruiters = [];
    foreach ($map as $m) {
        if (rp_active($m) && rp_member_type($m) === 'team') {
            $recruiters[] = ['id' => (int)$m['id'], 'name' => (string)$m['name']];
        }
    }
    usort($recruiters, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
    return [
        'me' => ['id' => $id, 'name' => (string)$me['name'], 'super' => rp_is_super($me), 'can_score' => $canScore, 'is_agent' => rp_can_be_scored($me)],
        'rubric' => rp_rubric($pdo), 'topics' => rp_topics($pdo), 'presenters' => rp_presenters($map, $me), 'max_evaluators' => RP_MAX_EVALUATORS,
        'mine' => $mine, 'team' => $team, 'pending' => rp_pending_list($pdo, $map, $me), 'requests' => rp_open_requests($pdo, $map, $me),
        'recruiters' => $canScore ? $recruiters : [],
    ];
}

/** An intern is "taken in" by a Team member (or nobody). Any leader or the super admin can set it. The tree and every other tool stay untouched. */
function rp_set_recruiter(PDO $pdo, array $map, array $me, int $internId, int $recruiterId): array
{
    if (!rp_can_score_at_all($map, $me)) {
        throw new HttpError(403, 'Only leaders can say who took an intern in.');
    }
    if (!isset($map[$internId]) || rp_member_type($map[$internId]) !== 'intern' || !rp_can_be_scored($map[$internId])) {
        throw new HttpError(422, 'That member is not an active intern.');
    }
    if ($recruiterId > 0 && (!isset($map[$recruiterId]) || !rp_active($map[$recruiterId]) || rp_member_type($map[$recruiterId]) !== 'team')) {
        throw new HttpError(422, 'Choose an active Team member.');
    }
    $before = rp_recruiter_of($map, $internId);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM rp_intern_links WHERE member_id = ?')->execute([$internId]);
        if ($recruiterId > 0) {
            $pdo->prepare('INSERT INTO rp_intern_links (member_id, recruiter_id, set_by, set_at) VALUES (?,?,?,?)')->execute([$internId, $recruiterId, (int)$me['id'], rp_utc(time())]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    audit($pdo, (int)$me['id'], 'roleplay.recruiter', $internId, ['from' => $before, 'to' => $recruiterId > 0 ? $recruiterId : null]);
    return ['recruiter' => $recruiterId > 0 ? ['id' => $recruiterId, 'name' => (string)$map[$recruiterId]['name']] : null];
}

/* ------------------------------------------------------------------------------------------------ outside evaluator links */

function rp_hash(string $token): string
{
    return hash('sha256', $token);
}

function rp_link(array $config, string $token): string
{
    return rtrim((string)($config['base_url'] ?? 'https://dreamhub-e3.com'), '/') . RP_PUBLIC_PATH . '?k=' . $token;
}

/**
 * A link that lets one outside leader score one session. Only the agent, the leaders above them and the super admin can make it.
 * The token is shown once; only its hash is kept.
 * @return array{link:string,expires_at:string}
 */
function rp_create_invite(PDO $pdo, array $config, array $map, array $me, int $sessionId, ?int $now = null): array
{
    $now ??= time();
    $s = rp_get_session($pdo, $sessionId);
    if (!rp_can_view_agent($map, $me, (int)$s['agent_id'])) {
        throw new HttpError(404, 'Session not found.');
    }
    rp_require_free_slot($pdo, $sessionId, $now);
    $open = $pdo->prepare('SELECT COUNT(*) FROM rp_invites WHERE session_id = ? AND revoked = 0 AND used_at IS NULL AND expires_at > ?');
    $open->execute([$sessionId, rp_utc($now)]);
    if ((int)$open->fetchColumn() >= RP_MAX_OPEN_INVITES) {
        throw new HttpError(429, 'This session already has ' . RP_MAX_OPEN_INVITES . ' open links. Cancel one first.');
    }
    $token = bin2hex(random_bytes(32));
    $exp = $now + RP_INVITE_DAYS * 86400;
    $pdo->prepare('INSERT INTO rp_invites (session_id, token_hash, created_by, created_at, expires_at) VALUES (?,?,?,?,?)')
        ->execute([$sessionId, rp_hash($token), (int)$me['id'], rp_utc($now), rp_utc($exp)]);
    audit($pdo, (int)$me['id'], 'roleplay.invite', (int)$s['agent_id'], ['session_id' => $sessionId]);
    return ['link' => rp_link($config, $token), 'expires_at' => (string)rp_iso(rp_utc($exp))];
}

function rp_revoke_invite(PDO $pdo, array $map, array $me, int $inviteId): void
{
    $st = $pdo->prepare('SELECT i.id, i.used_at, s.agent_id FROM rp_invites i JOIN rp_sessions s ON s.id = i.session_id WHERE i.id = ?');
    $st->execute([$inviteId]);
    $r = $st->fetch();
    if (!$r || !rp_can_view_agent($map, $me, (int)$r['agent_id'])) {
        throw new HttpError(404, 'Link not found.');
    }
    $pdo->prepare('UPDATE rp_invites SET revoked = 1 WHERE id = ? AND used_at IS NULL')->execute([$inviteId]);
    audit($pdo, (int)$me['id'], 'roleplay.invite_revoke', (int)$r['agent_id'], ['invite_id' => $inviteId]);
}

/**
 * "Ask an outside evaluator" in one step: makes the session (no scores yet) and the one-use link together.
 * The agent can do it for themselves; a leader can do it for an agent they may score. Outside people never start anything themselves.
 * @return array{session_id:int,link:string,expires_at:string,warning:?array}
 */
function rp_start_outside(PDO $pdo, array $config, array $map, array $me, array $in, ?int $now = null): array
{
    $now ??= time();
    $agentId = (int)($in['agent_id'] ?? 0) ?: (int)$me['id'];
    if ($agentId === (int)$me['id']) {
        if (!rp_can_be_scored($me)) {
            throw new HttpError(403, 'Only Team members and Interns can ask for a role play.');
        }
    } else {
        rp_require_can_score($map, $me, $agentId);
    }
    if (!rp_can_view_agent($map, $me, $agentId)) {
        throw new HttpError(403, 'Only the agent, their leaders and the super admin can invite an outside evaluator.');
    }
    $topic = rp_active_topic($pdo, (int)($in['topic_id'] ?? 0));
    $date = rp_clean_date($in['date'] ?? '', $now);
    $rubric = rp_rubric($pdo);
    $warning = rp_new_topic_warning($pdo, $agentId, (int)$topic['id']);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO rp_sessions (agent_id, topic_id, session_date, rubric_version, created_by, created_at) VALUES (?,?,?,?,?,?)')
            ->execute([$agentId, (int)$topic['id'], $date, $rubric['version'], (int)$me['id'], rp_utc($now)]);
        $sid = (int)$pdo->lastInsertId();
        $inv = rp_create_invite($pdo, $config, $map, $me, $sid, $now);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    audit($pdo, (int)$me['id'], 'roleplay.request', $agentId, ['session_id' => $sid, 'topic_id' => (int)$topic['id']]);
    return ['session_id' => $sid, 'link' => $inv['link'], 'expires_at' => $inv['expires_at'], 'warning' => $warning];
}

/** Per-address limit on the public page, so it cannot be hammered. Throws 429. */
function rp_rate_limit(PDO $pdo, array $config, ?string $ip, ?int $now = null): void
{
    $now ??= time();
    if ($ip === null) {
        return;
    }
    $h = hash('sha256', $ip . '|' . (string)($config['ip_salt'] ?? ''));
    $st = $pdo->prepare('SELECT COUNT(*) FROM rp_hits WHERE ip_hash = ? AND hit_at > ?');
    $st->execute([$h, rp_utc($now - RP_RATE_WINDOW)]);
    if ((int)$st->fetchColumn() >= RP_RATE_LIMIT) {
        throw new HttpError(429, 'Too many requests. Please wait a few minutes and try again.');
    }
    $pdo->prepare('INSERT INTO rp_hits (ip_hash, hit_at) VALUES (?,?)')->execute([$h, rp_utc($now)]);
    if (random_int(1, 20) === 1) {
        $pdo->prepare('DELETE FROM rp_hits WHERE hit_at < ?')->execute([rp_utc($now - 86400)]);
    }
}

/** An unknown, mistyped or used-up link all get an answer that says as little as possible. */
function rp_find_invite(PDO $pdo, string $token, ?int $now = null): array
{
    $now ??= time();
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        throw new HttpError(404, 'This link is not valid.');
    }
    $st = $pdo->prepare('SELECT * FROM rp_invites WHERE token_hash = ?');
    $st->execute([rp_hash($token)]);
    $i = $st->fetch();
    if (!$i) {
        throw new HttpError(404, 'This link is not valid.');
    }
    if ((int)$i['revoked']) {
        throw new HttpError(410, 'This link was cancelled. Please ask for a new one.');
    }
    if ($i['used_at'] !== null) {
        throw new HttpError(410, 'This link was already used. Thank you for your scores.');
    }
    if ((rp_ts($i['expires_at']) ?? 0) <= $now) {
        throw new HttpError(410, 'This link has expired. Please ask for a new one.');
    }
    return $i;
}

/** The outside evaluator's page: the agent's first name, the topic, the date and the rubric. Nothing else. */
function rp_public_info(PDO $pdo, string $token, ?int $now = null): array
{
    $i = rp_find_invite($pdo, $token, $now);
    $s = rp_get_session($pdo, (int)$i['session_id']);
    $agent = $pdo->prepare('SELECT name FROM members WHERE id = ?');
    $agent->execute([(int)$s['agent_id']]);
    $rubric = rp_rubric($pdo, (int)$s['rubric_version']);
    return ['agent' => rp_first_name((string)$agent->fetchColumn()), 'topic' => rp_topic_names($pdo)[(int)$s['topic_id']] ?? '', 'date' => (string)$s['session_date'],
        'skills' => $rubric['skills'], 'expires_at' => rp_iso($i['expires_at'])];
}

/**
 * The outside evaluator submits. The link is used up in the same step (one use). The scores wait as "pending": they count
 * only after the agent's leader confirms them. Never throws on a mail problem.
 * @return array{ok:bool}
 */
function rp_public_submit(PDO $pdo, array $config, Mailer $mailer, string $token, array $in, ?int $now = null): array
{
    $now ??= time();
    $i = rp_find_invite($pdo, $token, $now);
    $s = rp_get_session($pdo, (int)$i['session_id']);
    $rubric = rp_rubric($pdo, (int)$s['rubric_version']);
    $name = trim(preg_replace('/\s+/u', ' ', (string)($in['name'] ?? '')) ?? '');
    if ($name === '' || mb_strlen($name) > 120) {
        throw new HttpError(422, 'Enter your name (up to 120 characters).');
    }
    $phone = rp_clean_phone($in['phone'] ?? '');
    $scores = rp_clean_scores($rubric['skills'], $in['scores'] ?? null);
    $notes = rp_clean_notes($rubric['skills'], $in['notes'] ?? null);
    $comment = rp_clean_text($in['comment'] ?? '', 2000, 'The comment');
    $takeaway = rp_clean_text($in['takeaway'] ?? '', 300, 'The key takeaway');

    $pdo->beginTransaction();
    try {
        $claim = $pdo->prepare('UPDATE rp_invites SET used_at = ? WHERE id = ? AND used_at IS NULL AND revoked = 0 AND expires_at > ?');
        $claim->execute([rp_utc($now), (int)$i['id'], rp_utc($now)]);
        if ($claim->rowCount() !== 1) {
            $pdo->rollBack();
            throw new HttpError(410, 'This link was already used. Thank you for your scores.');
        }
        $pdo->prepare('INSERT INTO rp_evaluations (session_id, evaluator_id, ext_name, ext_phone, scores_json, notes_json, comment_text, takeaway, status, created_at) VALUES (?,NULL,?,?,?,?,?,?,?,?)')
            ->execute([(int)$s['id'], $name, $phone, json_encode($scores), json_encode($notes, JSON_UNESCAPED_UNICODE), $comment, $takeaway, 'pending', rp_utc($now)]);
        $eid = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE rp_invites SET evaluation_id = ? WHERE id = ?')->execute([$eid, (int)$i['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    audit($pdo, null, 'roleplay.external_submit', (int)$s['agent_id'], ['session_id' => (int)$s['id'], 'evaluation_id' => $eid, 'invite_id' => (int)$i['id']]);
    rp_notify_pending($pdo, $config, $mailer, $s, $name, rp_totals($rubric['skills'], $scores)['total'], rp_rubric_max($rubric));
    return ['ok' => true];
}

/** Tells the agent's direct leader (or the super admin when there is none) that outside scores wait to be confirmed. */
function rp_notify_pending(PDO $pdo, array $config, Mailer $mailer, array $session, string $extName, int $total, int $max): bool
{
    try {
        $agent = $pdo->prepare('SELECT name, upline_id, member_type FROM members WHERE id = ?');
        $agent->execute([(int)$session['agent_id']]);
        $a = $agent->fetch();
        if (!$a) {
            return false;
        }
        if (($a['member_type'] ?? '') === 'intern') {      // interns have no upline: whoever took them in gets it, else the super admin
            $a['upline_id'] = null;
            $lk = $pdo->prepare('SELECT recruiter_id FROM rp_intern_links WHERE member_id = ?');
            $lk->execute([(int)$session['agent_id']]);
            if (($rid = $lk->fetchColumn()) !== false) {
                $a['upline_id'] = (int)$rid;
            }
        }
        $to = [];
        if ($a['upline_id'] !== null) {
            $u = $pdo->prepare('SELECT name, email FROM members WHERE id = ? AND is_active = 1');
            $u->execute([(int)$a['upline_id']]);
            if ($row = $u->fetch()) {
                $to[] = $row;
            }
        }
        if (!$to) {
            foreach ($pdo->query('SELECT name, email FROM members WHERE is_admin = 1 AND is_active = 1')->fetchAll() as $row) {
                $to[] = $row;
            }
        }
        $topic = rp_topic_names($pdo)[(int)$session['topic_id']] ?? 'a topic';
        $link = rtrim((string)($config['base_url'] ?? 'https://dreamhub-e3.com'), '/') . RP_DASHBOARD_PATH . '?session=' . (int)$session['id'];
        $ext = mail_clean($extName);
        $agentName = mail_clean((string)$a['name']);
        $sent = false;
        foreach ($to as $r) {
            if (empty($r['email'])) {
                continue;
            }
            $text = 'Hi ' . mail_clean((string)$r['name']) . ",\n\n$ext (an outside evaluator) scored $agentName's role play on $topic: $total of $max.\n\nThe scores wait for your confirmation and do not count until you confirm them.\nOpen the session (login required): $link\n";
            $html = '<div style="font-family:Arial,Helvetica,sans-serif;color:#24333A;line-height:1.55;max-width:520px"><p>' . rp_h('Hi ' . mail_clean((string)$r['name']) . ',') . '</p><p><b>' . rp_h($ext)
                . '</b> (an outside evaluator) scored <b>' . rp_h($agentName) . '</b>&rsquo;s role play on ' . rp_h($topic) . ': <b>' . $total . ' of ' . $max . '</b>.</p>'
                . '<p>The scores wait for your confirmation and do not count until you confirm them.</p><p><a href="' . rp_h($link) . '" style="display:inline-block;background:#24333A;color:#FFFFFF;text-decoration:none;padding:10px 18px;border-radius:999px">Open the session</a></p>'
                . '<p style="font-size:12px;color:#5C6870">Login required. Please do not forward this email.</p></div>';
            $mailer->send((string)$r['email'], 'Role play: ' . $ext . ' scored ' . $agentName . ' (' . $total . '/' . $max . ')', $html, $text);
            $sent = true;
        }
        return $sent;
    } catch (Throwable $e) {
        error_log('roleplay: leader email failed: ' . $e->getMessage());
        return false;
    }
}

/* ------------------------------------------------------------------------------------------------ super admin: topics, criteria, pass mark */

function rp_need_super(array $me, string $what): void
{
    if (!rp_is_super($me)) {
        throw new HttpError(403, "Only the super admin can $what.");
    }
}

function rp_clean_topic_name(mixed $raw): string
{
    $n = trim(preg_replace('/\s+/u', ' ', is_string($raw) ? $raw : '') ?? '');
    if ($n === '' || mb_strlen($n) > 80) {
        throw new HttpError(422, 'Enter a topic name (up to 80 characters).');
    }
    return $n;
}

function rp_topic_taken(PDO $pdo, string $name, int $exceptId = 0): bool
{
    $st = $pdo->prepare('SELECT id FROM rp_topics WHERE LOWER(name) = ? AND id <> ?');
    $st->execute([mb_strtolower($name), $exceptId]);
    return (bool)$st->fetchColumn();
}

function rp_topic_add(PDO $pdo, array $me, mixed $name): array
{
    rp_need_super($me, 'add topics');
    $n = rp_clean_topic_name($name);
    if (rp_topic_taken($pdo, $n)) {
        throw new HttpError(409, 'There is already a topic with that name.');
    }
    $order = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM rp_topics')->fetchColumn() + 1;
    $pdo->prepare('INSERT INTO rp_topics (name, active, sort_order, created_at) VALUES (?,1,?,?)')->execute([$n, $order, rp_utc(time())]);
    audit($pdo, (int)$me['id'], 'roleplay.topic_add', null, ['name' => $n]);
    return rp_topics($pdo);
}

function rp_topic_rename(PDO $pdo, array $me, int $id, mixed $name): array
{
    rp_need_super($me, 'rename topics');
    $n = rp_clean_topic_name($name);
    if (rp_topic_taken($pdo, $n, $id)) {
        throw new HttpError(409, 'There is already a topic with that name.');
    }
    $st = $pdo->prepare('UPDATE rp_topics SET name = ? WHERE id = ?');
    $st->execute([$n, $id]);
    if (!isset(rp_topic_names($pdo)[$id])) {
        throw new HttpError(404, 'Topic not found.');
    }
    audit($pdo, (int)$me['id'], 'roleplay.topic_rename', null, ['id' => $id, 'name' => $n]);
    return rp_topics($pdo);
}

/** A topic is retired, never deleted, so old sessions keep their topic. Retired topics cannot be picked for new sessions. */
function rp_topic_set_active(PDO $pdo, array $me, int $id, bool $on): array
{
    rp_need_super($me, 'retire or restore topics');
    if (!isset(rp_topic_names($pdo)[$id])) {
        throw new HttpError(404, 'Topic not found.');
    }
    $pdo->prepare('UPDATE rp_topics SET active = ? WHERE id = ?')->execute([$on ? 1 : 0, $id]);
    audit($pdo, (int)$me['id'], $on ? 'roleplay.topic_on' : 'roleplay.topic_off', null, ['id' => $id]);
    return rp_topics($pdo);
}

/**
 * Saves new criteria as a new version. Sessions already scored keep the version they were scored with. The maximum points
 * must add up to 100. The pass mark belongs to the version, so a pass already earned never changes.
 * @param array{skills?:mixed,pass_mark?:mixed} $in
 */
function rp_save_rubric(PDO $pdo, array $me, array $in, ?int $now = null): array
{
    rp_need_super($me, 'change the scoring criteria');
    $now ??= time();
    $raw = $in['skills'] ?? null;
    if (!is_array($raw) || !array_is_list($raw) || count($raw) < 1 || count($raw) > 12) {
        throw new HttpError(422, 'Add between 1 and 12 skills.');
    }
    $pass = $in['pass_mark'] ?? null;
    if (!is_numeric($pass) || (string)(int)$pass !== (string)(int)(string)$pass || (int)$pass < 1 || (int)$pass > 100) {
        throw new HttpError(422, 'The pass mark must be a whole number from 1 to 100.');
    }
    $skills = [];
    $keys = [];
    $sum = 0;
    foreach ($raw as $i => $r) {
        $label = 'Skill ' . ($i + 1);
        if (!is_array($r)) {
            throw new HttpError(422, "$label is not valid.");
        }
        $en = trim((string)($r['name_en'] ?? ''));
        $zh = trim((string)($r['name_zh'] ?? ''));
        if ($en === '' || mb_strlen($en) > 60 || mb_strlen($zh) > 60) {
            throw new HttpError(422, "$label needs a name (up to 60 characters).");
        }
        $max = $r['max'] ?? null;
        if (!is_numeric($max) || (string)(int)$max !== (string)(int)(string)$max || (int)$max < 1 || (int)$max > 100) {
            throw new HttpError(422, "$label: the maximum points must be a whole number from 1 to 100.");
        }
        $key = trim((string)($r['key'] ?? ''));
        if ($key === '') {
            $key = 'skill' . ($i + 1);
        }
        if (preg_match('/^[a-z][a-z0-9_]{1,19}$/', $key) !== 1 || isset($keys[$key])) {
            throw new HttpError(422, "$label has a key that is not valid or is used twice.");
        }
        $keys[$key] = true;
        $bands = [];
        foreach (is_array($r['bands'] ?? null) ? $r['bands'] : [] as $b) {
            $lo = $b['lo'] ?? null;
            $hi = $b['hi'] ?? null;
            $text = trim((string)($b['text'] ?? ''));
            if (!is_numeric($lo) || !is_numeric($hi) || (int)$lo < 0 || (int)$hi > (int)$max || (int)$lo > (int)$hi || $text === '' || mb_strlen($text) > 200) {
                throw new HttpError(422, "$label has a score band that is not valid (from, to, description).");
            }
            $bands[] = ['lo' => (int)$lo, 'hi' => (int)$hi, 'text' => $text];
        }
        if (count($bands) > 8) {
            throw new HttpError(422, "$label can have up to 8 score bands.");
        }
        $skills[] = ['key' => $key, 'name_en' => $en, 'name_zh' => $zh, 'max' => (int)$max, 'bands' => $bands];
        $sum += (int)$max;
    }
    if ($sum !== 100) {
        throw new HttpError(422, 'The maximum points of all skills must add up to 100 (they add up to ' . $sum . ').');
    }
    $pdo->prepare('INSERT INTO rp_rubrics (rubric_json, pass_mark, created_by, created_at) VALUES (?,?,?,?)')
        ->execute([json_encode($skills, JSON_UNESCAPED_UNICODE), (int)$pass, (int)$me['id'], rp_utc($now)]);
    $r = rp_rubric($pdo);
    audit($pdo, (int)$me['id'], 'roleplay.rubric', null, ['version' => $r['version'], 'pass_mark' => (int)$pass]);
    return $r;
}
