<?php
// php test/seed.php <db-file> : a file-based throwaway database with the test team, for the browser test
require __DIR__ . '/harness.php';
@unlink($argv[1]);
$pdo = rp_test_db('sqlite:' . $argv[1]);
rp_test_members($pdo);
$pdo->exec("INSERT INTO tool_access (member_id, tool_key) SELECT id, 'role-play-tracker' FROM members WHERE id IN (1,2,3,4,5,6)");
echo "seeded\n";
