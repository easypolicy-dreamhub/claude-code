<?php
declare(strict_types=1);
/** php -I run.php <fake-home>   Checks every rule in BRIEF-role-play-tracker.md against a throwaway SQLite database. */
$home = rtrim((string)($argv[1] ?? ''), '/');
if (!is_dir("$home/private/lib")) { fwrite(STDERR, "usage: php -I run.php <fake-home>\n"); exit(2); }
require __DIR__ . '/harness.php';
require "$home/private/lib/roleplay.php";
require "$home/private/lib/tools.php";

$pass = 0; $fail = 0;
function ok(string $name, bool $cond, string $extra = ''): void { global $pass, $fail; if ($cond) { $pass++; } else { $fail++; echo "FAIL  $name $extra\n"; } }
function refuses(string $name, int $status, callable $f): void
{
    try { $f(); ok($name, false, '(no error thrown)'); }
    catch (HttpError $e) { ok($name, $e->status === $status, "(got {$e->status}: {$e->getMessage()}, wanted $status)"); }
}
function S(array $over = []): array { return array_replace(['questioning' => 16, 'listening' => 16, 'tone' => 6, 'body' => 9, 'expression' => 15, 'objection' => null], $over); }

$pdo = rp_test_db();
rp_test_members($pdo);
$config = ['base_url' => 'https://example.test', 'ip_salt' => 's', 'mail' => []];
$mailer = new MemoryMailer();
$map = load_member_map($pdo);
$M = static fn (int $id): array => $map[$id];
$NOW = (int)strtotime('2026-03-21 10:00:00 UTC');
$D1 = '2026-03-14'; $D2 = '2026-03-21';

/* ---- 1. start-up data and the schema file */
rp_seed($pdo); rp_seed($pdo);
$topics = rp_topics($pdo);
ok('seed: nine topics, once', count($topics) === 9 && $topics[0]['name'] === 'Income Protection' && $topics[8]['name'] === 'Legacy Planning');
ok('seed: one rubric, pass mark 85, maximums add up to 100', (int)$pdo->query('SELECT COUNT(*) FROM rp_rubrics')->fetchColumn() === 1 && rp_rubric($pdo)['pass_mark'] === 85 && rp_rubric_max(rp_rubric($pdo)) === 100);
$rub = rp_rubric($pdo); $sk = $rub['skills'];
ok('rubric: six skills in paper order, Simplified Chinese', array_column($sk, 'key') === ['questioning','listening','tone','body','expression','objection'] && $sk[0]['name_zh'] === '提问' && $sk[5]['name_zh'] === '反对意见处理' && str_contains($sk[1]['bands'][3]['text'], '质量'));

/* ---- 2. the four evaluations on the paper sheet */
$ex = [
  [S(), 62], [S(['tone' => 7]), 63],
  [['questioning' => 14, 'listening' => 16, 'tone' => 8, 'body' => 9, 'expression' => 14, 'objection' => 13], 74],
  [['questioning' => 15, 'listening' => 16, 'tone' => 8, 'body' => 9, 'expression' => 16, 'objection' => 16], 80],
];
foreach ($ex as $i => [$sc, $want]) { $t = rp_totals($sk, $sc); ok("example sheet #" . ($i + 1) . " totals $want", $t['total'] === $want && $t['max'] === 100, "(got {$t['total']})"); }
$t = rp_totals($sk, S());
ok('not assessed: total out of 100, assessed score shown separately', $t['total'] === 62 && $t['assessed_total'] === 62 && $t['assessed_max'] === 80 && $t['unassessed'] === ['objection']);

/* ---- 3. who may score and who may be scored */
ok('Team members and interns can be scored', rp_can_be_scored($M(5)) && rp_can_be_scored($M(6)));
ok('tester, training committee, removed and admin-labelled cannot be scored', !rp_can_be_scored($M(9)) && !rp_can_be_scored($M(11)) && !rp_can_be_scored($M(10)) && !rp_can_be_scored($M(1)));
ok('UM and GM are leaders', rp_is_leader($map, $M(3)) && rp_is_leader($map, $M(2)) && rp_is_leader($map, $M(7)));
ok('an agent with someone below is an unofficial leader', rp_is_leader($map, $M(4)));
ok('an agent with nobody below is not; nor is an intern', !rp_is_leader($map, $M(5)) && !rp_is_leader($map, $M(6)) && !rp_is_leader($map, $M(8)));
ok('a leader outside the line can score (same team is enough)', rp_can_score($map, $M(7), 5));
ok('nobody scores themselves', !rp_can_score($map, $M(3), 3) && !rp_can_score($map, $M(1), 1));
ok('the super admin can score a team member', rp_can_score($map, $M(1), 5));
ok('the presenter list: leaders get it, agents do not', count(rp_presenters($map, $M(7))) > 0 && rp_presenters($map, $M(5)) === []);
ok('presenter list holds only scoreable members, never self', !in_array(9, array_column(rp_presenters($map, $M(7)), 'id'), true) && !in_array(7, array_column(rp_presenters($map, $M(7)), 'id'), true) && in_array(6, array_column(rp_presenters($map, $M(7)), 'id'), true));

