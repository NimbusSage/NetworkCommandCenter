<?php
/**
 * UISP Dashboard API
 *
 * Handles all AJAX actions for the UISP Dashboard tool:
 *   - Server CRUD      (list/add/update/delete/test)
 *   - UISP proxy       (list_devices, get_device, get_statistics, list_sites)
 *
 * All proxy actions forward requests to the configured UISP server using
 * the stored (AES-256-GCM encrypted) API key. SSL verification is optional
 * per server since many UISP installs use self-signed certificates.
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/uisp_helpers.php';

// Remove execution time limit — UISP is slow; curl timeouts are the real cap.
set_time_limit(0);

// Set memory limit to the server's total RAM so large UISP device lists and
// statistics responses never hit an arbitrary PHP cap. We read /proc/meminfo so
// this auto-scales to whatever machine NCC is installed on with no user config.
// Minimum 256 MB; falls back to 512 MB on non-Linux or if /proc is unavailable.
$_ncc_mem_kb = (int)@shell_exec("awk '/MemTotal/{print $2}' /proc/meminfo");
ini_set('memory_limit', ($_ncc_mem_kb > 0 ? max(256, (int)($_ncc_mem_kb / 1024)) : 512) . 'M');
unset($_ncc_mem_kb);

// ── Binary download — must intercept before JSON/gzip headers ─────────────────
// Streams a backup file from UISP directly to the browser as a file download.
// Auth is checked here; all other validation happens inline.
if (($_GET['action'] ?? '') === 'download_backup') {
    if (!is_logged_in()) { http_response_code(401); echo 'Unauthorized'; exit; }
    if (!user_can('tools.uisp')) { http_response_code(403); echo 'Forbidden'; exit; }

    $dl_server_id = (int)($_GET['server_id'] ?? 0);
    $dl_device_id = $_GET['device_id'] ?? '';
    $dl_backup_id = $_GET['backup_id'] ?? '';
    // Sanitise filename components — only allow safe characters in Content-Disposition
    $dl_filename  = preg_replace('/[^a-zA-Z0-9._\-]/', '_', $_GET['filename']  ?? 'backup');
    $dl_extension = preg_replace('/[^a-zA-Z0-9]/', '', $_GET['extension'] ?? 'tar');
    if ($dl_filename === '' || $dl_filename === null) $dl_filename = 'backup';
    if ($dl_extension === '' || strlen($dl_extension) > 8) $dl_extension = 'bin';

    if (!$dl_server_id
        || !preg_match('/^[a-zA-Z0-9\-]+$/', $dl_device_id)
        || !preg_match('/^[a-zA-Z0-9\-]+$/', $dl_backup_id)) {
        http_response_code(400); echo 'Invalid parameters.'; exit;
    }

    try {
        $dl_db     = get_db();
        $dl_server = get_uisp_server($dl_db, $dl_server_id);
        $dl_key    = decrypt_value($dl_server['api_key_encrypted']);
        $dl_base   = uisp_validate_api_url((string)$dl_server['api_url']);
        $dl_url    = $dl_base . "/devices/{$dl_device_id}/backups/{$dl_backup_id}";
        $dl_verify = (bool)$dl_server['verify_ssl'];

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $dl_url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['X-Auth-Token: ' . $dl_key, 'Accept: application/octet-stream'],
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => $dl_verify,
            CURLOPT_SSL_VERIFYHOST => $dl_verify ? 2 : 0,
        ] + uisp_curl_secure_options());
        $file_data = curl_exec($ch);
        $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err  = curl_error($ch);
        curl_close($ch);

        if ($file_data === false || $curl_err !== '') {
            ncc_log('WARN', 'uisp', 'Backup download failed', ['error' => $curl_err]);
            throw new UispApiException('Could not download the backup from UISP.');
        }
        if ($http_code !== 200) {
            ncc_log('WARN', 'uisp', 'Backup download failed', ['status' => $http_code]);
            throw new UispApiException('UISP returned an error while downloading the backup.');
        }

        $safe_name = $dl_filename . '.' . $dl_extension;
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $safe_name . '"');
        header('Content-Length: ' . strlen($file_data));
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        echo $file_data;
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        echo 'Invalid request.';
    } catch (UispApiException $e) {
        http_response_code(502);
        echo $e->getMessage();
    } catch (\Throwable $e) {
        api_log_exception($e, 'uisp');
        http_response_code(500);
        echo 'Download failed.';
    }
    exit;
}

header('Content-Type: application/json');

// Gzip-compress responses. JSON for 34k devices is 10MB+ uncompressed but ~1MB
// gzipped — a 10x reduction that turns an 8-10s transfer into under 1s.
// ob_gzhandler checks Accept-Encoding and only compresses if the client supports it.
if (extension_loaded('zlib')) ob_start('ob_gzhandler');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
}

$action = $_GET['action'] ?? '';
$uisp_write_actions = [
    'add_server', 'update_server', 'delete_server', 'test_server', 'diagnose', 'apply_url',
    'create_backup', 'upload_backup', 'update_service_plan',
    'create_site', 'update_site', 'delete_site', 'assign_device_site',
    'start_device_import', 'delete_device', 'invalidate_cache',
];
if (in_array($action, $uisp_write_actions, true)) {
    api_require_method('POST');
}
// Server configuration actions need settings.manage; operational actions need tools.uisp.
$uisp_config_actions = ['add_server', 'update_server', 'delete_server', 'test_server', 'diagnose', 'apply_url'];
if (in_array($action, $uisp_config_actions, true)) {
    require_permission_api('settings.manage');
} elseif (!user_can('tools.uisp') && !($action === 'list_servers' && user_can('settings.manage'))) {
    require_permission_api('tools.uisp');
}
$db     = null; // initialised inside try block so migration errors are caught cleanly

// ── Input helpers ─────────────────────────────────────────────────────────────

function uisp_input(): array {
    static $data = null;
    if ($data === null) {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
    }
    return $data;
}

function uisp_str(string $key, string $default = ''): string {
    return trim(uisp_input()[$key] ?? $default);
}

function uisp_int(string $key, int $default = 0): int {
    return (int)(uisp_input()[$key] ?? $default);
}

function uisp_bool(string $key, bool $default = false): bool {
    $v = uisp_input()[$key] ?? $default;
    return filter_var($v, FILTER_VALIDATE_BOOLEAN);
}

// ── Router ────────────────────────────────────────────────────────────────────

try {
    // get_db() runs pending migrations; keep it inside try so migration failures
    // (RuntimeException) are caught and returned as JSON 400 instead of blank 500.
    $db = get_db();

    switch ($action) {

        // ── SERVER CRUD ───────────────────────────────────────────────────────

        case 'list_servers': {
            $res     = $db->query('SELECT id, label, api_url, verify_ssl, enabled, sort_order, timeout_quick, timeout_large, cache_ttl_devices, crm_api_key_encrypted FROM uisp_servers ORDER BY sort_order, id');
            $servers = [];
            while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
                $row['verify_ssl']        = (bool)$row['verify_ssl'];
                $row['enabled']           = (bool)$row['enabled'];
                $row['timeout_quick']     = (int)$row['timeout_quick'];
                $row['timeout_large']     = (int)$row['timeout_large'];
                $row['cache_ttl_devices'] = (int)$row['cache_ttl_devices'];
                // Never expose encrypted key — send a boolean so UI can show "configured" state
                $row['has_crm_key']       = !empty($row['crm_api_key_encrypted']);
                unset($row['crm_api_key_encrypted']);
                $servers[]                = $row;
            }
            echo json_encode(['servers' => $servers]);
            break;
        }

        case 'add_server': {
            $label             = uisp_str('label');
            $api_url           = uisp_str('api_url');
            $api_key           = uisp_str('api_key');
            $crm_api_key       = uisp_str('crm_api_key');   // optional
            $verify_ssl        = uisp_bool('verify_ssl');
            $timeout_quick     = uisp_int('timeout_quick', 0);
            $timeout_large     = uisp_int('timeout_large', 0);
            $cache_ttl_devices = uisp_int('cache_ttl_devices', 0);

            if ($label === '')   throw new InvalidArgumentException('Label is required.');
            if ($api_url === '') throw new InvalidArgumentException('API URL is required.');
            if ($api_key === '') throw new InvalidArgumentException('API key is required.');

            $api_url  = uisp_validate_api_url($api_url);
            $enc      = encrypt_value($api_key);
            $crm_enc  = $crm_api_key !== '' ? encrypt_value($crm_api_key) : '';

            $stmt = $db->prepare(
                'INSERT INTO uisp_servers (label, api_url, api_key_encrypted, crm_api_key_encrypted, verify_ssl, timeout_quick, timeout_large, cache_ttl_devices)
                 VALUES (:label, :url, :key, :crmkey, :ssl, :tq, :tl, :ctd)'
            );
            $stmt->bindValue(':label',  $label,              SQLITE3_TEXT);
            $stmt->bindValue(':url',    $api_url,            SQLITE3_TEXT);
            $stmt->bindValue(':key',    $enc,                SQLITE3_TEXT);
            $stmt->bindValue(':crmkey', $crm_enc,            SQLITE3_TEXT);
            $stmt->bindValue(':ssl',    (int)$verify_ssl,    SQLITE3_INTEGER);
            $stmt->bindValue(':tq',     $timeout_quick,      SQLITE3_INTEGER);
            $stmt->bindValue(':tl',     $timeout_large,      SQLITE3_INTEGER);
            $stmt->bindValue(':ctd',    $cache_ttl_devices,  SQLITE3_INTEGER);
            $stmt->execute();

            $id = $db->lastInsertRowID();
            echo json_encode([
                'success'           => true,
                'id'                => $id,
                'label'             => $label,
                'api_url'           => $api_url,
                'verify_ssl'        => $verify_ssl,
                'enabled'           => true,
                'timeout_quick'     => $timeout_quick,
                'timeout_large'     => $timeout_large,
                'cache_ttl_devices' => $cache_ttl_devices,
                'has_crm_key'       => $crm_enc !== '',
            ]);
            break;
        }

        case 'update_server': {
            $id                = uisp_int('id');
            $label             = uisp_str('label');
            $api_url           = uisp_str('api_url');
            $api_key           = uisp_str('api_key');      // empty = keep existing
            $crm_api_key       = uisp_str('crm_api_key'); // empty = keep existing; '-' = clear
            $verify_ssl        = uisp_bool('verify_ssl');
            $timeout_quick     = uisp_int('timeout_quick', 0);
            $timeout_large     = uisp_int('timeout_large', 0);
            $cache_ttl_devices = uisp_int('cache_ttl_devices', 0);

            if ($id === 0)       throw new InvalidArgumentException('Invalid server ID.');
            if ($label === '')   throw new InvalidArgumentException('Label is required.');
            if ($api_url === '') throw new InvalidArgumentException('API URL is required.');

            $api_url = uisp_validate_api_url($api_url);

            // NMS key: re-encrypt only when a new value is provided
            if ($api_key !== '') {
                $enc_col = ', api_key_encrypted = :key';
                $enc     = encrypt_value($api_key);
            } else {
                $enc_col = '';
                $enc     = null;
            }

            // CRM key: re-encrypt when provided, clear when '-', keep existing when empty
            if ($crm_api_key === '-') {
                $crm_enc_col = ", crm_api_key_encrypted = :crmkey";
                $crm_enc     = '';           // explicit clear
            } elseif ($crm_api_key !== '') {
                $crm_enc_col = ", crm_api_key_encrypted = :crmkey";
                $crm_enc     = encrypt_value($crm_api_key);
            } else {
                $crm_enc_col = '';
                $crm_enc     = null;         // keep existing
            }

            $stmt = $db->prepare(
                "UPDATE uisp_servers
                 SET label = :label, api_url = :url, verify_ssl = :ssl,
                     timeout_quick = :tq, timeout_large = :tl,
                     cache_ttl_devices = :ctd $enc_col $crm_enc_col
                 WHERE id = :id"
            );
            $stmt->bindValue(':label', $label,              SQLITE3_TEXT);
            $stmt->bindValue(':url',   $api_url,            SQLITE3_TEXT);
            $stmt->bindValue(':ssl',   (int)$verify_ssl,    SQLITE3_INTEGER);
            $stmt->bindValue(':tq',    $timeout_quick,      SQLITE3_INTEGER);
            $stmt->bindValue(':tl',    $timeout_large,      SQLITE3_INTEGER);
            $stmt->bindValue(':ctd',   $cache_ttl_devices,  SQLITE3_INTEGER);
            $stmt->bindValue(':id',    $id,                 SQLITE3_INTEGER);
            if ($enc !== null)     $stmt->bindValue(':key',    $enc,     SQLITE3_TEXT);
            if ($crm_enc !== null) $stmt->bindValue(':crmkey', $crm_enc, SQLITE3_TEXT);
            $stmt->execute();

            echo json_encode(['success' => true]);
            break;
        }

        case 'delete_server': {
            $id = uisp_int('id');
            if ($id === 0) throw new InvalidArgumentException('Invalid server ID.');

            $stmt = $db->prepare('DELETE FROM uisp_servers WHERE id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();

            echo json_encode(['success' => true]);
            break;
        }

        case 'test_server': {
            $id = uisp_int('id');
            if ($id === 0) throw new InvalidArgumentException('Invalid server ID.');

            $server = get_uisp_server($db, $id);
            // Try lightweight endpoints in order; use quick timeout.
            $data = null;
            $lastErr = '';
            foreach (['user/profile', 'users/profile', 'sites'] as $probe) {
                try {
                    $data = uisp_get($server, $probe, [], true); // quick=true
                    break;
                } catch (Exception $e) {
                    $lastErr = $e->getMessage();
                }
            }

            if ($data === null) {
                throw new InvalidArgumentException($lastErr ?: 'Could not reach UISP API. Run Diagnose to check the URL format.');
            }

            echo json_encode(['success' => true, 'message' => 'Connection successful.']);
            break;
        }

        // ── URL diagnosis: probe multiple common UISP URL patterns ───────────
        case 'diagnose': {
            $id = uisp_int('id');
            if ($id === 0) throw new InvalidArgumentException('server_id is required.');

            $server  = get_uisp_server($db, $id);
            $api_url = uisp_validate_api_url((string)$server['api_url']);
            $api_key = decrypt_value($server['api_key_encrypted']);
            $verify  = (bool)$server['verify_ssl'];

            // Build a list of candidate base URLs to try.
            // We strip the user-supplied URL down to scheme+host+port, then re-append
            // each well-known UISP API path suffix.
            $parsed  = parse_url($api_url);
            $root    = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '');
            if (!empty($parsed['port'])) $root .= ':' . $parsed['port'];

            $candidates = [
                $api_url,                 // exactly as saved — first priority
                $root . '/nms/api/v2.1',
                $root . '/api/v2.1',
                $root . '/nms/api/v2',
                $root . '/api/v2',
            ];
            // De-duplicate while preserving order
            $seen = [];
            $unique = [];
            foreach ($candidates as $c) {
                $key = rtrim($c, '/');
                if (!isset($seen[$key])) { $seen[$key] = true; $unique[] = $key; }
            }

            $results = [];
            $recommended = null;
            foreach ($unique as $base) {
                $endpoint = $base . '/devices';
                [$code, $snippet] = uisp_probe($endpoint, $api_key, $verify);

                $ok = ($code === 200);
                $note = match(true) {
                    $code === 0   => 'No response — SSL/TLS failure, cert issue, or TCP reset',
                    $code === 200 => 'OK — this URL works',
                    $code === 401 => 'Wrong API key (URL path looks correct)',
                    $code === 403 => 'Forbidden — API key lacks read permissions',
                    $code === 404 => 'Path not found',
                    $code >= 500  => "UISP server error (HTTP $code)",
                    default       => "HTTP $code",
                };

                if ($ok && $recommended === null) $recommended = $base;

                $results[] = [
                    'base_url'    => $base,
                    'endpoint'    => $endpoint,
                    'status'      => $code,
                    'ok'          => $ok,
                    'note'        => $note,
                    'snippet'     => $code !== 200 ? substr($snippet, 0, 100) : null,
                ];
            }

            echo json_encode([
                'results'       => $results,
                'recommended'   => $recommended,
                'current_url'   => $server['api_url'],
            ]);
            break;
        }

        // ── Apply a diagnosed URL back to the server record ───────────────────
        case 'apply_url': {
            $id      = uisp_int('id');
            $new_url = uisp_str('api_url');
            if ($id === 0)      throw new InvalidArgumentException('Invalid server ID.');
            if ($new_url === '') throw new InvalidArgumentException('api_url is required.');

            $new_url = uisp_validate_api_url($new_url);
            $stmt = $db->prepare('UPDATE uisp_servers SET api_url = :url WHERE id = :id');
            $stmt->bindValue(':url', $new_url, SQLITE3_TEXT);
            $stmt->bindValue(':id',  $id,      SQLITE3_INTEGER);
            $stmt->execute();

            // Clear cache so next load uses new URL
            uisp_cache_clear_server($id);

            echo json_encode(['success' => true]);
            break;
        }

        // ── UISP PROXY — cached read-only passthrough ────────────────────────

        case 'list_devices': {
            $server_id = (int)($_GET['server_id'] ?? 0);
            $force     = !empty($_GET['force']);
            if (!$server_id) throw new InvalidArgumentException('server_id is required.');

            // Load server row first so we can honour the per-server cache TTL.
            $server     = get_uisp_server($db, $server_id);
            $config     = get_config();
            $global_ttl = (int)($config['uisp_cache_devices_ttl'] ?? 1800);
            // Per-server TTL overrides global when configured (> 0)
            $ttl        = ((int)($server['cache_ttl_devices'] ?? 0) > 0)
                ? (int)$server['cache_ttl_devices']
                : $global_ttl;
            $cache_key  = "{$server_id}_devices";

            // Web requests always serve from disk cache if it exists, regardless of age.
            // The cron job is the sole responsible party for re-fetching from UISP.
            // Only call UISP from here if: (1) force=1 (user-initiated), or
            //                              (2) no disk cache exists at all (first-ever load).
            if (!$force) {
                $hit = uisp_cache_get($cache_key, PHP_INT_MAX); // exist-only check, ignore TTL
                if ($hit) {
                    echo json_encode([
                        'devices'    => $hit['payload'],
                        'cached_at'  => $hit['cached_at'],
                        'from_cache' => true,
                        'stale'      => uisp_cache_age($cache_key) > $ttl,
                        'ttl'        => $ttl,
                    ]);
                    break;
                }
            }

            try {
                $data = uisp_get($server, 'devices', [], false); // large timeout — can be slow
            } catch (\Throwable $e) {
                // Fetch failed — return stale cache if we have one, so the user keeps
                // seeing data rather than a blank error screen.
                $stale = uisp_cache_get($cache_key, PHP_INT_MAX);
                if ($stale) {
                    $emsg = $e->getMessage();
                    ncc_log('WARN', 'uisp', "Force refresh failed for server {$server_id}, serving stale cache — {$emsg}");
                    echo json_encode([
                        'devices'     => $stale['payload'],
                        'cached_at'   => $stale['cached_at'],
                        'from_cache'  => true,
                        'stale'       => true,
                        'stale_error' => 'Could not refresh from UISP; showing cached data.',
                        'ttl'         => $ttl,
                    ]);
                    break;
                }
                throw $e; // no cache at all — surface the error
            }
            // Strip large sub-objects (statistics, stations, airview, etc.) before
            // caching and returning. Full detail is served by the get_device action.
            if (is_array($data)) $data = array_map('uisp_slim_device', $data);
            $cached_at = uisp_cache_set($cache_key, $data);
            if (is_array($data)) uisp_write_device_summary($server_id, $data);

            // Log if memory usage spikes above 80% of the current limit
            $mem_limit = (int)ini_get('memory_limit');
            $mem_used  = memory_get_peak_usage(true) / 1024 / 1024;
            if ($mem_limit > 0 && $mem_used > $mem_limit * 0.8) {
                ncc_log('WARN', 'system', 'High memory usage after UISP response',
                    ['used_mb' => round($mem_used), 'limit_mb' => $mem_limit, 'action' => 'list_devices']);
            }

            echo json_encode([
                'devices'    => $data,
                'cached_at'  => $cached_at,
                'from_cache' => false,
                'ttl'        => $ttl,
            ]);
            break;
        }

        case 'list_sites': {
            $server_id = (int)($_GET['server_id'] ?? 0);
            $force     = !empty($_GET['force']);
            if (!$server_id) throw new InvalidArgumentException('server_id is required.');

            $config    = get_config();
            $ttl       = (int)($config['uisp_cache_devices_ttl'] ?? 1800); // same TTL as devices
            $cache_key = "{$server_id}_sites";

            // Same policy as list_devices — serve disk cache regardless of age.
            if (!$force) {
                $hit = uisp_cache_get($cache_key, PHP_INT_MAX);
                if ($hit) {
                    echo json_encode([
                        'sites'     => $hit['payload'],
                        'cached_at' => $hit['cached_at'],
                        'from_cache'=> true,
                        'stale'     => uisp_cache_age($cache_key) > $ttl,
                    ]);
                    break;
                }
            }

            $server = get_uisp_server($db, $server_id);
            try {
                $data      = uisp_get($server, 'sites', [], true);
                $cached_at = uisp_cache_set($cache_key, $data);
                echo json_encode([
                    'sites'     => $data,
                    'cached_at' => $cached_at,
                    'from_cache'=> false,
                ]);
            } catch (\Throwable $e) {
                $stale = uisp_cache_get($cache_key, PHP_INT_MAX);
                if ($stale) {
                    ncc_log('WARN', 'uisp', "Sites force refresh failed for server {$server_id}, serving stale cache — " . $e->getMessage());
                    echo json_encode([
                        'sites'      => $stale['payload'],
                        'cached_at'  => $stale['cached_at'],
                        'from_cache' => true,
                        'stale'      => true,
                    ]);
                } else {
                    throw $e;
                }
            }
            break;
        }

        case 'get_device': {
            $server_id = (int)($_GET['server_id'] ?? 0);
            $device_id = $_GET['device_id'] ?? '';

            if (!$server_id)       throw new InvalidArgumentException('server_id is required.');
            if ($device_id === '') throw new InvalidArgumentException('device_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $device_id)) {
                throw new InvalidArgumentException('Invalid device_id format.');
            }

            $config    = get_config();
            $ttl       = (int)($config['uisp_cache_device_ttl'] ?? 300);
            $cache_key = "{$server_id}_device_{$device_id}";

            $hit = uisp_cache_get($cache_key, $ttl);
            if ($hit) {
                echo json_encode([
                    'device'    => $hit['payload'],
                    'cached_at' => $hit['cached_at'],
                    'from_cache'=> true,
                ]);
                break;
            }

            $server = get_uisp_server($db, $server_id);
            // Always use /devices/{id}/detail — it is served from UISP's database
            // and works reliably for offline/disconnected devices. It is also a
            // superset of /devices/{id} and includes the type-specific sub-objects
            // (airmax, airfiber) needed by the Wireless Stats AP summary. The
            // model-specific endpoints (airmaxes/{id}, airfibers/{id}) proxy live
            // to the device hardware and return 502 when the device is unreachable.
            $data      = uisp_get($server, "devices/$device_id/detail", [], true);
            $cached_at = uisp_cache_set($cache_key, $data);

            echo json_encode([
                'device'    => $data,
                'cached_at' => $cached_at,
                'from_cache'=> false,
            ]);
            break;
        }

        case 'get_stations': {
            // Returns the list of client stations currently connected to an AP.
            // Tries the dedicated /devices/{id}/stations endpoint first; falls back to
            // extracting the stations array from the full device detail response.
            $server_id = (int)($_GET['server_id'] ?? 0);
            $device_id = $_GET['device_id'] ?? '';
            $force     = !empty($_GET['force']);
            if ($device_id === '') throw new InvalidArgumentException('device_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $device_id))
                throw new InvalidArgumentException('Invalid device_id format.');

            $ttl       = 60; // 1-minute cache — station lists change frequently
            $cache_key = "{$server_id}_stations_{$device_id}";

            if (!$force) {
                $hit = uisp_cache_get($cache_key, $ttl);
                if ($hit) {
                    echo json_encode([
                        'stations'   => $hit['payload'],
                        'cached_at'  => $hit['cached_at'],
                        'from_cache' => true,
                    ]);
                    break;
                }
            }

            $server      = get_uisp_server($db, $server_id);
            $device_type = strtolower($_GET['device_type'] ?? '');
            $stations    = null;

            // Use the model-specific stations endpoint for each hardware family.
            // All three return the same flat station object format.
            $sta_endpoint = match($device_type) {
                'airfiber' => "devices/airfibers/$device_id/stations",
                'wave'     => "devices/waves/$device_id/stations",
                default    => "devices/airmaxes/$device_id/stations", // airMax + unknown
            };

            try {
                $stations = uisp_get($server, $sta_endpoint, [], true);
                if (!is_array($stations)) $stations = null;
            } catch (\Throwable $e) {
                $emsg = $e->getMessage();
                // 404 = endpoint not available for this type; 502 = device offline/unreachable.
                // Both are non-fatal — fall through to the /detail fallback.
                if (strpos($emsg, '404') === false && strpos($emsg, '502') === false) throw $e;
            }

            // Fallback: /devices/{id}/detail → interfaces[].stations
            // Works offline (DB-backed) and covers devices whose model-specific
            // stations endpoint is unavailable or returned 502.
            // Deduplicate by MAC — the same station can appear on multiple interfaces
            // (e.g. main + backup) so use MAC as the unique key.
            if ($stations === null) {
                $dev      = uisp_get($server, "devices/$device_id/detail", [], true);
                $seen     = [];
                $stations = [];
                foreach ($dev['interfaces'] ?? [] as $iface) {
                    if (empty($iface['stations']) || !is_array($iface['stations'])) continue;
                    foreach ($iface['stations'] as $sta) {
                        $mac = $sta['mac'] ?? ($sta['identification']['mac'] ?? null);
                        if ($mac !== null) {
                            if (isset($seen[$mac])) continue;
                            $seen[$mac] = true;
                        }
                        $stations[] = $sta;
                    }
                }
            }

            // Also deduplicate the primary endpoint result (UISP occasionally returns
            // the same station on multiple interfaces in the stations list).
            if (is_array($stations) && count($stations) > 0) {
                $seen    = [];
                $deduped = [];
                foreach ($stations as $sta) {
                    $mac = $sta['mac'] ?? null;
                    if ($mac !== null) {
                        if (isset($seen[$mac])) continue;
                        $seen[$mac] = true;
                    }
                    $deduped[] = $sta;
                }
                $stations = $deduped;
            }

            $cached_at = uisp_cache_set($cache_key, $stations);
            echo json_encode([
                'stations'   => $stations,
                'cached_at'  => $cached_at,
                'from_cache' => false,
            ]);
            break;
        }

        case 'get_statistics': {
            $server_id = (int)($_GET['server_id'] ?? 0);
            $device_id = $_GET['device_id'] ?? '';
            $interval  = $_GET['interval']  ?? 'hour';
            // JS sends ms timestamps; UISP expects Unix seconds
            $start_ms  = (int)($_GET['start'] ?? 0);
            $end_ms    = (int)($_GET['end']   ?? 0);

            if (!$server_id)       throw new InvalidArgumentException('server_id is required.');
            if ($device_id === '') throw new InvalidArgumentException('device_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $device_id)) {
                throw new InvalidArgumentException('Invalid device_id format.');
            }

            $allowed_intervals = ['hour', 'day', 'week', 'month', 'quarter', 'year'];
            if (!in_array($interval, $allowed_intervals, true)) $interval = 'hour';

            // UISP NMS REST API mixed units: start is a Unix timestamp in milliseconds,
            // but period is the window duration in seconds. Sending period in ms causes
            // UISP to treat it as an absurdly large value and fall back to its default
            // retention window, which is why only the last ~1/4 of longer ranges appeared.
            $params = ['interval' => $interval];
            if ($start_ms > 0) {
                $end_ms_val = $end_ms > 0 ? $end_ms : (int)(microtime(true) * 1000);
                $params['start']  = $start_ms;                                   // ms
                $params['period'] = max(1, (int)(($end_ms_val - $start_ms) / 1000)); // seconds
            }

            // Smart TTL: windows entirely in the past (end > 1h ago) don't change → 12h cache.
            $config     = get_config();
            $short_ttl  = (int)($config['uisp_cache_stats_ttl'] ?? 300);
            $end_sec_kv = $end_ms > 0 ? (int)($end_ms / 1000) : time();
            $ttl        = ($end_sec_kv < time() - 3600) ? 43200 : $short_ttl;

            $cache_key  = "{$server_id}_stats_{$device_id}_" . md5("{$interval}:{$start_ms}:{$end_ms}");

            $hit = uisp_cache_get($cache_key, $ttl);
            if ($hit) {
                echo json_encode([
                    'statistics' => $hit['payload'],
                    'cached_at'  => $hit['cached_at'],
                    'from_cache' => true,
                ]);
                break;
            }

            $server    = get_uisp_server($db, $server_id);
            $data      = uisp_get($server, "devices/$device_id/statistics", $params, false);

            // Count how many data points are available across all metric series.
            $series_count = 0;
            $point_count  = 0;
            if (is_array($data)) {
                foreach ($data as $k => $v) {
                    if (in_array($k, ['period','interval','interfaces'], true)) continue;
                    if (is_array($v)) {
                        foreach ($v as $sub) {
                            if (is_array($sub)) { $series_count++; $point_count += count($sub); }
                        }
                    }
                }
            }
            ncc_log('INFO', 'uisp', 'Statistics fetched', [
                'device'       => $device_id,
                'interval'     => $interval,
                'start_ms'     => $params['start'] ?? null,
                'period_s'     => $params['period'] ?? null,
                'metric_count' => is_array($data) ? count($data) : 0,
                'series'       => $series_count,
                'points'       => $point_count,
            ]);

            $cached_at = uisp_cache_set($cache_key, $data);

            echo json_encode([
                'statistics' => $data,
                'cached_at'  => $cached_at,
                'from_cache' => false,
            ]);
            break;
        }

        // ── Device config backups ─────────────────────────────────────────────

        case 'get_backups': {
            $server_id = (int)($_GET['server_id'] ?? 0);
            $device_id = $_GET['device_id'] ?? '';
            $force     = !empty($_GET['force']);
            if (!$server_id)      throw new InvalidArgumentException('server_id is required.');
            if ($device_id === '') throw new InvalidArgumentException('device_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $device_id))
                throw new InvalidArgumentException('Invalid device_id format.');

            $ttl       = 120; // 2-minute cache — backup lists rarely change
            $cache_key = "{$server_id}_backups_{$device_id}";

            if (!$force) {
                $hit = uisp_cache_get($cache_key, $ttl);
                if ($hit) {
                    echo json_encode([
                        'backups'    => $hit['payload'],
                        'cached_at'  => $hit['cached_at'],
                        'from_cache' => true,
                    ]);
                    break;
                }
            }

            $server    = get_uisp_server($db, $server_id);
            $data      = uisp_get($server, "devices/$device_id/backups", [], true);
            $cached_at = uisp_cache_set($cache_key, $data);
            echo json_encode([
                'backups'    => is_array($data) ? $data : [],
                'cached_at'  => $cached_at,
                'from_cache' => false,
            ]);
            break;
        }

        case 'create_backup': {
            // Triggers a new backup on the device and stores it in UISP.
            // Returns the new backup record (synchronous).
            $server_id = uisp_int('server_id');
            $device_id = uisp_str('device_id');
            if (!$server_id)      throw new InvalidArgumentException('server_id is required.');
            if ($device_id === '') throw new InvalidArgumentException('device_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $device_id))
                throw new InvalidArgumentException('Invalid device_id format.');

            $server = get_uisp_server($db, $server_id);
            $backup = uisp_post($server, "devices/$device_id/backups");

            // Invalidate backup list cache so next load shows the new entry
            @unlink(uisp_cache_path("{$server_id}_backups_{$device_id}"));

            echo json_encode(['success' => true, 'backup' => $backup]);
            break;
        }

        case 'upload_backup': {
            // Receives a backup file from the browser and stores it in UISP's
            // backup archive for that device (PUT /devices/{id}/backups).
            // This does NOT push a config to the device — it archives the file
            // in UISP so it appears in the backup list alongside auto-backups.
            $server_id = (int)($_POST['server_id'] ?? 0);
            $device_id = $_POST['device_id'] ?? '';
            if (!$server_id)      throw new InvalidArgumentException('server_id is required.');
            if ($device_id === '') throw new InvalidArgumentException('device_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $device_id))
                throw new InvalidArgumentException('Invalid device_id format.');

            $file = $_FILES['file'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK)
                throw new InvalidArgumentException('No file received or upload failed.');
            $tmp_path = (string)($file['tmp_name'] ?? '');
            if ($tmp_path === '' || !is_uploaded_file($tmp_path) || !is_readable($tmp_path))
                throw new InvalidArgumentException('Uploaded file is not readable.');
            $config = get_config();
            $max_bytes = (int)($config['uisp_upload_max_bytes'] ?? 67108864);
            if ($max_bytes < 1) $max_bytes = 67108864;
            $size = filesize($tmp_path);
            if ($size === false || $size < 1 || $size > $max_bytes)
                throw new InvalidArgumentException('Uploaded backup is empty or too large.');
            $orig_name = basename((string)($file['name'] ?? 'backup'));
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/', $orig_name) || strpos($orig_name, '..') !== false) {
                $orig_name = 'backup.bin';
            }
            if (!preg_match('/\.(backup|tar\.gz|tgz|zip|rsc|bin|gz|tar)$/i', $orig_name)) {
                $orig_name = 'backup.bin';
            }

            $server   = get_uisp_server($db, $server_id);
            $api_key  = decrypt_value($server['api_key_encrypted']);
            $base_url = uisp_validate_api_url((string)$server['api_url']);
            $url      = "{$base_url}/devices/{$device_id}/backups";
            $verify   = (bool)$server['verify_ssl'];
            $timeout  = (int)($server['timeout_quick'] ?? 0) > 0
                ? (int)$server['timeout_quick']
                : (int)($config['uisp_timeout_quick'] ?? $config['uisp_timeout'] ?? 15);

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => 'PUT',
                CURLOPT_POSTFIELDS     => ['file' => new CURLFile($tmp_path, 'application/octet-stream', $orig_name)],
                CURLOPT_HTTPHEADER     => ['X-Auth-Token: ' . $api_key, 'Accept: application/json'],
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => $verify,
                CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
            ] + uisp_curl_secure_options());
            $resp  = curl_exec($ch);
            $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $cerr  = curl_error($ch);
            curl_close($ch);

            if ($resp === false || $cerr !== '') {
                ncc_log('WARN', 'uisp', 'Backup upload failed', ['url' => $url, 'error' => $cerr]);
                throw new UispApiException('Could not upload the backup to UISP.');
            }
            if ($code < 200 || $code >= 300) {
                $dec = json_decode($resp, true);
                $msg = $dec['message'] ?? $dec['error'] ?? "HTTP $code";
                ncc_log('WARN', 'uisp', 'Backup upload failed', ['url' => $url, 'status' => $code, 'message' => $msg]);
                throw new UispApiException('UISP returned an error while uploading the backup (HTTP ' . $code . ').');
            }

            $backup = json_decode($resp, true);
            @unlink(uisp_cache_path("{$server_id}_backups_{$device_id}"));

            echo json_encode(['success' => true, 'backup' => $backup]);
            break;
        }

        // ── Subscriber site: QoS + service plan management ───────────────────

        case 'get_site_service': {
            // Returns the site's QoS config and CRM service info (ucrm block).
            // Used by the Service Package tab for subscriber (endpoint) sites.
            $server_id = (int)($_GET['server_id'] ?? 0);
            $site_id   = $_GET['site_id'] ?? '';
            $force     = !empty($_GET['force']);
            if (!$server_id)      throw new InvalidArgumentException('server_id is required.');
            if ($site_id === '')  throw new InvalidArgumentException('site_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $site_id))
                throw new InvalidArgumentException('Invalid site_id format.');

            $cache_key = "{$server_id}_site_{$site_id}";
            if (!$force) {
                $hit = uisp_cache_get($cache_key, 60);  // 60s — QoS can change quickly
                if ($hit) {
                    echo json_encode($hit['payload'] + ['cached_at' => $hit['cached_at'], 'from_cache' => true]);
                    break;
                }
            }

            $server = get_uisp_server($db, $server_id);
            $site   = uisp_get($server, "sites/$site_id", [], true);
            if (!is_array($site)) throw new InvalidArgumentException('Unexpected response from UISP sites endpoint.');

            $payload = [
                'qos'   => $site['qos']            ?? null,
                'ucrm'  => $site['ucrm']            ?? null,
                'name'  => $site['identification']['name']   ?? '',
                'status'=> $site['identification']['status'] ?? '',
                'type'  => $site['identification']['type']   ?? '',
                'from_cache' => false,
            ];
            $cached_at = uisp_cache_set($cache_key, $payload);
            echo json_encode($payload + ['cached_at' => $cached_at]);
            break;
        }

        case 'get_service_plans': {
            // Returns available CRM service plans.
            // If a CRM API key is configured: returns full plan data (speeds, periods).
            // Otherwise: falls back to the NMS /crm/service-plans endpoint (name only).
            //
            // has_crm_key is ALWAYS re-evaluated live from the DB and never stored in the
            // cache file, so toggling the CRM key in server settings takes effect immediately.
            // The plans list is cached for 5 minutes, but only served if the cache was built
            // with the same CRM key state — adding/removing a key busts the cache automatically.
            $server_id = (int)($_GET['server_id'] ?? 0);
            $force     = !empty($_GET['force']);
            if (!$server_id) throw new InvalidArgumentException('server_id is required.');

            $server      = get_uisp_server($db, $server_id);
            $has_crm_key = !empty($server['crm_api_key_encrypted']);

            $cache_key = "{$server_id}_service_plans";
            if (!$force) {
                $hit = uisp_cache_get($cache_key, 300);  // 5-minute cache — plans rarely change
                // Only use the cache if it was built with the same CRM key state.
                // Avoids serving NMS-only (no period IDs) data after a CRM key is added.
                if ($hit && (bool)($hit['payload']['crm_key_used'] ?? false) === $has_crm_key) {
                    $out = $hit['payload'];
                    unset($out['crm_key_used']); // internal flag, not sent to browser
                    $out['has_crm_key'] = $has_crm_key;
                    echo json_encode($out + ['cached_at' => $hit['cached_at'], 'from_cache' => true]);
                    break;
                }
            }

            if ($has_crm_key) {
                // Full CRM data: id, name, downloadSpeed, uploadSpeed, downloadBurst, uploadBurst, periods
                $plans_raw = crm_get($server, 'service-plans', ['servicePlanType' => 'internet']);
                $plans = [];
                foreach ((array)$plans_raw as $p) {
                    $plans[] = [
                        'id'            => (string)($p['id'] ?? ''),
                        'name'          => $p['name'] ?? '',
                        'downloadSpeed' => $p['downloadSpeed'] ?? null,  // Mbps
                        'uploadSpeed'   => $p['uploadSpeed']   ?? null,  // Mbps
                        'downloadBurst' => $p['downloadBurst'] ?? null,  // kB
                        'uploadBurst'   => $p['uploadBurst']   ?? null,  // kB
                        'periods'       => array_values(array_map(fn($per) => [
                            'id'     => (string)($per['id'] ?? ''),
                            'period' => $per['period'] ?? 1,
                            'price'  => $per['price'] ?? null,
                        ], array_filter((array)($p['periods'] ?? []), fn($per) => !empty($per['enabled'])))),
                    ];
                }
            } else {
                // NMS fallback: name only, no period IDs available
                $plans_raw = uisp_get($server, 'crm/service-plans', [], true);
                $plans = array_map(fn($p) => [
                    'id'      => (string)($p['id'] ?? ''),
                    'name'    => $p['name'] ?? '',
                    'periods' => [],
                ], (array)$plans_raw);
            }

            // crm_key_used is stored in the cache file only — used to detect stale cache
            // when the CRM key state changes. It is stripped before sending to the browser.
            $payload   = ['plans' => $plans, 'crm_key_used' => $has_crm_key];
            $cached_at = uisp_cache_set($cache_key, $payload);
            echo json_encode(['plans' => $plans, 'has_crm_key' => $has_crm_key, 'from_cache' => false, 'cached_at' => $cached_at]);
            break;
        }

        case 'update_service_plan': {
            // Replace a CRM service with a new one on the chosen plan period.
            // UISP does not update the service name when PATCHing servicePlanPeriodId,
            // so we mirror the native GUI behaviour: delete the old service and create a
            // fresh one, preserving all billing/contract/IP fields from the original.
            // Sequence: GET old → POST new → re-bind UISP location → DELETE old.
            $server_id  = uisp_int('server_id');
            $service_id = uisp_str('service_id');   // CRM service ID (numeric string)
            $period_id  = uisp_str('period_id');     // CRM service plan period ID

            if (!$server_id)        throw new InvalidArgumentException('server_id is required.');
            if ($service_id === '') throw new InvalidArgumentException('service_id is required.');
            if ($period_id === '')  throw new InvalidArgumentException('period_id is required.');
            if (!preg_match('/^\d+$/', $service_id))
                throw new InvalidArgumentException('Invalid service_id format.');
            if (!preg_match('/^\d+$/', $period_id))
                throw new InvalidArgumentException('Invalid period_id format.');

            $server = get_uisp_server($db, $server_id);
            if (empty($server['crm_api_key_encrypted']))
                throw new InvalidArgumentException('CRM API key is not configured for this server. Add it in server settings.');

            // 1. Fetch full current service — we need clientId and billing fields.
            $old = crm_get($server, "clients/services/$service_id");
            if (!is_array($old) || empty($old['clientId']))
                throw new InvalidArgumentException('Could not retrieve existing CRM service details.');

            $client_id    = (int)$old['clientId'];
            $unms_site_id = $old['unmsClientSiteId'] ?? null;

            // 2. Build the new service payload.
            //    Always-set: servicePlanPeriodId + status.
            //    Preserve: dates, billing config, contract, note, address, IPs, UISP binding.
            //    Omit: id, name (auto-set from plan), servicePlanId (derived), computed fields.
            $new_svc = [
                'servicePlanPeriodId' => (int)$period_id,
                'status'              => $old['status'] ?? 1,
            ];
            foreach ([
                'activeFrom', 'activeTo',
                'invoicingStart', 'invoicingPeriodType', 'invoicingPeriodStartDay',
                'contractLength', 'contractLengthType',
                'note', 'addressId', 'sendEmailsAutomatically', 'ipRanges',
            ] as $field) {
                if (array_key_exists($field, $old) && $old[$field] !== null) {
                    $new_svc[$field] = $old[$field];
                }
            }
            if (!empty($unms_site_id)) {
                $new_svc['unmsClientSiteId'] = $unms_site_id;
            }

            // 3. Create the new service. Abort if this fails so the original is untouched.
            $created = crm_post($server, "clients/$client_id/services", $new_svc);
            if (!is_array($created) || empty($created['id']))
                throw new InvalidArgumentException('Failed to create replacement service — original service was not modified.');

            $new_id = (int)$created['id'];

            // 4. Re-bind the UISP Location on the new service.
            //    The create payload may set unmsClientSiteId, but re-binding explicitly
            //    ensures the NMS site link is correct (same as the post-PATCH fix).
            if (!empty($unms_site_id)) {
                try {
                    crm_patch($server, "clients/services/$new_id/unmsclientsite/bind", [
                        'unmsClientSiteId' => $unms_site_id,
                    ]);
                } catch (\Throwable $e) {
                    ncc_log('WARN', 'uisp', "New service created but UISP location rebind failed", [
                        'server_id' => $server_id,
                        'new_id'    => $new_id,
                        'site_id'   => $unms_site_id,
                        'error'     => $e->getMessage(),
                    ]);
                }
            }

            // 5. Delete the old service. Non-fatal: log a warning and surface to the caller
            //    so the UI can notify the user to manually clean it up if needed.
            $delete_warning = null;
            try {
                crm_delete($server, "clients/services/$service_id");
            } catch (\Throwable $e) {
                $delete_warning = 'Old service could not be deleted automatically; clean it up manually in UISP.';
                ncc_log('WARN', 'uisp', "New service created but old service delete failed", [
                    'server_id' => $server_id,
                    'old_id'    => $service_id,
                    'new_id'    => $new_id,
                    'error'     => $e->getMessage(),
                ]);
            }

            // Invalidate site service cache so the UI reloads fresh data.
            $site_id = uisp_str('site_id');
            if ($site_id !== '') {
                $safe_site = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $site_id);
                @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_site_' . $safe_site . '.json');
                @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_service_plans.json');
            }

            ncc_log('OK', 'uisp', "Service replaced via CRM (delete+create)", [
                'server_id'      => $server_id,
                'old_service_id' => $service_id,
                'new_service_id' => $new_id,
                'period_id'      => $period_id,
                'client_id'      => $client_id,
                'rebound_site'   => $unms_site_id ?? 'none',
                'delete_warning' => $delete_warning ?? 'none',
            ]);
            echo json_encode([
                'success'        => true,
                'new_service_id' => $new_id,
                'delete_warning' => $delete_warning,
            ]);
            break;
        }

        // ── Fiber: ONU list for an OLT ───────────────────────────────────────
        // Filters the cached device list for ONUs whose attributes.parentId
        // matches the given OLT device UUID. No live UISP call needed.
        case 'get_onus': {
            $server_id = (int)($_GET['server_id'] ?? 0);
            $olt_id    = $_GET['device_id'] ?? '';
            if (!$server_id)      throw new InvalidArgumentException('server_id is required.');
            if ($olt_id === '')   throw new InvalidArgumentException('device_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $olt_id))
                throw new InvalidArgumentException('Invalid device_id format.');

            $cache_key = "{$server_id}_devices";
            $hit = uisp_cache_get($cache_key, PHP_INT_MAX); // ignore TTL — just need the list
            if (!$hit) {
                throw new InvalidArgumentException('Device list not cached. Load the device list first.');
            }

            $onus = [];
            foreach ($hit['payload'] as $d) {
                if (($d['attributes']['parentId'] ?? '') === $olt_id) {
                    $onus[] = $d;
                }
            }

            echo json_encode([
                'onus'       => $onus,
                'cached_at'  => $hit['cached_at'],
                'from_cache' => true,
                'total'      => count($onus),
            ]);
            break;
        }

        // ── Site Explorer: slim list + CRUD ──────────────────────────────────

        case 'list_sites_slim': {
            // Returns the minimal per-site fields needed by the Site Explorer list.
            // Reads from the existing sites disk cache (shared with list_sites) so
            // no extra UISP call is needed when the dashboard has already warmed it.
            // Each entry is ~150 bytes vs ~1100 bytes for the full object, reducing
            // a 32 MB payload to ~5 MB for a large network.
            $server_id = (int)($_GET['server_id'] ?? 0);
            $force     = !empty($_GET['force']);
            if (!$server_id) throw new InvalidArgumentException('server_id is required.');

            $config    = get_config();
            $ttl       = (int)($config['uisp_cache_devices_ttl'] ?? 1800);
            $cache_key = "{$server_id}_sites";

            $raw = null;
            if (!$force) {
                $hit = uisp_cache_get($cache_key, PHP_INT_MAX); // exist-only check
                if ($hit) {
                    $raw       = $hit['payload'];
                    $cached_at = $hit['cached_at'];
                    $stale     = uisp_cache_age($cache_key) > $ttl;
                }
            }
            if ($raw === null) {
                $server    = get_uisp_server($db, $server_id);
                $raw       = uisp_get($server, 'sites', [], false);
                $cached_at = uisp_cache_set($cache_key, $raw);
                $stale     = false;
            }

            $slim = array_map(function(array $s): array {
                $id    = $s['identification'] ?? [];
                $desc  = $s['description']    ?? [];
                $par   = $id['parent']        ?? null;
                $addr  = $desc['address']     ?? null;
                return [
                    'id'          => $s['id'] ?? ($id['id'] ?? ''),
                    'name'        => $id['name']      ?? '',
                    'type'        => $id['type']      ?? 'site',
                    'status'      => $id['status']    ?? 'inactive',
                    'suspended'   => (bool)($id['suspended'] ?? false),
                    'parentId'    => $par ? ($par['id']   ?? null) : null,
                    'parentName'  => $par ? ($par['name'] ?? null) : null,
                    'deviceCount' => (int)($desc['deviceCount'] ?? 0),
                    'address'     => $addr ? (strlen($addr) > 80 ? substr($addr, 0, 77) . '…' : $addr) : null,
                ];
            }, is_array($raw) ? $raw : []);

            echo json_encode([
                'sites'      => $slim,
                'total'      => count($slim),
                'cached_at'  => $cached_at ?? null,
                'from_cache' => ($raw !== null && !$force),
                'stale'      => $stale ?? false,
            ]);
            break;
        }

        case 'get_site': {
            // Full site object for Site Explorer detail panel (GET /sites/{id}).
            // Uses a short 2-minute cache since the site list is long-lived but
            // edit operations invalidate this key explicitly.
            $server_id = (int)($_GET['server_id'] ?? 0);
            $site_id   = $_GET['site_id'] ?? '';
            $force     = !empty($_GET['force']);
            if (!$server_id)     throw new InvalidArgumentException('server_id is required.');
            if ($site_id === '') throw new InvalidArgumentException('site_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $site_id))
                throw new InvalidArgumentException('Invalid site_id format.');

            $cache_key = "{$server_id}_sitedetail_{$site_id}";
            if (!$force) {
                $hit = uisp_cache_get($cache_key, 120);
                if ($hit) {
                    echo json_encode($hit['payload'] + ['cached_at' => $hit['cached_at'], 'from_cache' => true]);
                    break;
                }
            }
            $server = get_uisp_server($db, $server_id);
            $site   = uisp_get($server, "sites/$site_id", [], true);
            if (!is_array($site)) throw new InvalidArgumentException('Unexpected response from UISP sites endpoint.');
            $cached_at = uisp_cache_set($cache_key, $site);
            echo json_encode($site + ['cached_at' => $cached_at, 'from_cache' => false]);
            break;
        }

        case 'list_site_devices': {
            // Devices at a specific site (GET /devices?siteId=…).
            // Slimmed to only fields needed by the site device list.
            $server_id = (int)($_GET['server_id'] ?? 0);
            $site_id   = $_GET['site_id'] ?? '';
            $force     = !empty($_GET['force']);
            if (!$server_id)     throw new InvalidArgumentException('server_id is required.');
            if ($site_id === '') throw new InvalidArgumentException('site_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $site_id))
                throw new InvalidArgumentException('Invalid site_id format.');

            $cache_key = "{$server_id}_sitedevices_{$site_id}";
            if (!$force) {
                $hit = uisp_cache_get($cache_key, 120);
                if ($hit) {
                    echo json_encode(['devices' => $hit['payload'], 'cached_at' => $hit['cached_at'], 'from_cache' => true]);
                    break;
                }
            }
            $server  = get_uisp_server($db, $server_id);
            $devices = uisp_get($server, 'devices', ['siteId' => $site_id], true);
            if (!is_array($devices)) $devices = [];
            $devices   = array_map('uisp_slim_device', $devices);
            $cached_at = uisp_cache_set($cache_key, $devices);
            echo json_encode(['devices' => $devices, 'cached_at' => $cached_at, 'from_cache' => false]);
            break;
        }

        case 'create_site': {
            // Create a new NMS site (POST /sites).
            // POST only accepts {name, type}; any extra detail fields (address, location,
            // height, note, contact) are applied via a follow-up read-modify-write PUT.
            $server_id = uisp_int('server_id');
            $name      = uisp_str('name');
            $type      = uisp_str('type') ?: 'site';
            if (!$server_id)  throw new InvalidArgumentException('server_id is required.');
            if ($name === '') throw new InvalidArgumentException('name is required.');
            if (!in_array($type, ['site', 'endpoint'], true))
                throw new InvalidArgumentException('type must be "site" or "endpoint".');

            $server = get_uisp_server($db, $server_id);
            $result = uisp_mutate('POST', $server, 'sites', ['name' => $name, 'type' => $type]);
            if (!is_array($result) || empty($result['id']))
                throw new InvalidArgumentException('Site created but response was unexpected — could not get new site ID.');
            $new_site_id = $result['id'];

            // Apply any detail fields supplied by the caller via a follow-up PUT.
            $input       = uisp_input();
            $detail_keys = ['address', 'latitude', 'longitude', 'height', 'note',
                            'contact_name', 'contact_phone', 'contact_email'];
            $has_details = false;
            foreach ($detail_keys as $k) {
                if (array_key_exists($k, $input)) { $has_details = true; break; }
            }
            if ($has_details) {
                $site = uisp_get($server, "sites/$new_site_id", [], true);
                if (is_array($site)) {
                    if (array_key_exists('address', $input)) {
                        $a = trim($input['address'] ?? '');
                        $site['description']['address'] = $a !== '' ? $a : null;
                    }
                    if (array_key_exists('note', $input)) {
                        $site['description']['note'] = (trim($input['note'] ?? '') !== '') ? trim($input['note']) : null;
                    }
                    if (array_key_exists('height', $input)) {
                        $h = $input['height'];
                        $site['description']['height'] = ($h !== null && $h !== '') ? (float)$h : null;
                    }
                    foreach (['contact_name' => 'name', 'contact_phone' => 'phone', 'contact_email' => 'email'] as $pk => $ck) {
                        if (array_key_exists($pk, $input)) {
                            if (!isset($site['description']['contact']) || !is_array($site['description']['contact']))
                                $site['description']['contact'] = ['name' => null, 'phone' => null, 'email' => null];
                            $v = trim($input[$pk] ?? '');
                            $site['description']['contact'][$ck] = $v !== '' ? $v : null;
                        }
                    }
                    if (array_key_exists('latitude', $input) || array_key_exists('longitude', $input)) {
                        $lat = array_key_exists('latitude',  $input) ? $input['latitude']  : ($site['description']['location']['latitude']  ?? null);
                        $lon = array_key_exists('longitude', $input) ? $input['longitude'] : ($site['description']['location']['longitude'] ?? null);
                        $lat = ($lat !== null && $lat !== '') ? (float)$lat : null;
                        $lon = ($lon !== null && $lon !== '') ? (float)$lon : null;
                        $site['description']['location'] = ($lat !== null || $lon !== null)
                            ? ['latitude' => $lat, 'longitude' => $lon] : null;
                    }
                    $result = uisp_mutate('PUT', $server, "sites/$new_site_id", $site);
                }
            }

            // Bust the sites list cache so the new site appears on next load
            @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_sites.json');

            ncc_log('OK', 'uisp', "Site created: $name ($type)", ['server_id' => $server_id, 'site_id' => $new_site_id]);
            echo json_encode(['success' => true, 'site' => $result]);
            break;
        }

        case 'update_site': {
            // Update a site via read-modify-write (GET then PUT /sites/{id}).
            // The NMS PUT endpoint requires the full site object back; we fetch
            // the current state, merge in only the user-supplied fields, then PUT.
            $server_id = uisp_int('server_id');
            $site_id   = uisp_str('site_id');
            if (!$server_id)     throw new InvalidArgumentException('server_id is required.');
            if ($site_id === '') throw new InvalidArgumentException('site_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $site_id))
                throw new InvalidArgumentException('Invalid site_id format.');

            $server = get_uisp_server($db, $server_id);

            // Read current site (live — we need fresh data for the merge)
            $site = uisp_get($server, "sites/$site_id", [], true);
            if (!is_array($site)) throw new InvalidArgumentException('Site not found.');

            // Merge editable fields
            $input = uisp_input();
            if (array_key_exists('name', $input)) {
                $n = trim($input['name'] ?? '');
                if ($n === '') throw new InvalidArgumentException('name cannot be empty.');
                $site['identification']['name'] = $n;
            }
            if (array_key_exists('type', $input)) {
                $t = trim($input['type'] ?? '');
                if (!in_array($t, ['site', 'endpoint'], true))
                    throw new InvalidArgumentException('type must be "site" or "endpoint".');
                $site['identification']['type'] = $t;
            }
            if (array_key_exists('address', $input)) {
                $a = trim($input['address'] ?? '');
                $site['description']['address'] = $a !== '' ? $a : null;
            }
            if (array_key_exists('note', $input)) {
                $site['description']['note'] = (trim($input['note'] ?? '') !== '') ? trim($input['note']) : null;
            }
            if (array_key_exists('height', $input)) {
                $h = $input['height'];
                $site['description']['height'] = ($h !== null && $h !== '') ? (float)$h : null;
            }
            // Contact sub-object
            foreach (['contact_name' => 'name', 'contact_phone' => 'phone', 'contact_email' => 'email'] as $post_key => $contact_key) {
                if (array_key_exists($post_key, $input)) {
                    if (!isset($site['description']['contact']) || !is_array($site['description']['contact'])) {
                        $site['description']['contact'] = ['name' => null, 'phone' => null, 'email' => null];
                    }
                    $v = trim($input[$post_key] ?? '');
                    $site['description']['contact'][$contact_key] = $v !== '' ? $v : null;
                }
            }
            // GPS location
            if (array_key_exists('latitude', $input) || array_key_exists('longitude', $input)) {
                $lat = array_key_exists('latitude',  $input) ? $input['latitude']  : ($site['description']['location']['latitude']  ?? null);
                $lon = array_key_exists('longitude', $input) ? $input['longitude'] : ($site['description']['location']['longitude'] ?? null);
                $lat = ($lat !== null && $lat !== '') ? (float)$lat : null;
                $lon = ($lon !== null && $lon !== '') ? (float)$lon : null;
                $site['description']['location'] = ($lat !== null || $lon !== null) ? ['latitude' => $lat, 'longitude' => $lon] : null;
            }

            $result = uisp_mutate('PUT', $server, "sites/$site_id", $site);

            // Invalidate caches
            $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $site_id);
            @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_sites.json');
            @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_sitedetail_' . $safe . '.json');
            @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_site_' . $safe . '.json'); // service tab cache

            ncc_log('OK', 'uisp', "Site updated: $site_id", ['server_id' => $server_id]);
            echo json_encode(['success' => true, 'site' => $result]);
            break;
        }

        case 'delete_site': {
            // Delete a site (DELETE /sites/{id}).
            // UISP returns 409 if the site still has devices; uisp_mutate() surfaces
            // this with a user-friendly message.
            $server_id = uisp_int('server_id');
            $site_id   = uisp_str('site_id');
            if (!$server_id)     throw new InvalidArgumentException('server_id is required.');
            if ($site_id === '') throw new InvalidArgumentException('site_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $site_id))
                throw new InvalidArgumentException('Invalid site_id format.');

            $server = get_uisp_server($db, $server_id);
            uisp_mutate('DELETE', $server, "sites/$site_id");

            $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $site_id);
            @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_sites.json');
            @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_sitedetail_' . $safe . '.json');

            ncc_log('OK', 'uisp', "Site deleted: $site_id", ['server_id' => $server_id]);
            echo json_encode(['success' => true]);
            break;
        }

        case 'assign_device_site': {
            // Move a device to a different site, or unassign it entirely.
            // Flow: POST /devices/{id}/unassign (remove from current site)
            //       POST /devices/authorize      (assign to target site, if provided)
            $server_id = uisp_int('server_id');
            $device_id = uisp_str('device_id');
            $site_id   = uisp_str('site_id');   // empty = unassign only

            if (!$server_id)       throw new InvalidArgumentException('server_id is required.');
            if ($device_id === '') throw new InvalidArgumentException('device_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $device_id))
                throw new InvalidArgumentException('Invalid device_id format.');
            if ($site_id !== '' && !preg_match('/^[a-zA-Z0-9\-]+$/', $site_id))
                throw new InvalidArgumentException('Invalid site_id format.');

            $server = get_uisp_server($db, $server_id);

            $skip_unassign = (bool)(uisp_input()['skip_unassign'] ?? false);

            // Step 1: Unassign from current site (skip if flag set, e.g. for new devices)
            if (!$skip_unassign) {
                uisp_mutate('POST', $server, "devices/$device_id/unassign", []);
            }

            // Step 2: Assign to target site (if provided)
            if ($site_id !== '') {
                uisp_mutate('POST', $server, 'devices/authorize', [
                    'siteId'    => $site_id,
                    'deviceIds' => [$device_id],
                ]);
            }

            // Bust device detail + devices list cache so next load reflects new assignment
            $safe_dev = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $device_id);
            @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_device_' . $safe_dev . '.json');
            @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_devices.json');
            // Also bust site-devices cache for affected sites
            foreach (glob(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_sitedevices_*.json') ?: [] as $f) @unlink($f);

            $desc = $site_id !== '' ? "Device $device_id moved to site $site_id" : "Device $device_id unassigned";
            ncc_log('OK', 'uisp', $desc, ['server_id' => $server_id]);
            echo json_encode(['success' => true]);
            break;
        }

        // ── Device import / management ────────────────────────────────────────

        case 'start_device_import': {
            // Fire POST /devices/import and return immediately — import is async.
            // Caller must poll poll_device_by_ip to wait for the device to appear.
            $server_id = uisp_int('server_id');
            $items     = uisp_input()['items'] ?? null;

            if (!$server_id)            throw new InvalidArgumentException('server_id is required.');
            if (!is_array($items) || empty($items)) throw new InvalidArgumentException('items must be a non-empty array.');
            foreach ($items as $idx => $item) {
                if (empty($item['ip'])) throw new InvalidArgumentException("Item $idx is missing required field: ip.");
            }

            $server = get_uisp_server($db, $server_id);
            $result = uisp_mutate('POST', $server, 'devices/import', $items);

            // Bust devices list cache so the next poll_device_by_ip call fetches fresh data
            @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_devices.json');

            ncc_log('OK', 'uisp', 'Device import started', ['server_id' => $server_id, 'count' => count($items)]);
            echo json_encode(['success' => true, 'message' => $result['message'] ?? 'Import started']);
            break;
        }

        case 'poll_device_by_ip': {
            // GET — fresh fetch of device list, search by IP. No disk cache used.
            $server_id = (int)($_GET['server_id'] ?? 0);
            $ip        = trim($_GET['ip'] ?? '');

            if (!$server_id) throw new InvalidArgumentException('server_id is required.');
            if ($ip === '')  throw new InvalidArgumentException('ip is required.');

            $server  = get_uisp_server($db, $server_id);
            // Direct fresh fetch — bypass all caching
            $devices = uisp_get($server, 'devices', [], false);
            if (!is_array($devices)) $devices = [];

            $found = null;
            foreach ($devices as $d) {
                // Primary ipAddress may include CIDR notation (e.g. "10.1.2.3/24") — strip it
                $dev_ip = explode('/', (string)($d['ipAddress'] ?? ''))[0];
                if ($dev_ip === $ip) { $found = $d; break; }
                // Also check ipAddressList
                foreach ($d['ipAddressList'] ?? [] as $addr) {
                    if (explode('/', (string)$addr)[0] === $ip) { $found = $d; break 2; }
                }
            }

            if ($found !== null) {
                $slim = uisp_slim_device($found);
                // Preserve authorized flag (not in slim by default)
                $slim['identification']['authorized'] = (bool)($found['identification']['authorized'] ?? false);
                echo json_encode(['found' => true, 'device' => $slim]);
            } else {
                echo json_encode(['found' => false, 'device' => null]);
            }
            break;
        }

        case 'delete_device': {
            $server_id = uisp_int('server_id');
            $device_id = uisp_str('device_id');

            if (!$server_id)       throw new InvalidArgumentException('server_id is required.');
            if ($device_id === '') throw new InvalidArgumentException('device_id is required.');
            if (!preg_match('/^[a-zA-Z0-9\-]+$/', $device_id))
                throw new InvalidArgumentException('Invalid device_id format.');

            $server = get_uisp_server($db, $server_id);
            uisp_mutate('DELETE', $server, "devices/$device_id");

            $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $device_id);
            @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_device_' . $safe . '.json');
            @unlink(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_devices.json');
            foreach (glob(sys_get_temp_dir() . '/ncc_uisp_' . $server_id . '_sitedevices_*.json') ?: [] as $f) @unlink($f);

            ncc_log('OK', 'uisp', "Device deleted: $device_id", ['server_id' => $server_id]);
            echo json_encode(['success' => true]);
            break;
        }

        // ── Cache management ──────────────────────────────────────────────────

        case 'invalidate_cache': {
            // Called by the "Force Refresh" button — clears all cache for one server.
            // This is a POST action (CSRF-checked above).
            $server_id = uisp_int('server_id');
            if (!$server_id) throw new InvalidArgumentException('server_id is required.');

            uisp_cache_clear_server($server_id);

            echo json_encode(['success' => true, 'message' => 'Cache cleared.']);
            break;
        }

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Unknown action.']);
            break;
    }

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (UispApiException $e) {
    http_response_code(502);
    echo json_encode(['error' => $e->getMessage()]);
} catch (\Throwable $e) {
    // Catches unexpected PHP internals; log details and return a generic error.
    api_log_exception($e, 'uisp');
    http_response_code(500);
    echo json_encode(['error' => 'Request failed.']);
}
