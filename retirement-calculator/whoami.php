<?php
/* =====================================================================
   E3 Retirement Calculator: who is signed in
   Put this file in public_html/members/retirement-calculator/ next to
   index.html. It only tells the page the signed-in agent's name, so
   "Prepared by" fills itself. Nothing is stored.

   Who may call it comes from the members system (Members & Access):
   signed in, active, not paused, with the Retirement Calculator ticked
   (the super admin always can). No names or emails are listed here.
   ===================================================================== */
const RC_TOOL_KEY = 'retirement-calculator';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Type: application/json');

function rc_fail($code, $msg) {
  http_response_code($code);
  echo json_encode(array('error' => $msg));
  exit;
}

$private = __DIR__ . '/../../../private';
if (!is_file($private . '/bootstrap.php') || !is_file($private . '/lib/tools.php')) rc_fail(500, 'members_system_missing');
require_once $private . '/bootstrap.php';
require_once $private . '/lib/tools.php';

list($config, $pdo, $me) = boot_member_request();
try {
  $allowed = can_use_tool($pdo, $me, RC_TOOL_KEY);
} catch (Throwable $e) {
  error_log('retirement-calculator access check: ' . $e->getMessage());
  rc_fail(500, 'members_check_failed');
}
if (!$allowed) rc_fail(403, 'not_allowed');

$name = trim((string)(isset($me['name']) ? $me['name'] : ''));
if ($name === '') {
  $email = strtolower((string)(isset($me['email']) ? $me['email'] : ''));
  try {
    foreach (load_member_map($pdo) as $m) {
      if (strtolower((string)(isset($m['email']) ? $m['email'] : '')) === $email) { $name = trim((string)(isset($m['name']) ? $m['name'] : '')); break; }
    }
  } catch (Throwable $t) { }
}
echo json_encode(array('name' => $name));
