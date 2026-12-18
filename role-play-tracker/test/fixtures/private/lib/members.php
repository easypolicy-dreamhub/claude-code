<?php
declare(strict_types=1);
// TEST STUB: the real members.php is on the server. Only audit() is needed here, copied from the real file.
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/tree.php';

function audit(PDO $pdo, ?int $actorId, string $action, ?int $subjectId, array $detail = []): void
{
    $pdo->prepare('INSERT INTO audit_log (actor_id, action, subject_id, detail) VALUES (?,?,?,?)')
        ->execute([$actorId, $action, $subjectId, json_encode($detail, JSON_UNESCAPED_UNICODE)]);
}
