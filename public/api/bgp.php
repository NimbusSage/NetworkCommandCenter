<?php
/**
 * BGP Peer Collector API
 *
 * Handles AJAX requests for router management, password management,
 * and the actual peer collection via SSH to MikroTik routers.
 */

require_once __DIR__ . '/../../includes/bootstrap.php';

header('Content-Type: application/json');

// Require authentication
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_permission_api('tools.bgp');

// CSRF check for POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
}

$action = $_GET['action'] ?? '';
$write_actions = [
    'add_router', 'toggle_router', 'delete_router',
    'add_password', 'delete_password',
    'add_filter', 'delete_filter',
    'prepare_identify', 'collect_peers',
];
if (in_array($action, $write_actions, true)) {
    api_require_method('POST');
}
$db = get_db();

try {
    switch ($action) {

        // ===================== ROUTERS =====================

        case 'list_routers':
            $result = $db->query('SELECT id, name, ip_address, enabled FROM bgp_routers ORDER BY sort_order, id');
            $routers = [];
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $row['enabled'] = (bool) $row['enabled'];
                $routers[] = $row;
            }
            echo json_encode(['routers' => $routers]);
            break;

        case 'add_router':
            $input = json_decode(file_get_contents('php://input'), true);
            $name = trim($input['name'] ?? '');
            $ip = trim($input['ip_address'] ?? '');

            if (!$name || !$ip) {
                throw new InvalidArgumentException('Name and IP address are required.');
            }
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                throw new InvalidArgumentException('Invalid IP address format.');
            }

            $stmt = $db->prepare('INSERT INTO bgp_routers (name, ip_address) VALUES (:name, :ip)');
            $stmt->bindValue(':name', $name, SQLITE3_TEXT);
            $stmt->bindValue(':ip', $ip, SQLITE3_TEXT);
            $stmt->execute();

            echo json_encode(['success' => true, 'id' => $db->lastInsertRowID()]);
            break;

        case 'toggle_router':
            $input = json_decode(file_get_contents('php://input'), true);
            $id = (int) ($input['id'] ?? 0);
            $enabled = (int) ($input['enabled'] ?? 0);

            $stmt = $db->prepare('UPDATE bgp_routers SET enabled = :enabled WHERE id = :id');
            $stmt->bindValue(':enabled', $enabled, SQLITE3_INTEGER);
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();

            echo json_encode(['success' => true]);
            break;

        case 'delete_router':
            $input = json_decode(file_get_contents('php://input'), true);
            $id = (int) ($input['id'] ?? 0);

            $stmt = $db->prepare('DELETE FROM bgp_routers WHERE id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();

            echo json_encode(['success' => true]);
            break;

        // ===================== PASSWORDS =====================

        case 'list_passwords':
            $result = $db->query('SELECT id, label, ssh_user FROM ssh_passwords ORDER BY sort_order, id');
            $passwords = [];
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $passwords[] = $row;
            }
            echo json_encode(['passwords' => $passwords]);
            break;

        case 'add_password':
            $input = json_decode(file_get_contents('php://input'), true);
            $label = trim($input['label'] ?? '');
            $ssh_user = trim($input['ssh_user'] ?? 'admin');
            $password = $input['password'] ?? '';

            if ($ssh_user === '') {
                throw new InvalidArgumentException('SSH username is required.');
            }
            if ($password === null) {
                throw new InvalidArgumentException('Password field missing.');
            }

            $encrypted = encrypt_value($password);
            $stmt = $db->prepare('INSERT INTO ssh_passwords (label, ssh_user, password_encrypted) VALUES (:label, :user, :enc)');
            $stmt->bindValue(':label', $label, SQLITE3_TEXT);
            $stmt->bindValue(':user', $ssh_user, SQLITE3_TEXT);
            $stmt->bindValue(':enc', $encrypted, SQLITE3_TEXT);
            $stmt->execute();

            echo json_encode(['success' => true, 'id' => $db->lastInsertRowID()]);
            break;

        case 'delete_password':
            $input = json_decode(file_get_contents('php://input'), true);
            $id = (int) ($input['id'] ?? 0);

            $stmt = $db->prepare('DELETE FROM ssh_passwords WHERE id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();

            echo json_encode(['success' => true]);
            break;

        // ===================== PEER FILTERS =====================

        case 'list_filters':
            $result = $db->query('SELECT id, label, match_string FROM peer_filters ORDER BY sort_order, id');
            $filters = [];
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $filters[] = $row;
            }
            echo json_encode(['filters' => $filters]);
            break;

        case 'add_filter':
            $input       = json_decode(file_get_contents('php://input'), true);
            $label       = trim($input['label'] ?? '');
            $match       = trim($input['match_string'] ?? '');

            if ($label === '') throw new InvalidArgumentException('Label is required.');
            if ($match === '') throw new InvalidArgumentException('Match string is required.');

            $stmt = $db->prepare('INSERT INTO peer_filters (label, match_string) VALUES (:label, :match)');
            $stmt->bindValue(':label', $label, SQLITE3_TEXT);
            $stmt->bindValue(':match', $match, SQLITE3_TEXT);
            $stmt->execute();

            echo json_encode(['success' => true, 'id' => $db->lastInsertRowID()]);
            break;

        case 'delete_filter':
            $input = json_decode(file_get_contents('php://input'), true);
            $id    = (int) ($input['id'] ?? 0);

            $stmt = $db->prepare('DELETE FROM peer_filters WHERE id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();

            echo json_encode(['success' => true]);
            break;

        // ===================== PEER IDENTIFICATION =====================

        // Stores the IP list in the session so bgp_identify.php (SSE) can pick it up.
        // Must be called before opening the EventSource.
        case 'prepare_identify':
            $input       = json_decode(file_get_contents('php://input'), true);
            $raw         = $input['ips'] ?? [];
            $concurrency = max(1, min(50, (int) ($input['concurrency'] ?? 25)));

            $ips = array_values(array_unique(array_filter(
                array_map('trim', (array) $raw),
                fn($ip) => filter_var($ip, FILTER_VALIDATE_IP)
            )));

            if (empty($ips)) {
                throw new InvalidArgumentException('No valid IP addresses provided.');
            }

            $_SESSION['bgp_identify_ips']         = $ips;
            $_SESSION['bgp_identify_concurrency'] = $concurrency;

            echo json_encode(['success' => true, 'count' => count($ips)]);
            break;

        // ===================== PEER COLLECTION =====================

        case 'collect_peers':
            $config = get_config();
            $timeout = $config['ssh_timeout'] ?? 10;

            // Get enabled routers
            $routers = [];
            $result = $db->query('SELECT id, name, ip_address FROM bgp_routers WHERE enabled = 1 ORDER BY sort_order, id');
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $routers[] = $row;
            }

            if (empty($routers)) {
                throw new InvalidArgumentException('No enabled routers configured.');
            }

            // Get SSH credentials (user/password combos, tried in order)
            $credentials = [];
            $result = $db->query('SELECT ssh_user, password_encrypted FROM ssh_passwords ORDER BY sort_order, id');
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $credentials[] = [
                    'user' => $row['ssh_user'],
                    'pass' => decrypt_value($row['password_encrypted']),
                ];
            }

            if (empty($credentials)) {
                throw new InvalidArgumentException('No SSH credentials configured.');
            }

            // MikroTik command to get established BGP peers
            $mikrotik_cmd = ':foreach i in=[/routing bgp session find established=yes] do={:global line [/routing bgp session get $i remote.address]; :put $line}';

            $results = [];

            foreach ($routers as $router) {
                $entry = [
                    'router_id'   => $router['id'],
                    'router_name' => $router['name'],
                    'ip'          => $router['ip_address'],
                    'status'      => 'error',
                    'message'     => '',
                    'peers'       => [],
                ];

                $ssh = new \phpseclib3\Net\SSH2($router['ip_address'], 22, $timeout);

                $authenticated = false;
                foreach ($credentials as $cred) {
                    try {
                        if ($ssh->login($cred['user'], $cred['pass'])) {
                            $authenticated = true;
                            break;
                        }
                    } catch (\Exception $e) {
                        // Try next credential
                        $ssh->disconnect();
                        $ssh = new \phpseclib3\Net\SSH2($router['ip_address'], 22, $timeout);
                    }
                }

                if (!$authenticated) {
                    $entry['message'] = 'Authentication failed with all configured credentials.';
                    // Log the failure
                    $log_stmt = $db->prepare('INSERT INTO collection_log (router_id, status, message) VALUES (:rid, :status, :msg)');
                    $log_stmt->bindValue(':rid', $router['id'], SQLITE3_INTEGER);
                    $log_stmt->bindValue(':status', 'error', SQLITE3_TEXT);
                    $log_stmt->bindValue(':msg', $entry['message'], SQLITE3_TEXT);
                    $log_stmt->execute();

                    $results[] = $entry;
                    continue;
                }

                try {
                    $output = $ssh->exec($mikrotik_cmd);
                    $ssh->disconnect();

                    // Parse output: each line should be an IP (possibly with /32 or port suffix)
                    $lines = array_filter(array_map('trim', explode("\n", $output)));
                    $peers = [];
                    foreach ($lines as $line) {
                        // MikroTik may output IP as "x.x.x.x" or "x.x.x.x/32" or "x.x.x.x:port"
                        // Strip any CIDR notation, port, or trailing whitespace
                        $ip = preg_replace('/[\/:].*$/', '', trim($line));
                        if (filter_var($ip, FILTER_VALIDATE_IP)) {
                            $peers[] = $ip;
                        }
                    }

                    $entry['status'] = 'success';
                    $entry['peers'] = $peers;
                    $entry['message'] = count($peers) . ' peers found.';

                    // Log success
                    $log_stmt = $db->prepare('INSERT INTO collection_log (router_id, status, peer_count, message) VALUES (:rid, :status, :count, :msg)');
                    $log_stmt->bindValue(':rid', $router['id'], SQLITE3_INTEGER);
                    $log_stmt->bindValue(':status', 'success', SQLITE3_TEXT);
                    $log_stmt->bindValue(':count', count($peers), SQLITE3_INTEGER);
                    $log_stmt->bindValue(':msg', $entry['message'], SQLITE3_TEXT);
                    $log_stmt->execute();

                } catch (\Exception $e) {
                    api_log_exception($e, 'bgp');
                    $entry['message'] = 'Command execution failed.';
                    $log_stmt = $db->prepare('INSERT INTO collection_log (router_id, status, message) VALUES (:rid, :status, :msg)');
                    $log_stmt->bindValue(':rid', $router['id'], SQLITE3_INTEGER);
                    $log_stmt->bindValue(':status', 'error', SQLITE3_TEXT);
                    $log_stmt->bindValue(':msg', $entry['message'], SQLITE3_TEXT);
                    $log_stmt->execute();
                }

                $results[] = $entry;
            }

            echo json_encode(['success' => true, 'results' => $results]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Unknown action.']);
    }

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    api_log_exception($e, 'bgp');
    http_response_code(500);
    echo json_encode(['error' => 'Request failed.']);
}
