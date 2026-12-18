<?php
declare(strict_types=1);
// TEST VERSION of private/bootstrap_public.php: identical body to the real one (no login), minus the Turnstile and candidate libraries.
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/http.php';

function boot_public_request(bool $allowUpload = false): array
{
    try {
        $config = load_config();
        require_same_site_write($config, $_SERVER, $allowUpload);
        return [$config, connect_db($config)];
    } catch (HttpError $e) {
        json_response($e->status, ['error' => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log('public bootstrap: ' . $e->getMessage());
        json_response(500, ['error' => 'Server error.']);
    }
}

function client_ip(): ?string
{
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? null;
    return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
}