/* ---- 4. scoring: refusals */
$base = ['agent_id' => 5, 'topic_id' => 1, 'date' => $D1, 'scores' => S(), 'comment' => 'ok'];
refuses('refuse: an agent without a team scoring', 403, fn () => rp_add_evaluation($pdo, $map, $M(8), $base, $NOW));
refuses('refuse: scoring yourself', 403, fn () => rp_add_evaluation($pdo, $map, $M(3), ['agent_id' => 3] + $base, $NOW));
refuses('refuse: scoring a tester', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['agent_id' => 9] + $base, $NOW));
refuses('refuse: a score above its maximum', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['scores' => S(['tone' => 11])] + $base, $NOW));
refuses('refuse: a negative score', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['scores' => S(['tone' => -1])] + $base, $NOW));
refuses('refuse: a decimal score', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['scores' => S(['tone' => 6.5])] + $base, $NOW));
refuses('refuse: a skill left out', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['scores' => array_diff_key(S(), ['tone' => 1])] + $base, $NOW));
refuses('refuse: an unknown skill', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['scores' => S() + ['charm' => 5]] + $base, $NOW));
refuses('refuse: nothing scored at all', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['scores' => array_fill_keys(array_column($sk, 'key'), null)] + $base, $NOW));
refuses('refuse: a date in the future', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['date' => '2026-04-30'] + $base, $NOW));
refuses('refuse: a made-up date', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['date' => '2026-02-30'] + $base, $NOW));
refuses('refuse: a topic that does not exist', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['topic_id' => 999] + $base, $NOW));
refuses('refuse: a comment over 2000 characters', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['comment' => str_repeat('x', 2001)] + $base, $NOW));
ok('refused attempts saved nothing', (int)$pdo->query('SELECT COUNT(*) FROM rp_sessions')->fetchColumn() === 0);

