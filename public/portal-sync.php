<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');

require_once __DIR__ . '/../app/core.php';
require_once __DIR__ . '/../app/auth.php';

// Server-to-server endpoint. No browser session or form credentials.
ini_set('display_errors', '0');
umask(0077);
header('Cache-Control: no-store');
header('Content-Length: 0');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
if (!secureRequest() || !is_file(DB_FILE) || !isset($_SERVER['HTTP_X_PORTAL_NOTIFY'])) {
    http_response_code(403);
    exit;
}
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    http_response_code(415);
    exit;
}
try {
    $db = dbOpen();
    $body = file_get_contents('php://input', false, null, 0, 16385);
    $fresh = receivePortalNotice($db, $_SERVER['HTTP_X_PORTAL_NOTIFY'], $body);
} catch (DomainException) {
    http_response_code(403);
    exit;
} catch (Throwable) {
    http_response_code(503);
    exit;
}
http_response_code(202);
// Free the sending portal worker before making an accounts request back to it.
if ($fresh && function_exists('fastcgi_finish_request') && fastcgi_finish_request()) {
    try {
        $config = setting($db, 'portal');
        if (!empty($config['enabled']) && !empty(setting($db, 'portal_notice')['pending'])) {
            pullPortalAccounts($db, $config, portalClient($config));
        }
    } catch (Throwable) {
        // The notice remains pending for the next authenticated visit.
    }
}
