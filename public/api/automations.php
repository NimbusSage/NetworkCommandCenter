<?php
/**
 * Automations (n8n) settings and health API.
 *
 * GET  action=get_settings     — private editor URL, embed setting, local health
 * POST action=save_settings    — update private editor URL and embed setting
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_auth();
require_permission_api('automations.view');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
}

/** Best-effort health check against the local n8n service only. */
function automation_health(): array
{
    $internal = (string)(get_config()['n8n_internal_url'] ?? 'http://127.0.0.1:5678');
    $parts = parse_url($internal);
    $host = $parts['host'] ?? '';
    $scheme = $parts['scheme'] ?? 'http';
    // Restrict health checks to loopback so this cannot be used for SSRF.
    if (!in_array($scheme, ['http', 'https'], true) || !in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
        return ['reachable' => false, 'detail' => 'internal URL must be loopback'];
    }
    $url = rtrim($internal, '/') . '/healthz';
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 2, 'ignore_errors' => true]]);
    $body = @file_get_contents($url, false, $ctx);
    $status = isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m) ? (int)$m[1] : 0;
    $ok = $status >= 200 && $status < 300;
    return ['reachable' => $ok, 'status' => $status, 'detail' => $ok ? 'ok' : 'no response'];
}

$action = $_GET['action'] ?? '';
if ($action === 'save_settings') {
    api_require_method('POST');
}

try {
    switch ($action) {
        case 'get_settings': {
            echo json_encode([
                'ok' => true,
                'embed_url' => rtrim((string)setting_get('automations_embed_url', ''), '/'),
                'embed' => setting_get('automations_embed', '1') === '1',
                'health' => automation_health(),
                'can_manage' => user_can('automations.manage'),
            ]);
            break;
        }

        case 'save_settings': {
            require_permission_api('automations.manage');
            $body = json_decode(file_get_contents('php://input'), true) ?? [];
            $url = trim((string)($body['embed_url'] ?? ''));
            $embed = !empty($body['embed']) ? '1' : '0';
            if ($url !== '') {
                $parts = parse_url($url);
                if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
                    throw new InvalidArgumentException('Enter a full URL, for example https://ncc.example.com:9443');
                }
                if ($parts['scheme'] !== 'https' && !in_array($parts['host'], ['localhost', '127.0.0.1'], true)) {
                    throw new InvalidArgumentException('Use https:// for the n8n editor URL.');
                }
                if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
                    throw new InvalidArgumentException('The n8n editor URL must not contain a query, fragment or login details.');
                }
                $url = rtrim($url, '/');
            }
            setting_set('automations_embed_url', $url);
            setting_set('automations_embed', $embed);
            ncc_audit('automations.settings_updated', 'n8n', ['embed_url' => $url, 'embed' => $embed === '1']);
            echo json_encode(['ok' => true, 'embed_url' => $url, 'embed' => $embed === '1']);
            break;
        }

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Unknown action.']);
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    api_log_exception($e, 'automations');
    http_response_code(500);
    echo json_encode(['error' => 'Request failed.']);
}
