<?php
/**
 * Integrations -> n8n API.
 *
 * Lets an admin / role with settings.manage read n8n server status, set the
 * n8n server SMTP settings (password reset, invites, failure alerts), change
 * a small allowlist of safe n8n runtime settings, clear SMTP and send a test
 * email. All writes go through the root helper /usr/local/bin/ncc-n8n-config.
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/n8n_catalog.php';
require_once __DIR__ . '/../../includes/n8n_helpers.php';

set_time_limit(90);
header('Content-Type: application/json');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
require_permission_api('settings.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
}

$action = $_GET['action'] ?? '';
$write_actions = ['save_settings', 'save_smtp', 'clear_smtp', 'test_email'];
if (in_array($action, $write_actions, true)) {
    api_require_method('POST');
}
$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) {
    $body = [];
}

try {
    switch ($action) {
        case 'status': {
            $res = n8n_helper_call(['action' => 'status']);
            echo json_encode($res);
            break;
        }

        case 'save_settings': {
            $raw_settings = is_array($body['settings'] ?? null) ? $body['settings'] : [];
            $settings = n8n_validate_settings($raw_settings, 'safe');
            if (!$settings) {
                throw new InvalidArgumentException('No settings were provided.');
            }
            $res = n8n_helper_call(['action' => 'apply', 'settings' => $settings]);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not save n8n settings.']);
                break;
            }
            ncc_audit('integrations.n8n_settings_updated', 'n8n', ['keys' => array_keys($settings)]);
            echo json_encode($res);
            break;
        }

        case 'save_smtp': {
            $smtp = n8n_parse_smtp_input(is_array($body['smtp'] ?? null) ? $body['smtp'] : []);
            $res = n8n_helper_call(['action' => 'apply', 'smtp' => $smtp]);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not save n8n SMTP settings.']);
                break;
            }
            ncc_audit('integrations.n8n_smtp_updated', 'n8n', [
                'host' => $smtp['host'],
                'port' => $smtp['port'],
                'encryption' => $smtp['encryption'],
                'username' => $smtp['username'],
                'from_email' => $smtp['from_email'],
                'password_changed' => $smtp['password'] !== '',
            ]);
            echo json_encode($res);
            break;
        }

        case 'clear_smtp': {
            $res = n8n_helper_call(['action' => 'apply', 'clear_smtp' => true]);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not clear n8n SMTP settings.']);
                break;
            }
            ncc_audit('integrations.n8n_smtp_cleared', 'n8n');
            echo json_encode($res);
            break;
        }

        case 'test_email': {
            $to = strtolower(trim((string)($body['to'] ?? '')));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Enter a valid recipient email for the test.');
            }
            $res = n8n_helper_call(['action' => 'test_email', 'to' => $to]);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'SMTP test failed.']);
                break;
            }
            ncc_audit('integrations.n8n_smtp_test', 'n8n', ['to' => $to]);
            echo json_encode($res);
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
    api_log_exception($e, 'n8n');
    http_response_code(500);
    echo json_encode(['error' => 'Request failed.']);
}
