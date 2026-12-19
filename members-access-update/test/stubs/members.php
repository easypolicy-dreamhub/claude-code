<?php
// TEST STUB of the server's members.php (rank list, audit, create_member). Records create_member calls.
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/tree.php';
const RANKS = ['agent', 'unit_manager', 'group_manager'];
function audit(PDO $pdo, ?int $a, string $act, ?int $s, array $d = []): void
{ $pdo->prepare('INSERT INTO audit_log (actor_id, action, subject_id, detail) VALUES (?,?,?,?)')->execute([$a, $act, $s, json_encode($d)]); }
function create_member(PDO $pdo, int $actor, array $f): array
{
    $GLOBALS['created'][] = $f;
    $pdo->prepare('INSERT INTO members (email,name,rank_label,upline_id,is_admin,is_active,member_type) VALUES (?,?,?,?,0,1,\'team\')')
        ->execute([$f['email'], $f['name'], $f['rank'], $f['upline_id']]);
    return ['id' => (int)$pdo->lastInsertId()];
}
