<?php
declare(strict_types=1);
// TEST VERSION of private/bootstrap.php: same shape and same checks, but "who is logged in" comes from a test header
// instead of the Cloudflare token (that part cannot be run here).
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/http.php';

function boot_member_request(bool $allowUpload = false): array
{
    try {
        $config = load_config();
        require_same_site_write($config, $_SERVER, $allowUpload);
        $pdo = connect_db($config);
        $st = $pdo->prepare('SELECT * FROM members WHERE email = ?');
        $st->execute([strtolower((string)($_SERVER['HTTP_X_TEST_MEMBER'] ?? ''))]);
        $m = $st->fetch(PDO::FETCH_ASSOC);
        if (!$m) {
            throw new HttpError(403, 'Your email is not registered as a member. Please contact your admin.');
        }
        if (!(int)$m['is_active']) {
            throw new HttpError(403, 'Your membership is inactive. Please contact your admin.');
        }
        if ((int)($m['is_suspended'] ?? 0) && !(int)$m['is_admin']) {
            throw new HttpError(403, 'Your access is paused. Please contact your admin.');
        }
        $m['id'] = (int)$m['id'];
        $m['upline_id'] = $m['upline_id'] === null ? null : (int)$m['upline_id'];
        $m['is_admin'] = (int)$m['is_admin'];
        $m['is_active'] = (int)$m['is_active'];
        return [$config, $pdo, $m];
    } catch (HttpError $e) {
        json_response($e->status, ['error' => $e->getMessage()]);
    } catch (Throwable $e) {
        json_response(500, ['error' => 'Server error.']);
    }
}
