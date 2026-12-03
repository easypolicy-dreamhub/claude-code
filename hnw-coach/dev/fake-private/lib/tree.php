<?php
declare(strict_types=1);

/**
 * Upline-tree visibility. Rank labels play no part: a member sees their own data
 * and the data of everyone below them in the upline chain, nothing else.
 *
 * All functions take the full member list as [id => row] (a few hundred rows at most),
 * so they behave the same on every MySQL/MariaDB version.
 */

/** @return array<int, array> id => row (rows include inactive members) */
function load_member_map(PDO $pdo): array
{
    $map = [];
    foreach ($pdo->query('SELECT * FROM members') as $row) {
        $row['id'] = (int)$row['id'];
        $row['upline_id'] = $row['upline_id'] === null ? null : (int)$row['upline_id'];
        $row['is_admin'] = (int)$row['is_admin'];
        $row['is_active'] = (int)$row['is_active'];
        $row['is_team_admin'] = (int)($row['is_team_admin'] ?? 0);   // column added by schema_phase3b.sql
        $map[$row['id']] = $row;
    }
    return $map;
}

/** Everyone below $id at any depth, excluding $id. @return int[] */
function downline_ids(array $map, int $id): array
{
    $children = [];
    foreach ($map as $m) {
        if ($m['upline_id'] !== null) {
            $children[$m['upline_id']][] = $m['id'];
        }
    }
    $out = [];
    $seen = [$id => true];
    $queue = [$id];
    while ($queue) {
        $cur = array_shift($queue);
        foreach ($children[$cur] ?? [] as $kid) {
            if (!isset($seen[$kid])) {   // guard: a corrupted loop can never hang a request
                $seen[$kid] = true;
                $out[] = $kid;
                $queue[] = $kid;
            }
        }
    }
    return $out;
}

/** Member ids whose candidates/activity $viewerId may see: self + whole downline. @return int[] */
function visible_member_ids(array $map, int $viewerId): array
{
    if (!isset($map[$viewerId])) {
        return [];
    }
    return array_merge([$viewerId], downline_ids($map, $viewerId));
}