/* ---- 5. scoring: the paper example, Sharon, Income Protection, Quintus (outside the line) and Uma */
$r1 = rp_add_evaluation($pdo, $map, $M(7), ['notes' => ['tone' => 'same tone throughout, vary it'], 'takeaway' => 'Info sharing to feeling transfer'] + $base, $NOW);
ok('Quintus (outside the line) scored Sharon, a new session started', $r1['session_id'] > 0 && $r1['warning'] === null);
$s1 = $r1['session_id'];
refuses('refuse: the same leader scoring the same session twice', 409, fn () => rp_add_evaluation($pdo, $map, $M(7), ['session_id' => $s1] + $base, $NOW));
$r2 = rp_add_evaluation($pdo, $map, $M(3), ['session_id' => $s1, 'scores' => S(['questioning' => 14, 'tone' => 8, 'expression' => 14, 'objection' => 13, 'body' => 9, 'listening' => 16])] + $base, $NOW);
ok('Uma joined the same session', $r2['session_id'] === $s1);
refuses('refuse: joining someone else\'s session with another agent id', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['session_id' => $s1, 'agent_id' => 4] + $base, $NOW));
$v = rp_session_view($pdo, $map, $M(5), $s1, $NOW);
ok('session shows both evaluators side by side', count($v['evaluations']) === 2 && $v['summary']['confirmed'] === 2);
ok('session score is the average of the confirmed evaluations: (62 + 74) / 2 = 68', $v['summary']['score'] === 68.0 && $v['summary']['passed'] === false, '(got ' . var_export($v['summary']['score'], true) . ')');
ok('the audit log recorded the scoring', (int)$pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'roleplay.evaluate'")->fetchColumn() === 2);

/* ---- 6. who sees what */
ok('Sharon sees her own session', rp_can_view_agent($map, $M(5), 5));
ok('Uma, Gina and the super admin (above Sharon) see it', rp_can_view_agent($map, $M(3), 5) && rp_can_view_agent($map, $M(2), 5) && rp_can_view_agent($map, $M(1), 5));
ok('Ahmad (same level) and Sam (other branch) do not', !rp_can_view_agent($map, $M(4), 5) && !rp_can_view_agent($map, $M(8), 5));
$vq = rp_session_view($pdo, $map, $M(7), $s1, $NOW);
ok('Quintus, outside the line, sees only the session he scored, and only his own scores', count($vq['evaluations']) === 1 && $vq['evaluations'][0]['mine'] && $vq['can_invite'] === false && $vq['invites'] === []);
refuses('refuse: Sam opening that session (same answer as "does not exist")', 404, fn () => rp_session_view($pdo, $map, $M(8), $s1, $NOW));
refuses('refuse: Ahmad opening Sharon\'s agent page', 404, fn () => rp_agent_detail($pdo, $map, $M(4), 5));
ok('Uma opens Sharon\'s agent page', rp_agent_detail($pdo, $map, $M(3), 5)['agent']['name'] === 'Sharon');
ok('Sharon opens her own agent page', count(rp_agent_detail($pdo, $map, $M(5), 5)['topics']) === 1);

/* ---- 7. editing and deleting */
refuses('refuse: Uma editing Quintus\'s scores', 403, fn () => rp_update_evaluation($pdo, $map, $M(3), $r1['evaluation_id'], $base, $NOW));
refuses('refuse: Sharon editing her own scores', 403, fn () => rp_update_evaluation($pdo, $map, $M(5), $r1['evaluation_id'], $base, $NOW));
rp_update_evaluation($pdo, $map, $M(7), $r1['evaluation_id'], ['scores' => S(['tone' => 6, 'objection' => null])] + $base, $NOW);
$ed = $pdo->query("SELECT detail FROM audit_log WHERE action = 'roleplay.edit'")->fetchColumn();
ok('Quintus edited his own; the audit log keeps the old and new values', is_string($ed) && str_contains($ed, '"before"') && str_contains($ed, '"after"'));
rp_update_evaluation($pdo, $map, $M(1), $r1['evaluation_id'], $base, $NOW);
ok('the super admin may edit any evaluation', true);
refuses('refuse: Sam deleting Quintus\'s evaluation', 403, fn () => rp_delete_evaluation($pdo, $map, $M(8), $r1['evaluation_id']));
$rX = rp_add_evaluation($pdo, $map, $M(3), ['agent_id' => 4, 'topic_id' => 2] + $base, $NOW);
$del = rp_delete_evaluation($pdo, $map, $M(3), $rX['evaluation_id']);
ok('deleting the last evaluation removes the empty session', $del['session_deleted'] === true && (int)$pdo->query('SELECT COUNT(*) FROM rp_sessions WHERE id = ' . $rX['session_id'])->fetchColumn() === 0);

/* ---- 8. pass once, passed always; best and latest */
$pdo->exec('DELETE FROM rp_evaluations'); $pdo->exec('DELETE FROM rp_sessions');
$hi = ['questioning' => 18, 'listening' => 18, 'tone' => 9, 'body' => 9, 'expression' => 18, 'objection' => 18];     // 90
$lo = S(['objection' => 10]);                                                                                         // 72
$a = rp_add_evaluation($pdo, $map, $M(3), ['date' => '2026-03-01', 'scores' => $lo] + $base, $NOW);
$b = rp_add_evaluation($pdo, $map, $M(3), ['date' => '2026-03-08', 'scores' => $hi] + $base, $NOW);
$c = rp_add_evaluation($pdo, $map, $M(3), ['date' => '2026-03-15', 'scores' => $lo] + $base, $NOW);
$tp = rp_topic_summaries($pdo, [5])[5][1];
ok('topic passed after one 90', $tp['passed'] === true && $tp['best'] === 90.0);
ok('a later lower score does not undo the pass; latest is 72', $tp['passed'] === true && $tp['latest'] === 72.0 && $tp['count'] === 3);

/* ---- 9. the new-topic warning (shown, never blocks) */
$pdo->exec('DELETE FROM rp_evaluations'); $pdo->exec('DELETE FROM rp_sessions');
rp_add_evaluation($pdo, $map, $M(3), ['date' => '2026-03-01', 'scores' => $lo] + $base, $NOW);      // Income Protection, 72: not passed
ok('warning when starting a new topic while another is not passed', rp_new_topic_warning($pdo, 5, 2)['topic'] === 'Income Protection' && rp_new_topic_warning($pdo, 5, 2)['best'] === 72.0);
$w = rp_add_evaluation($pdo, $map, $M(3), ['topic_id' => 2, 'date' => '2026-03-05', 'scores' => $lo] + $base, $NOW);
ok('the warning comes with the save, and the save still happens', $w['warning'] !== null && $w['session_id'] > 0);
ok('no warning for a topic the agent already started', rp_new_topic_warning($pdo, 5, 1) === null);
rp_add_evaluation($pdo, $map, $M(3), ['date' => '2026-03-06', 'scores' => $hi] + $base, $NOW);      // Income Protection passed
ok('no warning once the other topics are passed (Medical Concept still unpassed warns)', rp_new_topic_warning($pdo, 5, 3)['topic'] === 'Medical Concept');
ok('no warning for an agent with no history', rp_new_topic_warning($pdo, 8, 1) === null);

/* ---- 10. outside evaluator link ---- */
$pdo->exec('DELETE FROM rp_evaluations'); $pdo->exec('DELETE FROM rp_sessions'); $pdo->exec('DELETE FROM audit_log');
$sess = rp_add_evaluation($pdo, $map, $M(3), ['scores' => $lo] + $base, $NOW)['session_id'];
refuses('refuse: Sam making a link for Sharon\'s session', 404, fn () => rp_create_invite($pdo, $config, $map, $M(8), $sess, $NOW));
refuses('refuse: Quintus (not above Sharon) making a link', 404, fn () => rp_create_invite($pdo, $config, $map, $M(7), $sess, $NOW));
$inv = rp_create_invite($pdo, $config, $map, $M(5), $sess, $NOW);         // the agent herself
ok('Sharon makes a link; it points at the public folder and carries a 64-character code', preg_match('#^https://example\.test/roleplay/\?k=([a-f0-9]{64})$#', $inv['link'], $mm) === 1);
$tok = $mm[1];
ok('only the hash is stored, never the code', (int)$pdo->query("SELECT COUNT(*) FROM rp_invites WHERE token_hash = '$tok'")->fetchColumn() === 0 && (int)$pdo->query('SELECT COUNT(*) FROM rp_invites WHERE token_hash = "' . hash('sha256', $tok) . '"')->fetchColumn() === 1);
$info = rp_public_info($pdo, $tok, $NOW);
ok('the public page shows only the first name, topic, date, criteria and expiry', array_keys($info) === ['agent', 'topic', 'date', 'skills', 'expires_at'] && $info['agent'] === 'Sharon' && $info['topic'] === 'Income Protection' && count($info['skills']) === 6);
ok('nothing from the other evaluations leaks into the public info', !str_contains(json_encode($info), 'scores') && !str_contains(json_encode($info), 'Uma') && !str_contains(json_encode($info), 'comment'));
refuses('refuse: a malformed code', 404, fn () => rp_public_info($pdo, 'abc', $NOW));
refuses('refuse: a well-formed code that does not exist', 404, fn () => rp_public_info($pdo, str_repeat('a', 64), $NOW));
refuses('refuse: expired after 7 days', 410, fn () => rp_public_info($pdo, $tok, $NOW + 7 * 86400 + 5));
$sub = ['code' => $tok, 'name' => 'Daniel Lim', 'phone' => '012-345 6789', 'scores' => ['questioning' => 20, 'listening' => 20, 'tone' => 10, 'body' => 10, 'expression' => 20, 'objection' => 20], 'comment' => 'Great'];
refuses('refuse: no name', 422, fn () => rp_public_submit($pdo, $config, $mailer, $tok, ['name' => ''] + $sub, $NOW));
refuses('refuse: a bad phone number', 422, fn () => rp_public_submit($pdo, $config, $mailer, $tok, ['phone' => 'abc'] + $sub, $NOW));
refuses('refuse: a score above the maximum', 422, fn () => rp_public_submit($pdo, $config, $mailer, $tok, ['scores' => ['questioning' => 21] + $sub['scores']] + $sub, $NOW));
ok('refused submissions did not use the link up', (int)$pdo->query('SELECT COUNT(*) FROM rp_invites WHERE used_at IS NOT NULL')->fetchColumn() === 0);
$mailer->sent = [];
ok('the outside evaluator submits', rp_public_submit($pdo, $config, $mailer, $tok, $sub, $NOW) === ['ok' => true]);
refuses('the link works once only', 410, fn () => rp_public_submit($pdo, $config, $mailer, $tok, $sub, $NOW));
refuses('a used link shows no page either', 410, fn () => rp_public_info($pdo, $tok, $NOW));
ok('the evaluation waits as pending', $pdo->query("SELECT status FROM rp_evaluations WHERE ext_name = 'Daniel Lim'")->fetchColumn() === 'pending');
ok('the agent\'s direct leader (Uma) was emailed, with no scores page link that works without a login', count($mailer->sent) === 1 && $mailer->sent[0]['to'] === 'uma@test.local' && str_contains($mailer->sent[0]['text'], '/members/role-play-tracker/?session=' . $sess));
$vs = rp_session_view($pdo, $map, $M(3), $sess, $NOW);
ok('pending scores do NOT count: the average is still Uma\'s 72', $vs['summary']['score'] === 72.0 && $vs['summary']['pending'] === 1 && $vs['summary']['confirmed'] === 1);
ok('Uma sees the pending badge, can confirm, and sees the outsider\'s phone', $vs['evaluations'][1]['status'] === 'pending' && $vs['evaluations'][1]['can_confirm'] && $vs['evaluations'][1]['phone'] === '0123456789');
$sv = rp_session_view($pdo, $map, $M(5), $sess, $NOW);
ok('Sharon sees the pending badge but cannot confirm her own scores', $sv['evaluations'][1]['can_confirm'] === false);
$pend = $vs['evaluations'][1]['id'];
refuses('refuse: Sharon confirming her own outside scores', 403, fn () => rp_decide_evaluation($pdo, $map, $M(5), $pend, true, $NOW));
refuses('refuse: Quintus (not above her) confirming', 403, fn () => rp_decide_evaluation($pdo, $map, $M(7), $pend, true, $NOW));
ok('Uma has one waiting for her', count(rp_pending_list($pdo, $map, $M(3))) === 1 && rp_pending_list($pdo, $map, $M(7)) === []);
rp_decide_evaluation($pdo, $map, $M(3), $pend, true, $NOW);
$vs = rp_session_view($pdo, $map, $M(3), $sess, $NOW);
ok('after Uma confirms, the average includes it: (72 + 100) / 2 = 86 and the topic passes', $vs['summary']['score'] === 86.0 && $vs['summary']['passed'] === true);
refuses('refuse: confirming twice', 409, fn () => rp_decide_evaluation($pdo, $map, $M(3), $pend, true, $NOW));
// reject path + revoke + rate limit
$inv2 = rp_create_invite($pdo, $config, $map, $M(3), $sess, $NOW);      // an upline may make one too
preg_match('/k=([a-f0-9]{64})/', $inv2['link'], $m2);
rp_public_submit($pdo, $config, $mailer, $m2[1], ['name' => 'Eve', 'phone' => '+60123456789'] + $sub, $NOW);
$p2 = (int)$pdo->query("SELECT id FROM rp_evaluations WHERE ext_name = 'Eve'")->fetchColumn();
rp_decide_evaluation($pdo, $map, $M(1), $p2, false, $NOW);
ok('the super admin can reject; a rejected evaluation never counts', rp_session_view($pdo, $map, $M(1), $sess, $NOW)['summary']['confirmed'] === 2);
$inv3 = rp_create_invite($pdo, $config, $map, $M(5), $sess, $NOW); preg_match('/k=([a-f0-9]{64})/', $inv3['link'], $m3);
$invId = (int)$pdo->query('SELECT MAX(id) FROM rp_invites')->fetchColumn();
rp_revoke_invite($pdo, $map, $M(5), $invId);
refuses('a cancelled link stops working', 410, fn () => rp_public_info($pdo, $m3[1], $NOW));
refuses('refuse: Sam cancelling Sharon\'s link', 404, fn () => rp_revoke_invite($pdo, $map, $M(8), $invId));
for ($i = 0; $i < 60; $i++) { rp_rate_limit($pdo, $config, '203.0.113.9', $NOW); }
refuses('rate limit: the 61st request in ten minutes is refused', 429, fn () => rp_rate_limit($pdo, $config, '203.0.113.9', $NOW));
ok('another address is not affected, and the window moves on', (function () use ($pdo, $config, $NOW) { rp_rate_limit($pdo, $config, '203.0.113.10', $NOW); rp_rate_limit($pdo, $config, '203.0.113.9', $NOW + 700); return true; })());
$mailer->fail = true;
$inv4 = rp_create_invite($pdo, $config, $map, $M(5), $sess, $NOW); preg_match('/k=([a-f0-9]{64})/', $inv4['link'], $m4);
ok('a mail failure never loses the scores', rp_public_submit($pdo, $config, $mailer, $m4[1], ['name' => 'Fay'] + $sub, $NOW) === ['ok' => true] && (int)$pdo->query("SELECT COUNT(*) FROM rp_evaluations WHERE ext_name = 'Fay'")->fetchColumn() === 1);
$mailer->fail = false;
// an agent at the top of the tree has no upline: the super admin is emailed instead
$mailer->sent = [];
$sOwner = rp_add_evaluation($pdo, $map, $M(1), ['agent_id' => 2, 'scores' => $lo] + $base, $NOW)['session_id'];     // Gina's upline is the owner, so test the no-upline path with a member that has none
$pdo->exec("INSERT INTO members (id, name, email, member_type, rank_label, upline_id, is_admin, is_active) VALUES (20, 'Top Agent', 'top@test.local', 'team', 'agent', NULL, 0, 1)");
$map = load_member_map($pdo);
$sTop = rp_add_evaluation($pdo, $map, $M(1), ['agent_id' => 20, 'scores' => $lo] + $base, $NOW)['session_id'];
$iT = rp_create_invite($pdo, $config, $map, $M(1), $sTop, $NOW); preg_match('/k=([a-f0-9]{64})/', $iT['link'], $mT);
rp_public_submit($pdo, $config, $mailer, $mT[1], ['name' => 'Zed'] + $sub, $NOW);
ok('an agent with no upline: the super admin is emailed', count($mailer->sent) === 1 && $mailer->sent[0]['to'] === 'owner@test.local');
ok('a third evaluator place can be filled by an outside link', is_array(rp_create_invite($pdo, $config, $map, $M(1), $sTop, $NOW)));
refuses('a session cannot collect more than three evaluators (scores and open links together)', 409, fn () => rp_create_invite($pdo, $config, $map, $M(1), $sTop, $NOW));

/* ---- 11. reflection */
refuses('refuse: Uma writing the agent\'s reflection', 403, fn () => rp_set_reflection($pdo, $M(3), $sess, 'x'));
ok('the agent writes her reflection', rp_set_reflection($pdo, $M(5), $sess, 'Ask deeper questions') === 'Ask deeper questions' && rp_session_view($pdo, $map, $M(5), $sess, $NOW)['session']['reflection'] === 'Ask deeper questions');

/* ---- 12. criteria versions and the pass mark */
$beforeV = rp_session_view($pdo, $map, $M(3), $sess, $NOW)['rubric']['version'];
refuses('refuse: criteria that do not add up to 100', 422, fn () => rp_save_rubric($pdo, $M(1), ['pass_mark' => 85, 'skills' => [['name_en' => 'A', 'max' => 60, 'bands' => []]]], $NOW));
refuses('refuse: the Team leader changing criteria', 403, fn () => rp_save_rubric($pdo, $M(3), ['pass_mark' => 85, 'skills' => $sk], $NOW));
refuses('refuse: a pass mark of 0', 422, fn () => rp_save_rubric($pdo, $M(1), ['pass_mark' => 0, 'skills' => $sk], $NOW));
refuses('refuse: a band outside the maximum', 422, fn () => rp_save_rubric($pdo, $M(1), ['pass_mark' => 85, 'skills' => [['name_en' => 'A', 'max' => 100, 'bands' => [['lo' => 0, 'hi' => 120, 'text' => 'x']]]]], $NOW));
$new = [['key' => 'quest', 'name_en' => 'Questioning', 'name_zh' => '提问', 'max' => 50, 'bands' => [['lo' => 0, 'hi' => 50, 'text' => '全部']]], ['name_en' => 'Closing', 'name_zh' => '成交', 'max' => 50, 'bands' => []]];
$v2 = rp_save_rubric($pdo, $M(1), ['pass_mark' => 95, 'skills' => $new], $NOW);
ok('new criteria are saved as version 2 with the new pass mark', $v2['version'] === $beforeV + 1 && $v2['pass_mark'] === 95 && rp_rubric_max($v2) === 100 && $v2['skills'][1]['key'] === 'skill2');
$old = rp_session_view($pdo, $map, $M(3), $sess, $NOW);
ok('the old session still shows the criteria it was scored with', $old['rubric']['version'] === $beforeV && count($old['rubric']['skills']) === 6);
ok('a pass already earned stays a pass after the pass mark rises to 95', $old['summary']['passed'] === true && rp_topic_summaries($pdo, [5])[5][1]['passed'] === true);
$n2 = rp_add_evaluation($pdo, $map, $M(3), ['agent_id' => 4, 'topic_id' => 4, 'scores' => ['quest' => 45, 'skill2' => 45]] + $base, $NOW);
ok('new sessions use the newest version; a pass needs the new 95 (90 fails)', rp_session_view($pdo, $map, $M(3), $n2['session_id'], $NOW)['summary']['passed'] === false && rp_session_view($pdo, $map, $M(3), $n2['session_id'], $NOW)['rubric']['version'] === $v2['version']);

/* ---- 13. topics ---- */
refuses('refuse: a Team leader adding a topic', 403, fn () => rp_topic_add($pdo, $M(3), 'New'));
$tl = rp_topic_add($pdo, $M(1), 'Savings Plan');
ok('the super admin adds a topic', count($tl) === 10 && end($tl)['name'] === 'Savings Plan');
refuses('refuse: a topic with the same name in other letters', 409, fn () => rp_topic_add($pdo, $M(1), 'savings plan'));
rp_topic_rename($pdo, $M(1), 10, 'Savings Planning');
rp_topic_set_active($pdo, $M(1), 10, false);
refuses('refuse: scoring on a retired topic', 422, fn () => rp_add_evaluation($pdo, $map, $M(3), ['topic_id' => 10] + $base, $NOW));
ok('retired topics keep their history and can come back', rp_topic_names($pdo)[10] === 'Savings Planning' && rp_topic_set_active($pdo, $M(1), 10, true)[9]['active'] === true);

/* ---- 14. the team table and first screen ---- */
rp_save_rubric($pdo, $M(1), ['pass_mark' => 85, 'skills' => $sk], $NOW);      // back to the six-skill criteria (a third version)
$pdo->exec('DELETE FROM rp_evaluations'); $pdo->exec('DELETE FROM rp_sessions'); $pdo->exec('DELETE FROM rp_invites');
$map = load_member_map($pdo);
rp_add_evaluation($pdo, $map, $M(7), ['agent_id' => 5, 'date' => '2026-03-20', 'scores' => $lo] + $base, $NOW);                  // Sharon: IP 72 (unpassed)
rp_add_evaluation($pdo, $map, $M(7), ['agent_id' => 5, 'topic_id' => 2, 'date' => '2026-03-21', 'scores' => $lo] + $base, $NOW);  // Sharon moved on to Medical
$tt = rp_team_table($pdo, $map, $M(3), $NOW)['agents'];
$names = array_column($tt, 'name');
ok('Uma\'s team table: her Team downline only (Ahmad, Sharon), never Sam or the tester; Ivy is in the interns list', $names === ['Ahmad', 'Sharon'] && array_column(rp_team_table($pdo, $map, $M(3), $NOW)['interns'], 'name') === ['Ivy Intern']);
$sh = $tt[1];
ok('moved on without passing is flagged for Sharon; Ahmad has had no role play (idle)', $sh['moved_on'] === ['Income Protection'] && $sh['idle'] === false && $tt[0]['idle'] === true);
ok('table cells carry the status and best score', $sh['topics'][1]['status'] === 'progress' && $sh['topics'][1]['best'] === 72.0);
ok('an agent with nobody below has no team table; the super admin sees everyone scoreable', rp_team_table($pdo, $map, $M(8), $NOW) === null && count(rp_team_table($pdo, $map, $M(1), $NOW)['agents']) === 7 && count(rp_team_table($pdo, $map, $M(1), $NOW)['interns']) === 1);
$ov = rp_overview($pdo, $map, $M(5));
ok('first screen for an agent: her own results, no scoring list, no team', $ov['mine'] !== null && $ov['team'] === null && $ov['presenters'] === [] && $ov['me']['can_score'] === false && $ov['me']['is_agent'] === true);
$ov2 = rp_overview($pdo, $map, $M(1));
ok('first screen for the super admin: scoring list, team, can score', $ov2['me']['super'] && $ov2['me']['can_score'] && count($ov2['presenters']) === 8);
ok('weakest skill across sessions', rp_agent_detail($pdo, $map, $M(5), 5)['weakest']['key'] !== null);

/* ---- 15. finding a session to join ---- */
$f = rp_find_sessions($pdo, $map, $M(3), 5, 1, '2026-03-20');
ok('Uma can join Sharon\'s session of that day; Quintus (already scored it) cannot', count($f) === 1 && rp_find_sessions($pdo, $map, $M(7), 5, 1, '2026-03-20') === []);

/* ---- 16. the tool is registered ---- */
$cat = tool_catalog();
ok('32 tools in the catalog (31 before + Role Play Tracker)', count($cat) === 32);
$rt = tool_by_key('role-play-tracker');
ok('Role Play Tracker: Coaching group, folder role-play-tracker, not locked, not basic, a stored tick', $rt !== null && $rt['group'] === 'Coaching' && $rt['dir'] === 'role-play-tracker' && !$rt['locked'] && !$rt['basic'] && in_array('role-play-tracker', grantable_keys(), true));
ok('the gate maps /members/role-play-tracker/ to the tool', (tool_for_path('role-play-tracker/index.html')['key'] ?? '') === 'role-play-tracker');
ok('not ticked: refused; ticked: allowed; super admin: always', !can_use_tool($pdo, $M(5), RP_TOOL_KEY) && (function () use ($pdo, $map) { $pdo->exec("INSERT INTO tool_access (member_id, tool_key) VALUES (5, 'role-play-tracker')"); return can_use_tool($pdo, $map[5], RP_TOOL_KEY); })() && can_use_tool($pdo, $M(1), RP_TOOL_KEY));
ok('every other tool key is still there, in the same order', array_slice(array_column($cat, 'key'), 0, 4) === ['panel-finder', 'great-journey-finder', 'client-portal', 'protection-needs'] && in_array('mock-exam', array_column($cat, 'key'), true) && end($cat)['key'] === 'moments');

/* ---- 17. update 1: three evaluators at most, outside requests, interns ---- */
$pdo->exec('DELETE FROM rp_evaluations'); $pdo->exec('DELETE FROM rp_sessions'); $pdo->exec('DELETE FROM rp_invites');
$pdo->exec("INSERT INTO members (id, name, email, member_type, rank_label, upline_id, is_admin, is_active) VALUES (21, 'Nina Intern', 'nina@test.local', 'intern', 'agent', NULL, 0, 1)");
$map = rp_apply_intern_links($pdo, load_member_map($pdo));
$E = static fn (int $by, array $extra = []): array => rp_add_evaluation($pdo, $map, $M($by), ['agent_id' => 5, 'topic_id' => 1, 'date' => '2026-03-21', 'scores' => $lo] + $extra, $NOW);
$c = $E(3)['session_id'];
$E(7, ['session_id' => $c]); $E(2, ['session_id' => $c]);
refuses('a fourth inside evaluator is refused (three at most)', 409, fn () => $E(1, ['session_id' => $c]));
$c2 = $E(3, ['date' => '2026-03-22'])['session_id'];
$link = rp_create_invite($pdo, $config, $map, $M(3), $c2, $NOW); preg_match('/k=([a-f0-9]{64})/', $link['link'], $lk);
$E(7, ['session_id' => $c2, 'date' => '2026-03-22']);
refuses('two scores plus one open link fill the three places', 409, fn () => $E(2, ['session_id' => $c2]));
$iid = (int)$pdo->query("SELECT id FROM rp_invites WHERE session_id = $c2")->fetchColumn();
rp_revoke_invite($pdo, $map, $M(3), $iid);
ok('cancelling the link frees the place', is_array($E(2, ['session_id' => $c2])));
$c3 = $E(3, ['date' => '2026-03-23'])['session_id'];
$l3 = rp_create_invite($pdo, $config, $map, $M(3), $c3, $NOW); preg_match('/k=([a-f0-9]{64})/', $l3['link'], $k3);
rp_public_submit($pdo, $config, $mailer, $k3[1], ['name' => 'Olly'] + $sub, $NOW);
$E(7, ['session_id' => $c3, 'date' => '2026-03-23']);
refuses('a pending outside score takes a place', 409, fn () => $E(2, ['session_id' => $c3]));
$pe = (int)$pdo->query("SELECT id FROM rp_evaluations WHERE ext_name = 'Olly'")->fetchColumn();
rp_decide_evaluation($pdo, $map, $M(3), $pe, false, $NOW);
ok('rejecting that outside score frees the place', is_array($E(2, ['session_id' => $c3])));
ok('the session view says how many places are used', rp_session_view($pdo, $map, $M(3), $c3, $NOW)['slots'] === ['used' => 3, 'max' => RP_MAX_EVALUATORS]);

// agents and leaders start an outside request in one step
$pdo->exec('DELETE FROM rp_evaluations'); $pdo->exec('DELETE FROM rp_sessions'); $pdo->exec('DELETE FROM rp_invites');
$mailer->sent = [];
$req = rp_start_outside($pdo, $config, $map, $M(5), ['topic_id' => 1, 'date' => '2026-03-21'], $NOW);
ok('an agent asks an outside evaluator for herself: a session and a link in one step', preg_match('/\/roleplay\/\?k=[a-f0-9]{64}$/', $req['link']) === 1 && (int)$pdo->query('SELECT COUNT(*) FROM rp_sessions')->fetchColumn() === 1);
ok('the empty request is not a role play yet: no summary, no "moved on" flag', rp_topic_summaries($pdo, [5]) === [] && rp_agent_detail($pdo, $map, $M(5), 5)['topics'] === []);
$rq = fn (int $by) => array_column(rp_open_requests($pdo, $map, $M($by), $NOW), 'session_id');
ok('the request is listed for Sharon, her upline and the super admin, not for Sam', $rq(5) === [$req['session_id']] && $rq(3) === [$req['session_id']] && $rq(1) === [$req['session_id']] && $rq(8) === []);
refuses('refuse: Sharon starting one for Ahmad (she is not a leader)', 403, fn () => rp_start_outside($pdo, $config, $map, $M(5), ['agent_id' => 4, 'topic_id' => 1, 'date' => '2026-03-21'], $NOW));
refuses('refuse: a leader outside the line (Quintus) starting one for Sharon', 403, fn () => rp_start_outside($pdo, $config, $map, $M(7), ['agent_id' => 5, 'topic_id' => 1, 'date' => '2026-03-21'], $NOW));
refuses('refuse: a tester asking for a role play', 403, fn () => rp_start_outside($pdo, $config, $map, $M(9), ['topic_id' => 1, 'date' => '2026-03-21'], $NOW));
refuses('refuse: a future date', 422, fn () => rp_start_outside($pdo, $config, $map, $M(5), ['topic_id' => 1, 'date' => '2030-01-01'], $NOW));
ok('Uma (above Sharon) can start one for Sharon', is_array(rp_start_outside($pdo, $config, $map, $M(3), ['agent_id' => 5, 'topic_id' => 2, 'date' => '2026-03-21'], $NOW)));
preg_match('/k=([a-f0-9]{64})/', $req['link'], $rk);
rp_public_submit($pdo, $config, $mailer, $rk[1], ['name' => 'Ravi'] + $sub, $NOW);
ok('the outsider scores: it waits as pending, Uma is emailed, the request leaves the waiting list', rp_session_view($pdo, $map, $M(5), $req['session_id'], $NOW)['summary']['score'] === null && count($mailer->sent) === 1 && $mailer->sent[0]['to'] === 'uma@test.local' && !in_array($req['session_id'], $rq(5), true));

// interns: every leader sees every intern; "taken in by" is only inside this tool
$ivy = rp_team_table($pdo, $map, $M(7), $NOW)['interns'];
ok('every leader sees every intern (Quintus, in another branch, sees Ivy and Nina)', array_column($ivy, 'name') === ['Ivy Intern', 'Nina Intern']);
ok('a plain agent (Sam) sees no interns and has no team table', rp_team_table($pdo, $map, $M(8), $NOW) === null && !rp_can_view_agent($map, $M(8), 21) && !rp_can_view_agent($map, $M(9), 21));
ok('a leader (Quintus) can open an intern\'s results; the intern sees her own', rp_can_view_agent($map, $M(7), 21) && rp_can_view_agent($map, $map[21], 21));
refuses('refuse: a plain agent saying who took an intern in', 403, fn () => rp_set_recruiter($pdo, $map, $M(5), 21, 5));
refuses('refuse: the recruiter must be a Team member (not an intern)', 422, fn () => rp_set_recruiter($pdo, $map, $M(3), 21, 6));
refuses('refuse: a removed member as recruiter', 422, fn () => rp_set_recruiter($pdo, $map, $M(3), 21, 10));
refuses('refuse: setting a recruiter on someone who is not an intern', 422, fn () => rp_set_recruiter($pdo, $map, $M(3), 5, 4));
$sN = rp_add_evaluation($pdo, $map, $M(3), ['agent_id' => 21, 'topic_id' => 1, 'date' => '2026-03-21', 'scores' => $lo], $NOW)['session_id'];
$lN = rp_create_invite($pdo, $config, $map, $M(3), $sN, $NOW); preg_match('/k=([a-f0-9]{64})/', $lN['link'], $kN);
$mailer->sent = [];
rp_public_submit($pdo, $config, $mailer, $kN[1], ['name' => 'Nora'] + $sub, $NOW);
ok('an intern nobody took in: the outside score goes to the super admin', count($mailer->sent) === 1 && $mailer->sent[0]['to'] === 'owner@test.local');
$noraEval = (int)$pdo->query("SELECT id FROM rp_evaluations WHERE ext_name = 'Nora'")->fetchColumn();
refuses('refuse: Sharon confirming before she is the recruiter', 403, fn () => rp_decide_evaluation($pdo, $map, $M(5), $noraEval, true, $NOW));
ok('Sharon cannot see Nina before she took her in', !rp_can_view_agent($map, $M(5), 21));
ok('Uma sets Sharon as the one who took Nina in', rp_set_recruiter($pdo, $map, $M(3), 21, 5)['recruiter']['name'] === 'Sharon');
$map = rp_apply_intern_links($pdo, load_member_map($pdo));
ok('Sharon and her upline Uma now see Nina; Sam still does not', rp_can_view_agent($map, $M(5), 21) && rp_can_view_agent($map, $M(3), 21) && !rp_can_view_agent($map, $M(8), 21));
ok('Sharon (a plain agent) gets an Interns list with the one she took in, and no Team list', array_column(rp_team_table($pdo, $map, $M(5), $NOW)['interns'], 'name') === ['Nina Intern'] && rp_team_table($pdo, $map, $M(5), $NOW)['agents'] === []);
ok('taking an intern in does not make the agent a leader or give her scoring rights', !rp_is_leader($map, $M(5)) && !rp_can_score($map, $M(5), 4));
$mailer->sent = [];
$lN2 = rp_create_invite($pdo, $config, $map, $M(5), $sN, $NOW); preg_match('/k=([a-f0-9]{64})/', $lN2['link'], $kN2);
rp_public_submit($pdo, $config, $mailer, $kN2[1], ['name' => 'Nick'] + $sub, $NOW);
ok('now the outside score for Nina goes to Sharon', count($mailer->sent) === 1 && $mailer->sent[0]['to'] === 'sharon@test.local');
ok('Sharon can confirm Nina\'s outside score; Sam cannot', rp_can_confirm($map, $M(5), 21) && !rp_can_confirm($map, $M(8), 21) && !rp_can_confirm($map, $map[21], 21));
refuses('refuse: Sam confirming', 403, fn () => rp_decide_evaluation($pdo, $map, $M(8), $noraEval, true, $NOW));
ok('Sharon confirms it', rp_decide_evaluation($pdo, $map, $M(5), $noraEval, true, $NOW)['status'] === 'confirmed');
ok('the change is in the audit log', (int)$pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'roleplay.recruiter'")->fetchColumn() === 1);
$rl = rp_overview($pdo, $map, $M(3))['recruiters'];
ok('leaders get the list of Team members to choose from; a plain agent gets none', count($rl) >= 6 && rp_overview($pdo, $map, $M(5))['recruiters'] === []);
rp_set_recruiter($pdo, $map, $M(1), 21, 0);
$map = rp_apply_intern_links($pdo, load_member_map($pdo));
ok('clearing it takes Sharon\'s view away again', !rp_can_view_agent($map, $M(5), 21) && rp_team_table($pdo, $map, $M(5), $NOW) === null);
$pdo->exec('DROP TABLE rp_intern_links');
ok('if the new table is not there yet the tool still works', rp_apply_intern_links($pdo, load_member_map($pdo)) !== [] && rp_can_view_agent(rp_apply_intern_links($pdo, load_member_map($pdo)), $M(7), 21));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
