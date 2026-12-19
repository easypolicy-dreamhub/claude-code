<?php
// Tests the REAL private/lib/access.php and tools.php against SQLite with stubbed neighbours.
$d = sys_get_temp_dir() . '/ma_' . getmypid(); mkdir($d);
foreach (glob(__DIR__ . '/stubs/*.php') as $f) copy($f, $d . '/' . basename($f));
copy(__DIR__ . '/../home/private/lib/access.php', $d . '/access.php');
copy(__DIR__ . '/../../role-play-tracker/home/private/lib/tools.php', $d . '/tools.php');
require $d . '/access.php';
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE members (id INTEGER PRIMARY KEY, email TEXT, name TEXT, rank_label TEXT, upline_id INT, is_admin INT DEFAULT 0, is_active INT DEFAULT 1, is_team_admin INT DEFAULT 0, is_suspended INT DEFAULT 0, member_type TEXT DEFAULT 'team', deactivated_at TEXT, removal_batch TEXT)");
$pdo->exec("CREATE TABLE tool_access (member_id INT, tool_key TEXT)");
$pdo->exec("CREATE TABLE audit_log (id INTEGER PRIMARY KEY, actor_id INT, action TEXT, subject_id INT, detail TEXT)");
$pdo->exec("INSERT INTO members (id,email,name,rank_label,is_admin,member_type) VALUES (1,'boss@x.com','Boss','group_manager',1,'team')");
$pdo->exec("INSERT INTO members (id,email,name,rank_label,upline_id,member_type) VALUES (2,'um@x.com','Ann UM','unit_manager',1,'team')");
$pdo->exec("INSERT INTO members (id,email,name,rank_label,upline_id,member_type) VALUES (3,'ag@x.com','Bob','agent',2,'team')");
$pdo->exec("INSERT INTO members (id,email,name,member_type) VALUES (4,'adm@x.com','Staff','admin')");
$pdo->exec("INSERT INTO members (id,email,name,upline_id,is_active,member_type) VALUES (5,'old@x.com','Gone',2,0,'team')");
$pass = $fail = 0;
function t(string $n, bool $ok, string $x = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? "ok   " : "FAIL ") . $n . ($ok ? '' : " $x") . "\n"; }
function fails(callable $f): ?int { try { $f(); return null; } catch (HttpError $e) { return $e->status; } }
$boss = load_member_map($pdo)[1];
$row = fn(string $e) => $pdo->query("SELECT * FROM members WHERE email='$e'")->fetch();
$add = fn(array $in) => access_add($pdo, null, $boss, $in + ['name' => 'N', 'type' => 'team', 'upline_id' => 1]);

