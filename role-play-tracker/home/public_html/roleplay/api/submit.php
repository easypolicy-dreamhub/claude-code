<?php
declare(strict_types=1);

/** POST {code, name, phone, scores, notes?, comment?, takeaway?} -> saves the outside evaluator's scores as "pending" and uses the link up. */
require_once __DIR__ . '/../../../private/bootstrap_public.php';
require_once __DIR__ . '/../../../private/lib/roleplay.php';

[$config, $pdo] = boot_public_request();

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new HttpError(405, 'Method not allowed.');
    }
    rp_rate_limit($pdo, $config, client_ip());
    $in = json_body();
    json_response(200, rp_public_submit($pdo, $config, make_mailer($config), (string)($in['code'] ?? ''), $in));
} catch (HttpError $e) {
    json_response($e->status, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('roleplay submit: ' . $e->getMessage());
    json_response(500, ['error' => 'Server error.']);
}
