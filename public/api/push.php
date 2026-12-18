<?php
/**
 * Command Pusher API
 *
 * Handles all AJAX actions for the Command Pusher tool:
 *   - Subnet CRUD (list/add/toggle/delete)
 *   - Credential CRUD (list/add/delete)
 *   - Profile management (list built-ins + custom, add/delete custom)
 *   - prepare_scan  — stores scan config in session for push_scan.php
 */

require_once __DIR__ . '/../../includes/bootstrap.php';

header('Content-Type: application/json');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_permission_api('tools.push');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
}

$action = $_GET['action'] ?? '';
$write_actions = [
    'add_subnet', 'toggle_subnet', 'delete_subnet',
    'add_credential', 'delete_credential',
    'add_profile', 'delete_profile',
    'prepare_scan',
];
if (in_array($action, $write_actions, true)) {
    api_require_method('POST');
}
$db     = get_db();

// ── Built-in profiles (hardcoded, never stored in DB) ─────────────────────────
function get_builtin_profiles(): array
{
    return [
        [
            'id'          => 'mikrotik',
            'label'       => 'MikroTik RouterOS',
            'device_type' => 'mikrotik',
            'builtin'     => true,
            'commands'    => [
                ['key' => 'identity',    'command' => '/system identity print',    'label' => 'Identity',    'parser' => 'mikrotik_identity'],
                ['key' => 'resource',    'command' => '/system resource print',    'label' => 'Resources',   'parser' => 'mikrotik_resource'],
                ['key' => 'routerboard', 'command' => '/system routerboard print', 'label' => 'RouterBoard', 'parser' => 'mikrotik_routerboard'],
                ['key' => 'ip_addrs',   'command' => '/ip address print',         'label' => 'IP Addresses','parser' => 'raw'],
            ],
        ],
        [
            'id'          => 'linux',
            'label'       => 'Generic Linux / Unix',
            'device_type' => 'linux',
            'builtin'     => true,
            'commands'    => [
                ['key' => 'hostname',   'command' => 'hostname',                                              'label' => 'Hostname',   'parser' => 'hostname'],
                ['key' => 'os_info',    'command' => 'uname -a',                                              'label' => 'OS Info',    'parser' => 'uname'],
                ['key' => 'uptime',     'command' => 'uptime',                                                'label' => 'Uptime',     'parser' => 'raw'],
                ['key' => 'interfaces', 'command' => 'ip addr 2>/dev/null || ifconfig 2>/dev/null',           'label' => 'Interfaces', 'parser' => 'raw'],
            ],
        ],
    ];
}