$add(['email' => 'a1@x.com']);
t('rank defaults to agent', $row('a1@x.com')['rank_label'] === 'agent' && $row('a1@x.com')['upline_id'] == 1);
t('no upline sent = 422, nothing saved', fails(fn() => access_add($pdo, null, $boss, ['email' => 'nu@x.com', 'name' => 'N', 'type' => 'team'])) === 422 && !$row('nu@x.com'));
t('blank upline string = 422', fails(fn() => access_add($pdo, null, $boss, ['email' => 'nu@x.com', 'name' => 'N', 'type' => 'team', 'upline_id' => ''])) === 422);
$add(['email' => 'a2@x.com', 'rank' => 'unit_manager', 'upline_id' => 2]);
t('custom rank + upline saved', $row('a2@x.com')['upline_id'] == 2 && $row('a2@x.com')['rank_label'] === 'unit_manager');
t('create_member got the same values', end($GLOBALS['created'])['rank'] === 'unit_manager' && end($GLOBALS['created'])['upline_id'] === 2);
t('upline as string "3" works', ($add(['email' => 'a3@x.com', 'upline_id' => '3']) && $row('a3@x.com')['upline_id'] == 3));
t('bad rank 422', fails(fn() => $add(['email' => 'b1@x.com', 'rank' => 'ceo'])) === 422 && !$row('b1@x.com'));
t('upline missing 422', fails(fn() => $add(['email' => 'b2@x.com', 'upline_id' => 999])) === 422 && !$row('b2@x.com'));
t('upline inactive 422', fails(fn() => $add(['email' => 'b3@x.com', 'upline_id' => 5])) === 422);
t('upline not team (admin) 422', fails(fn() => $add(['email' => 'b4@x.com', 'upline_id' => 4])) === 422);
t('nothing half-saved on bad input', !$row('b1@x.com') && !$row('b2@x.com') && !$row('b3@x.com') && !$row('b4@x.com'));
$n = count($GLOBALS['created']);
access_add($pdo, null, $boss, ['name'=>'A','email' => 'ad2@x.com', 'type' => 'admin', 'rank' => 'unit_manager', 'upline_id' => 2]);
t('admin type ignores rank/upline', $row('ad2@x.com')['upline_id'] === null && $row('ad2@x.com')['member_type'] === 'admin' && end($GLOBALS['created'])['upline_id'] === null && end($GLOBALS['created'])['rank'] === 'agent');
access_add($pdo, null, $boss, ['email' => 'int@x.com', 'name' => 'I', 'type' => 'intern', 'upline_id' => 'garbage']);
access_add($pdo, null, $boss, ['email' => 'int2@x.com', 'name' => 'I', 'type' => 'intern']);
t('intern/admin need no upline', (bool)$row('int2@x.com'));
t('intern with junk upline still fine', $row('int@x.com')['upline_id'] === null);
// bring back a removed person
$add(['email' => 'old@x.com', 'rank' => 'unit_manager', 'upline_id' => 3]);
$o = $row('old@x.com');
t('bring-back: active, new upline + rank', $o['is_active'] == 1 && $o['upline_id'] == 3 && $o['rank_label'] === 'unit_manager');
$pdo->exec("UPDATE members SET is_active=0 WHERE id=5");
t('bring-back without upline 422', fails(fn() => access_add($pdo, null, $boss, ['email' => 'old@x.com', 'name' => 'O', 'type' => 'team'])) === 422);
$add(['email' => 'old@x.com']);
t('bring-back default rank agent', $row('old@x.com')['rank_label'] === 'agent');
$pdo->exec("UPDATE members SET is_active=0 WHERE id=5; INSERT INTO members (id,email,name,upline_id,is_active) VALUES (60,'kid@x.com','Kid',5,1)");
t('bring-back under own downline 422 (cycle)', fails(fn() => $add(['email' => 'old@x.com', 'upline_id' => 60])) === 422);
t('super admin as upline allowed', ($add(['email' => 'a9@x.com', 'upline_id' => 1]) && $row('a9@x.com')['upline_id'] == 1));
t('audit has rank+upline', (bool)preg_match('/"rank":"unit_manager"/', $pdo->query("SELECT detail FROM audit_log WHERE action='access.add' ORDER BY id LIMIT 1 OFFSET 1")->fetchColumn()));
t('tools still set (basic default)', count($pdo->query("SELECT 1 FROM tool_access WHERE member_id=" . $row('a1@x.com')['id'])->fetchAll()) === count(basic_keys()));
// switching an existing person to Team member (the Tester -> Team member case)
$pdo->exec("INSERT INTO members (id,email,name,member_type,rank_label) VALUES (70,'tst@x.com','Tester T','tester','unit_manager')");
t('tester -> team without upline 422, unchanged', fails(fn() => access_update($pdo, $boss, 70, ['type' => 'team'])) === 422 && $row('tst@x.com')['member_type'] === 'tester' && $row('tst@x.com')['upline_id'] === null);
t('tester -> team bad upline 422', fails(fn() => access_update($pdo, $boss, 70, ['type' => 'team', 'upline_id' => 4])) === 422);
t('tester -> team bad rank 422', fails(fn() => access_update($pdo, $boss, 70, ['type' => 'team', 'upline_id' => 2, 'rank' => 'ceo'])) === 422);
access_update($pdo, $boss, 70, ['type' => 'team', 'upline_id' => '3', 'rank' => 'agent']);
t('tester -> team with upline + rank saved', $row('tst@x.com')['member_type'] === 'team' && $row('tst@x.com')['upline_id'] == 3 && $row('tst@x.com')['rank_label'] === 'agent');
$pdo->exec("INSERT INTO members (id,email,name,member_type,rank_label) VALUES (71,'tst2@x.com','Tester 2','intern','unit_manager')");
access_update($pdo, $boss, 71, ['type' => 'team', 'upline_id' => 2]);
t('no rank sent keeps their stored rank', $row('tst2@x.com')['rank_label'] === 'unit_manager' && $row('tst2@x.com')['upline_id'] == 2);
access_update($pdo, $boss, 71, ['name' => 'Renamed']);
t('rename of a team member needs no upline', $row('tst2@x.com')['name'] === 'Renamed' && $row('tst2@x.com')['upline_id'] == 2);
access_update($pdo, $boss, 71, ['type' => 'tester']);
t('team -> tester still clears upline', $row('tst2@x.com')['upline_id'] === null && $row('tst2@x.com')['member_type'] === 'tester');
$ov = access_overview($pdo, null, load_member_map($pdo));
$names = array_column($ov['uplines'], 'name');
t('uplines: active team + super only', in_array('Boss', $names) && in_array('Ann UM', $names) && !in_array('Staff', $names) && !in_array('Gone', $names));
t('uplines sorted by name', $names === (function ($a) { usort($a, 'strcasecmp'); return $a; })($names));
t('overview people carry rank', in_array('unit_manager', array_column($ov['people'], 'rank'), true));
t('overview keeps old keys', isset($ov['people'], $ov['catalog'], $ov['groups'], $ov['types'], $ov['basic'], $ov['cloudflare']) && $ov['ranks']['unit_manager'] === 'Unit Manager');
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
