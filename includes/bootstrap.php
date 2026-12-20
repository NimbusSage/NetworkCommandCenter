<?php
/**
 * Application bootstrap - included by every page
 */

// Load Composer autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Load config
function get_config(): array {
    static $config = null;
    if ($config === null) {
        $config_path = __DIR__ . '/../config/app.php';
        if (!file_exists($config_path)) {
            die('Configuration file not found. Run install.sh or copy config/app.example.php to config/app.php');
        }
        $config = require $config_path;
    }
    return $config;
}

// Load helpers
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ncc_logger.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/settings.php';

$config = get_config();

// Public machine endpoints (MikroTik script fetch) opt out of sessions and
// browser security headers with define('NCC_NO_SESSION', true) before include.
if (!defined('NCC_NO_SESSION')) {
// Security headers for every app response (CLI has no headers).
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header("Content-Security-Policy: frame-ancestors 'self'; object-src 'none'; base-uri 'self'; form-action 'self'");
}

// Hardened session: strict mode rejects unknown session IDs, cookies are
// HttpOnly + SameSite=Strict + Secure on HTTPS.
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.gc_maxlifetime', (string)(int)$config['session_lifetime']);
$secure_cookie = auth_is_https();
if ($secure_cookie) {
    ini_set('session.cookie_secure', '1');
}
session_set_cookie_params([
    'lifetime' => (int)$config['session_lifetime'],
    'path'     => '/',
    'httponly' => true,
    'secure'   => $secure_cookie,
    'samesite' => 'Strict',
]);
session_start();
}

// Log memory exhaustion errors — these escape all try/catch blocks and produce
// blank 500 responses. A shutdown handler can detect them via error_get_last().
register_shutdown_function(function (): void {
    $err = error_get_last();
    if ($err && ($err['type'] & (E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR))
             && stripos($err['message'], 'memory') !== false) {
        ncc_log('ERROR', 'system',
            'PHP memory exhausted — server may need more RAM. ' . $err['message'],
            ['file' => $err['file'], 'line' => $err['line']]
        );
    }
});