try {
    switch ($action) {

        // ── SUBNETS ──────────────────────────────────────────────────────────

        case 'list_subnets':
            $res     = $db->query('SELECT id, label, cidr, enabled FROM push_subnets ORDER BY sort_order, id');
            $subnets = [];
            while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
                $row['enabled'] = (bool) $row['enabled'];
                $subnets[]      = $row;
            }
            echo json_encode(['subnets' => $subnets]);
            break;

        case 'add_subnet':
            $input = json_decode(file_get_contents('php://input'), true);
            $cidr  = trim($input['cidr']  ?? '');
            $label = trim($input['label'] ?? '');

            if ($cidr === '') throw new InvalidArgumentException('CIDR is required.');

            // Validate
            if (strpos($cidr, '/') !== false) {
                [$ip_part, $prefix] = explode('/', $cidr, 2);
                if (!filter_var($ip_part, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    throw new InvalidArgumentException('Invalid IPv4 address in CIDR.');
                }
                $prefix = (int) $prefix;
                if ($prefix < 0 || $prefix > 32) throw new InvalidArgumentException('Prefix must be 0–32.');
            } else {
                if (!filter_var($cidr, FILTER_VALIDATE_IP)) throw new InvalidArgumentException('Invalid IP address.');
            }

            if ($label === '') $label = $cidr;

            $stmt = $db->prepare('INSERT INTO push_subnets (label, cidr) VALUES (:label, :cidr)');
            $stmt->bindValue(':label', $label, SQLITE3_TEXT);
            $stmt->bindValue(':cidr',  $cidr,  SQLITE3_TEXT);
            $stmt->execute();

            echo json_encode(['success' => true, 'id' => $db->lastInsertRowID(), 'label' => $label, 'cidr' => $cidr]);
            break;

        case 'toggle_subnet':
            $input   = json_decode(file_get_contents('php://input'), true);
            $id      = (int) ($input['id']      ?? 0);
            $enabled = (int) ($input['enabled'] ?? 0);

            $stmt = $db->prepare('UPDATE push_subnets SET enabled = :e WHERE id = :id');
            $stmt->bindValue(':e',  $enabled, SQLITE3_INTEGER);
            $stmt->bindValue(':id', $id,      SQLITE3_INTEGER);
            $stmt->execute();

            echo json_encode(['success' => true]);
            break;

        case 'delete_subnet':
            $input = json_decode(file_get_contents('php://input'), true);
            $id    = (int) ($input['id'] ?? 0);

            $stmt = $db->prepare('DELETE FROM push_subnets WHERE id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();

            echo json_encode(['success' => true]);
            break;

        // ── CREDENTIALS ──────────────────────────────────────────────────────

        case 'list_credentials':
            $res   = $db->query('SELECT id, label, username, ssh_port FROM push_credentials ORDER BY sort_order, id');
            $creds = [];
            while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
                $creds[] = $row;
            }
            echo json_encode(['credentials' => $creds]);
            break;

        case 'add_credential':
            $input    = json_decode(file_get_contents('php://input'), true);
            $label    = trim($input['label']    ?? '');
            $username = trim($input['username'] ?? 'admin');
            $password = $input['password']      ?? '';
            $ssh_port = (int) ($input['ssh_port'] ?? 22);

            if ($username === '')                    throw new InvalidArgumentException('Username is required.');
            if ($password === null)                  throw new InvalidArgumentException('Password field missing.');
            if ($ssh_port < 1 || $ssh_port > 65535) throw new InvalidArgumentException('Invalid SSH port (1–65535).');
            if ($label === '') $label = "{$username}@{$ssh_port}";

            $encrypted = encrypt_value($password);

            $stmt = $db->prepare(
                'INSERT INTO push_credentials (label, username, password_encrypted, ssh_port)
                 VALUES (:label, :user, :enc, :port)'
            );
            $stmt->bindValue(':label', $label,     SQLITE3_TEXT);
            $stmt->bindValue(':user',  $username,  SQLITE3_TEXT);
            $stmt->bindValue(':enc',   $encrypted, SQLITE3_TEXT);
            $stmt->bindValue(':port',  $ssh_port,  SQLITE3_INTEGER);
            $stmt->execute();

            echo json_encode(['success' => true, 'id' => $db->lastInsertRowID(), 'label' => $label, 'username' => $username, 'ssh_port' => $ssh_port]);
            break;

        case 'delete_credential':
            $input = json_decode(file_get_contents('php://input'), true);
            $id    = (int) ($input['id'] ?? 0);

            $stmt = $db->prepare('DELETE FROM push_credentials WHERE id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();

            echo json_encode(['success' => true]);
            break;

        // ── PROFILES ─────────────────────────────────────────────────────────

        case 'list_profiles':
            $profiles = get_builtin_profiles();

            $res = $db->query('SELECT id, label, device_type, commands_json FROM push_profiles ORDER BY id');
            while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
                $row['commands'] = json_decode($row['commands_json'], true) ?? [];
                $row['builtin']  = false;
                unset($row['commands_json']);
                $profiles[] = $row;
            }

            echo json_encode(['profiles' => $profiles]);
            break;

        case 'add_profile':
            $input    = json_decode(file_get_contents('php://input'), true);
            $label    = trim($input['label']    ?? '');
            $commands = $input['commands']      ?? [];

            if ($label === '') throw new InvalidArgumentException('Profile name is required.');
            if (!is_array($commands) || empty($commands)) throw new InvalidArgumentException('At least one command is required.');

            // Normalize commands
            foreach ($commands as $i => &$cmd) {
                if (empty($cmd['command'])) throw new InvalidArgumentException("Command #" . ($i + 1) . " has no command string.");
                if (empty($cmd['key']))     $cmd['key']    = 'cmd_' . ($i + 1);
                if (empty($cmd['label']))   $cmd['label']  = 'Command ' . ($i + 1);
                if (empty($cmd['parser']))  $cmd['parser'] = 'raw';
            }
            unset($cmd);

            $stmt = $db->prepare(
                'INSERT INTO push_profiles (label, device_type, commands_json)
                 VALUES (:label, :type, :cmds)'
            );
            $stmt->bindValue(':label', $label,                SQLITE3_TEXT);
            $stmt->bindValue(':type',  'custom',              SQLITE3_TEXT);
            $stmt->bindValue(':cmds',  json_encode($commands), SQLITE3_TEXT);
            $stmt->execute();

            $new_id = $db->lastInsertRowID();
            echo json_encode(['success' => true, 'id' => $new_id, 'label' => $label, 'commands' => $commands, 'builtin' => false]);
            break;

        case 'delete_profile':
            $input = json_decode(file_get_contents('php://input'), true);
            $id    = (int) ($input['id'] ?? 0);

            $stmt = $db->prepare('DELETE FROM push_profiles WHERE id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();

            echo json_encode(['success' => true]);
            break;

        // ── PREPARE SCAN ─────────────────────────────────────────────────────

        case 'prepare_scan':
            $input          = json_decode(file_get_contents('php://input'), true);
            $cidrs          = $input['cidrs']          ?? [];
            $credential_ids = $input['credential_ids'] ?? [];
            $commands       = $input['commands']       ?? [];
            $options        = $input['options']        ?? [];
            $concurrency    = max(1, min(200, (int) ($input['concurrency'] ?? 25)));

            if (empty($cidrs)) throw new InvalidArgumentException('At least one subnet/CIDR is required.');

            // Validate and normalise CIDRs
            $valid_cidrs = [];
            $ip_count    = 0;
            foreach ((array) $cidrs as $cidr) {
                $cidr = trim($cidr);
                if ($cidr === '') continue;

                if (strpos($cidr, '/') !== false) {
                    [$ip_part, $prefix] = explode('/', $cidr, 2);
                    if (!filter_var($ip_part, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) continue;
                    $prefix = (int) $prefix;
                    if ($prefix < 0 || $prefix > 32) continue;
                    $valid_cidrs[] = $cidr;
                    $ip_count     += 1 << (32 - $prefix);
                } else {
                    if (!filter_var($cidr, FILTER_VALIDATE_IP)) continue;
                    $valid_cidrs[] = $cidr;
                    $ip_count++;
                }
            }

            if (empty($valid_cidrs)) throw new InvalidArgumentException('No valid CIDRs in the request.');

            $_SESSION['push_scan_config'] = [
                'cidrs'          => $valid_cidrs,
                'credential_ids' => array_map('intval', $credential_ids),
                'commands'       => $commands,
                'options'        => $options,
                'concurrency'    => $concurrency,
            ];

            echo json_encode(['success' => true, 'ip_count' => $ip_count, 'cidrs' => $valid_cidrs]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Unknown action.']);
    }

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    api_log_exception($e, 'push');
    http_response_code(500);
    echo json_encode(['error' => 'Request failed.']);
}
