<?php
/**
 * MikroTik script endpoint: GET/HEAD /scripts/<name>.rsc
 *
 * Caddy rewrites /scripts/* to this file. No session, no directory listing,
 * no static file mapping. Fetches require a source IP in the allowlist, a
 * registered script that is enabled, and an exact .rsc name.
 */

define('NCC_NO_SESSION', true);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/scripts_helpers.php';

function sf_respond(int $code, string $message): void
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        echo $message . "\n";
    }
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'HEAD') {
    header('Allow: GET, HEAD');
    sf_respond(405, 'Method not allowed');
}

$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if (!preg_match('#^/scripts/([A-Za-z0-9][A-Za-z0-9_-]{0,62}\.rsc)$#', $path, $m)) {
    sf_respond(404, 'Not found');
}
$name = $m[1];
$ip = auth_client_ip();

$logStatus = function (int $status) use ($name, $ip): void {
    scripts_log_fetch($name, $ip, $status, (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
};

if ($ip === '' || !scripts_source_allowed($ip)) {
    $logStatus(403);
    sf_respond(403, 'Forbidden');
}

try {
    $db = get_db();
    $stmt = $db->prepare('SELECT enabled FROM scripts WHERE name = :n LIMIT 1');
    $stmt->bindValue(':n', $name, SQLITE3_TEXT);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
} catch (Throwable $e) {
    sf_respond(503, 'Service unavailable');
}

if (!$row || (int)$row['enabled'] !== 1) {
    $logStatus(404);
    sf_respond(404, 'Not found');
}

$content = scripts_read_current($name);
if ($content === null) {
    $logStatus(404);
    sf_respond(404, 'Not found');
}

$etag = '"' . sha1($content) . '"';
$ifNone = $_SERVER['HTTP_IF_NONE_MATCH'] ?? '';
if ($ifNone !== '' && trim($ifNone) === $etag) {
    header('ETag: ' . $etag);
    header('Cache-Control: no-cache');
    $logStatus(304);
    http_response_code(304);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
header('Content-Length: ' . strlen($content));
header('Content-Disposition: inline; filename="' . $name . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache');
header('ETag: ' . $etag);
$logStatus(200);
if ($method === 'HEAD') {
    exit;
}
echo $content;
