<?php
/**
 * Oxidized Configs API
 *
 * Server-side proxy to one or more Oxidized web servers:
 *   - Server CRUD     (settings.manage)  list / add / update / delete / test
 *   - Node browsing   (tools.oxidized)   nodes / node / config / diff
 *
 * Oxidized credentials (optional Basic auth) stay on the server and are stored
 * encrypted. Browser clients only talk to this endpoint.
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/oxidized_helpers.php';

// First version-history queries on large Oxidized groups can be slow.
set_time_limit(0);

header('Content-Type: application/json');
if (extension_loaded('zlib')) {
    ob_start('ob_gzhandler');
}

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
}

$action = (string)($_GET['action'] ?? '');
$config_actions = ['add_server', 'update_server', 'delete_server', 'test_server'];
$post_only      = array_merge($config_actions, []);

if (in_array($action, $post_only, true)) {
    api_require_method('POST');
}
if (in_array($action, $config_actions, true)) {
    require_permission_api('settings.manage');
} elseif ($action === 'list_servers') {
    if (!user_can('tools.oxidized') && !user_can('settings.manage')) {
        require_permission_api('tools.oxidized');
    }
} else {
    require_permission_api('tools.oxidized');
}

function oxidized_input(): array
{
    static $data = null;
    if ($data === null) {
        $decoded = json_decode((string)file_get_contents('php://input'), true);
        $data = is_array($decoded) ? $decoded : [];
    }
    return $data;
}

function oxidized_str(array $data, string $key, string $default = ''): string
{
    $v = $data[$key] ?? $default;
    return is_scalar($v) ? trim((string)$v) : $default;
}

function oxidized_bool(array $data, string $key, bool $default = false): bool
{
    if (!array_key_exists($key, $data)) {
        return $default;
    }
    return filter_var($data[$key], FILTER_VALIDATE_BOOLEAN);
}

function oxidized_query_str(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_scalar($v) ? trim((string)$v) : '';
}

function oxidized_query_int(string $key, int $default = 0): int
{
    $v = $_GET[$key] ?? '';
    if (is_scalar($v) && ctype_digit((string)$v)) {
        return (int)$v;
    }
    return $default;
}

try {
    $db = get_db();

    switch ($action) {

        // ── SERVER CRUD (settings.manage) ────────────────────────────────────

        case 'list_servers': {
            $res = $db->query('SELECT * FROM oxidized_servers ORDER BY sort_order, id');
            $servers = [];
            while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
                $servers[] = oxidized_public_server($row);
            }
            echo json_encode(['ok' => true, 'servers' => $servers]);
            break;
        }

        case 'add_server': {
            $in = oxidized_input();
            $label  = oxidized_str($in, 'label');
            $url    = oxidized_str($in, 'base_url');
            $verify = oxidized_bool($in, 'verify_ssl', true);
            $enabled = oxidized_bool($in, 'enabled', true);
            $user   = oxidized_validate_auth_username(oxidized_str($in, 'auth_username'));
            $pass   = oxidized_str($in, 'auth_password');

            if ($label === '') {
                throw new InvalidArgumentException('Label is required.');
            }
            if (mb_strlen($label) > 100) {
                throw new InvalidArgumentException('Label is too long (maximum 100 characters).');
            }
            if ($url === '') {
                throw new InvalidArgumentException('Server URL is required.');
            }
            if (strlen($pass) > 512) {
                throw new InvalidArgumentException('Password is too long.');
            }
            $baseUrl = oxidized_validate_base_url($url);
            $enc = $pass !== '' ? encrypt_value($pass) : '';

            $stmt = $db->prepare(
                'INSERT INTO oxidized_servers (label, base_url, verify_ssl, auth_username, auth_password_encrypted, enabled)
                 VALUES (:label, :url, :ssl, :user, :pass, :enabled)'
            );
            $stmt->bindValue(':label', $label, SQLITE3_TEXT);
            $stmt->bindValue(':url', $baseUrl, SQLITE3_TEXT);
            $stmt->bindValue(':ssl', (int)$verify, SQLITE3_INTEGER);
            $stmt->bindValue(':user', $user, SQLITE3_TEXT);
            $stmt->bindValue(':pass', $enc, SQLITE3_TEXT);
            $stmt->bindValue(':enabled', (int)$enabled, SQLITE3_INTEGER);
            $stmt->execute();
            $id = (int)$db->lastInsertRowID();

            ncc_audit('oxidized.server_added', 'oxidized', ['id' => $id, 'label' => $label]);
            echo json_encode(['ok' => true, 'id' => $id]);
            break;
        }

        case 'update_server': {
            $in = oxidized_input();
            $id = (int)($in['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Invalid server ID.');
            }
            $existing = oxidized_server_row($db, $id);

            $label   = oxidized_str($in, 'label');
            $url     = oxidized_str($in, 'base_url');
            $verify  = oxidized_bool($in, 'verify_ssl', (bool)$existing['verify_ssl']);
            $enabled = oxidized_bool($in, 'enabled', (bool)$existing['enabled']);
            $user    = oxidized_validate_auth_username(oxidized_str($in, 'auth_username'));
            $pass    = oxidized_str($in, 'auth_password');

            if ($label === '') {
                throw new InvalidArgumentException('Label is required.');
            }
            if (mb_strlen($label) > 100) {
                throw new InvalidArgumentException('Label is too long (maximum 100 characters).');
            }
            if ($url === '') {
                throw new InvalidArgumentException('Server URL is required.');
            }
            $baseUrl = oxidized_validate_base_url($url);

            $passCol = '';
            $enc = null;
            if ($pass === '-') {
                $passCol = ', auth_password_encrypted = :pass';
                $enc = '';
            } elseif ($pass !== '') {
                if (strlen($pass) > 512) {
                    throw new InvalidArgumentException('Password is too long.');
                }
                $passCol = ', auth_password_encrypted = :pass';
                $enc = encrypt_value($pass);
            }

            $stmt = $db->prepare(
                "UPDATE oxidized_servers
                 SET label = :label, base_url = :url, verify_ssl = :ssl,
                     auth_username = :user, enabled = :enabled $passCol
                 WHERE id = :id"
            );
            $stmt->bindValue(':label', $label, SQLITE3_TEXT);
            $stmt->bindValue(':url', $baseUrl, SQLITE3_TEXT);
            $stmt->bindValue(':ssl', (int)$verify, SQLITE3_INTEGER);
            $stmt->bindValue(':user', $user, SQLITE3_TEXT);
            $stmt->bindValue(':enabled', (int)$enabled, SQLITE3_INTEGER);
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            if ($enc !== null) {
                $stmt->bindValue(':pass', $enc, SQLITE3_TEXT);
            }
            $stmt->execute();
            oxidized_cache_clear_server($id);

            ncc_audit('oxidized.server_updated', 'oxidized', ['id' => $id, 'label' => $label]);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'delete_server': {
            $in = oxidized_input();
            $id = (int)($in['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Invalid server ID.');
            }
            $existing = oxidized_server_row($db, $id);
            $stmt = $db->prepare('DELETE FROM oxidized_servers WHERE id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();
            oxidized_cache_clear_server($id);

            ncc_audit('oxidized.server_deleted', 'oxidized', ['id' => $id, 'label' => (string)$existing['label']]);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'test_server': {
            $in = oxidized_input();
            $id = (int)($in['id'] ?? 0);
            $row = [
                'id' => 0,
                'base_url' => '',
                'verify_ssl' => true,
                'auth_username' => '',
                'auth_password_encrypted' => '',
            ];
            if ($id > 0) {
                $row = oxidized_server_row($db, $id);
            }
            // The form may send unsaved edits; merge them over the saved row.
            if (array_key_exists('base_url', $in)) {
                $row['base_url'] = oxidized_str($in, 'base_url');
            }
            if (array_key_exists('verify_ssl', $in)) {
                $row['verify_ssl'] = oxidized_bool($in, 'verify_ssl', true);
            }
            if (array_key_exists('auth_username', $in)) {
                $row['auth_username'] = oxidized_validate_auth_username(oxidized_str($in, 'auth_username'));
            }
            $pass = oxidized_str($in, 'auth_password');
            if ($pass === '-') {
                $row['auth_password_encrypted'] = '';
                $row['auth_username'] = '';
            } elseif ($pass !== '') {
                if (strlen($pass) > 512) {
                    throw new InvalidArgumentException('Password is too long.');
                }
                $row['auth_password_encrypted'] = encrypt_value($pass);
            }
            $row['base_url'] = oxidized_validate_base_url((string)$row['base_url']);

            $probe = oxidized_probe($row);
            if (!$probe['ok']) {
                throw new OxidizedApiException($probe['message']);
            }
            echo json_encode(['ok' => true, 'message' => $probe['message']]);
            break;
        }

        // ── BROWSE (tools.oxidized) ──────────────────────────────────────────

        case 'nodes': {
            $serverId = oxidized_query_int('server_id');
            if ($serverId <= 0) {
                throw new InvalidArgumentException('server_id is required.');
            }
            $server = oxidized_server_row($db, $serverId, true);
            $refresh = oxidized_query_str('refresh') === '1';
            $ttl = (int)(get_config()['oxidized_cache_nodes_ttl'] ?? 300);

            $nodes = null;
            $cachedAt = 0;
            $cached = false;
            if (!$refresh) {
                $entry = oxidized_cache_get($serverId, 'nodes', $ttl);
                if ($entry !== null && is_array($entry['payload'])) {
                    $nodes = $entry['payload'];
                    $cachedAt = $entry['cached_at'];
                    $cached = true;
                }
            }
            if ($nodes === null) {
                $nodes = oxidized_list_nodes($server);
                $cachedAt = oxidized_cache_set($serverId, 'nodes', $nodes);
            }

            $counts = ['total' => count($nodes), 'success' => 0, 'never' => 0, 'failed' => 0];
            foreach ($nodes as $n) {
                $st = (string)($n['status'] ?? '');
                if ($st === 'success') {
                    $counts['success']++;
                } elseif ($st === 'never') {
                    $counts['never']++;
                } else {
                    $counts['failed']++;
                }
            }

            echo json_encode([
                'ok' => true,
                'server_id' => $serverId,
                'nodes' => $nodes,
                'cached' => $cached,
                'cached_at' => $cachedAt,
                'counts' => $counts,
            ]);
            break;
        }

        case 'node': {
            $serverId = oxidized_query_int('server_id');
            $fullName = oxidized_query_str('full_name');
            if ($serverId <= 0) {
                throw new InvalidArgumentException('server_id is required.');
            }
            $server = oxidized_server_row($db, $serverId, true);
            $id = oxidized_node_identity($fullName);
            $full = $id['group'] === '' ? $id['node'] : $id['group'] . '/' . $id['node'];

            // Metadata from the cached node list, if present.
            $meta = null;
            $entry = oxidized_cache_get($serverId, 'nodes', 86400);
            if ($entry !== null && is_array($entry['payload'])) {
                foreach ($entry['payload'] as $n) {
                    if (is_array($n) && (string)($n['full_name'] ?? '') === $full) {
                        $meta = $n;
                        break;
                    }
                }
            }

            $versions = oxidized_versions($server, $full, 45);
            $truncated = false;
            if (count($versions) > 500) {
                $versions = array_slice($versions, 0, 500);
                $truncated = true;
            }
            echo json_encode([
                'ok' => true,
                'full_name' => $full,
                'meta' => $meta,
                'versions' => $versions,
                'truncated' => $truncated,
            ]);
            break;
        }

        case 'config': {
            $serverId = oxidized_query_int('server_id');
            $fullName = oxidized_query_str('full_name');
            $oid = oxidized_query_str('oid');
            if ($serverId <= 0) {
                throw new InvalidArgumentException('server_id is required.');
            }
            $server = oxidized_server_row($db, $serverId, true);
            $id = oxidized_node_identity($fullName);
            $full = $id['group'] === '' ? $id['node'] : $id['group'] . '/' . $id['node'];

            if ($oid !== '') {
                if (!preg_match('/^[0-9a-f]{7,64}$/i', $oid)) {
                    throw new InvalidArgumentException('Invalid version ID.');
                }
                $epoch = oxidized_query_int('epoch');
                $num = oxidized_query_int('num');
                $text = oxidized_version_config($server, $full, $oid, $epoch > 0 ? $epoch : null, $num > 0 ? $num : null);
                $source = 'version';
                $time = $epoch;
            } else {
                $lines = oxidized_fetch_config($server, $full);
                $text = oxidized_join_lines($lines);
                $source = 'current';
                $time = 0;
            }
            $text = oxidized_utf8($text);
            $lineCount = $text === '' ? 0 : substr_count($text, "\n") + (substr($text, -1) === "\n" ? 0 : 1);

            echo json_encode([
                'ok' => true,
                'full_name' => $full,
                'source' => $source,
                'oid' => $oid,
                'time' => $time,
                'config' => $text,
                'bytes' => strlen($text),
                'lines' => $lineCount,
            ]);
            break;
        }

        case 'diff': {
            $serverId = oxidized_query_int('server_id');
            $fullName = oxidized_query_str('full_name');
            $oid = oxidized_query_str('oid');
            $oid2 = oxidized_query_str('oid2');
            if ($serverId <= 0) {
                throw new InvalidArgumentException('server_id is required.');
            }
            if ($oid === '') {
                throw new InvalidArgumentException('oid is required.');
            }
            $server = oxidized_server_row($db, $serverId, true);
            $epoch = oxidized_query_int('epoch');
            $num = oxidized_query_int('num');
            $text = oxidized_version_diff(
                $server,
                $fullName,
                $oid,
                $oid2 !== '' ? $oid2 : null,
                $epoch > 0 ? $epoch : null,
                $num > 0 ? $num : null,
                45
            );
            $text = oxidized_utf8($text);

            echo json_encode([
                'ok' => true,
                'oid' => $oid,
                'oid2' => $oid2,
                'diff' => $text,
            ]);
            break;
        }

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Unknown action.']);
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (OxidizedApiException $e) {
    http_response_code(502);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    api_log_exception($e, 'oxidized');
    http_response_code(500);
    echo json_encode(['error' => 'Request failed.']);
}
