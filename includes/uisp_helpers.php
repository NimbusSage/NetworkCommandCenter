<?php
/**
 * Shared UISP helper functions — used by both the web API (api/uisp.php) and
 * the background cron refresh script (api/uisp_cron.php).
 *
 * Requires: bootstrap.php (provides get_db, get_config, decrypt_value, ncc_log).
 */

// ── Server loader ─────────────────────────────────────────────────────────────

class UispApiException extends RuntimeException {}

/**
 * Validate and normalise a UISP API base URL.
 * Only http(s) URLs with a host are allowed; credentials, query strings,
 * fragments, control characters and link-local/metadata hosts are rejected.
 */
function uisp_validate_api_url(string $url): string {
    $url = trim($url);
    if ($url === '' || strlen($url) > 2048) {
        throw new InvalidArgumentException('API URL is required.');
    }
    if (preg_match('/[\x00-\x20\x7F]/', $url)) {
        throw new InvalidArgumentException('API URL contains invalid characters.');
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        throw new InvalidArgumentException('API URL must be a full http:// or https:// URL.');
    }
    $scheme = strtolower((string)$parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        throw new InvalidArgumentException('API URL must use http:// or https://.');
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        throw new InvalidArgumentException('API URL must not contain login details.');
    }
    if (isset($parts['query']) || isset($parts['fragment'])) {
        throw new InvalidArgumentException('API URL must not contain a query string or fragment.');
    }
    if (isset($parts['port']) && ((int)$parts['port'] < 1 || (int)$parts['port'] > 65535)) {
        throw new InvalidArgumentException('API URL port is invalid.');
    }
    $host = strtolower(trim((string)$parts['host'], '[]'));
    if ($host === '' || !preg_match('/^[a-z0-9._\-:]+$/', $host)) {
        throw new InvalidArgumentException('API URL host is invalid.');
    }
    if (in_array($host, ['metadata.google.internal', 'metadata', 'instance-data'], true)) {
        throw new InvalidArgumentException('API URL host is not allowed.');
    }
    $packed = @inet_pton($host);
    if ($packed !== false) {
        $isLinkLocal = (strlen($packed) === 4 && strncmp($packed, "\xA9\xFE", 2) === 0)
            || (strlen($packed) === 16 && strncmp($packed, "\xFE\x80", 2) === 0);
        $isMulticast = (strlen($packed) === 4 && ord($packed[0]) >= 224 && ord($packed[0]) <= 239)
            || (strlen($packed) === 16 && ord($packed[0]) === 0xFF);
        $isUnspecified = $packed === str_repeat("\0", strlen($packed));
        if ($isLinkLocal || $isMulticast || $isUnspecified) {
            throw new InvalidArgumentException('API URL host is not allowed.');
        }
    }
    if (isset($parts['path']) && strpos($parts['path'], '..') !== false) {
        throw new InvalidArgumentException('API URL path is invalid.');
    }
    return rtrim($url, '/');
}

/** Common cURL options for authenticated UISP calls (no redirects, HTTP(S) only). */
function uisp_curl_secure_options(): array {
    return [
        CURLOPT_PROTOCOLS        => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS  => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION   => false,
    ];
}

function get_uisp_server(SQLite3 $db, int $id): array {
    $stmt = $db->prepare('SELECT * FROM uisp_servers WHERE id = :id AND enabled = 1 LIMIT 1');
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$row) throw new InvalidArgumentException('UISP server not found or disabled.');
    return $row;
}

// ── HTTP proxy ────────────────────────────────────────────────────────────────

/**
 * Authenticated GET request to a UISP server. Returns decoded JSON.
 *
 * @param bool $quick  true = short timeout (test/single device), false = large (lists/stats)
 */
function uisp_get(array $server, string $path, array $params = [], bool $quick = false): mixed {
    $api_key  = decrypt_value($server['api_key_encrypted']);
    $base_url = uisp_validate_api_url((string)$server['api_url']);
    $url      = $base_url . '/' . ltrim($path, '/');
    if (!empty($params)) $url .= '?' . http_build_query($params);

    $config  = get_config();
    if ($quick) {
        $timeout = (int)($server['timeout_quick'] ?? 0) > 0
            ? (int)$server['timeout_quick']
            : (int)($config['uisp_timeout_quick'] ?? $config['uisp_timeout'] ?? 15);
    } else {
        $timeout = (int)($server['timeout_large'] ?? 0) > 0
            ? (int)$server['timeout_large']
            : (int)($config['uisp_timeout_large'] ?? $config['uisp_timeout'] ?? 60);
    }
    $verify = (bool)$server['verify_ssl'];

    $curl_opts = [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['X-Auth-Token: ' . $api_key, 'Accept: application/json'],
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
    ] + uisp_curl_secure_options();

    // Retry once on transient gateway/overload errors (502/503). Skip retry for
    // 504 (already slow) and auth errors. The short pause gives UISP a moment
    // to recover if it is temporarily unavailable.
    $body  = false;
    $code  = 0;
    $error = '';
    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $ch    = curl_init();
        curl_setopt_array($ch, $curl_opts);
        $body  = curl_exec($ch);
        $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false || $error !== '') break; // hard curl error — no point retrying

        if ($attempt === 1 && ($code === 502 || $code === 503)) {
            ncc_log('WARN', 'uisp', "UISP returned HTTP {$code} on attempt 1, retrying in 3s", ['url' => $url]);
            sleep(3);
            continue; // retry
        }
        break; // success or non-retryable error
    }

    if ($body === false) {
        ncc_log('WARN', 'uisp', 'UISP request failed', ['url' => $url, 'error' => $error]);
        throw new UispApiException('Could not reach the UISP server.');
    }
    if ($error !== '') {
        ncc_log('WARN', 'uisp', 'UISP request failed', ['url' => $url, 'error' => $error]);
        throw new UispApiException('Could not reach the UISP server.');
    }

    if ($code === 0) {
        ncc_log('WARN', 'uisp', 'UISP returned no HTTP response', ['url' => $url]);
        throw new UispApiException('No response from the UISP server. Check the URL and TLS settings.');
    }
    if ($code === 401 || $code === 403) {
        throw new UispApiException('UISP authentication failed. Check the API key.');
    }
    if ($code === 404) {
        throw new UispApiException('UISP endpoint not found. Check the API base URL.');
    }
    if ($code < 200 || $code >= 300) {
        $decoded = json_decode($body, true);
        $msg = $decoded['message']
            ?? $decoded['error']
            ?? $decoded['errorMessage']
            ?? (is_array($decoded['errorMessages'] ?? null) ? implode('; ', $decoded['errorMessages']) : null)
            ?? "HTTP $code";
        ncc_log('WARN', 'uisp', 'UISP request failed', ['url' => $url, 'status' => $code, 'message' => $msg]);
        throw new UispApiException('UISP returned an error (HTTP ' . $code . ').');
    }

    if (trim($body) === '') return null;
    $data = json_decode($body, true);
    if ($data === null) {
        ncc_log('WARN', 'uisp', 'UISP returned non-JSON response', ['url' => $url]);
        throw new UispApiException('UISP returned an unexpected response.');
    }
    return $data;
}

/**
 * Lightweight probe — returns [status_code, snippet] without throwing. Used by diagnose.
 */
function uisp_probe(string $url, string $api_key, bool $verify_ssl): array {
    $url = uisp_validate_api_url($url);
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['X-Auth-Token: ' . $api_key, 'Accept: application/json'],
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => $verify_ssl,
        CURLOPT_SSL_VERIFYHOST => $verify_ssl ? 2 : 0,
    ] + uisp_curl_secure_options());
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    if ($body === false || $cerr !== '') {
        ncc_log('WARN', 'uisp', 'UISP probe failed', ['url' => $url, 'error' => $cerr]);
        return [0, 'Connection failed'];
    }
    if ($code === 0)     return [0, 'No HTTP response (SSL/TLS failure or TCP reset)'];
    return [(int)$code, substr(is_string($body) ? $body : '', 0, 120)];
}

// ── Device list slimming ──────────────────────────────────────────────────────

/**
 * Compact a full UISP device object down to only the fields used by the list/browse UI.
 *
 * Uses a WHITELIST approach: explicitly keep named fields, discard everything else.
 * This is robust regardless of what fields UISP adds or what they're named —
 * the output size is bounded by what we actually need, not by what UISP returns.
 *
 * The UISP /devices endpoint can return 100–150 MB for large deployments
 * (statistics history, station tables, spectrum data, routing tables, etc.).
 * This function reduces that to ~200–500 bytes per device (~1–5 MB total).
 *
 * Full per-device detail is fetched on demand via /devices/{id} when selected,
 * so nothing displayed in the detail panel is affected by this compaction.
 */
function uisp_slim_device(array $d): array {
    $out = [];

    // identification — scalar fields only
    if (isset($d['identification']) && is_array($d['identification'])) {
        $id = $d['identification'];
        $out['identification'] = array_intersect_key($id, array_flip([
            'id', 'name', 'hostname', 'mac', 'type', 'model',
            'platform', 'firmwareVersion', 'ipAddress',
        ]));
        // nested site summary inside identification — include type for subscriber-site detection
        if (isset($id['site']) && is_array($id['site'])) {
            $out['identification']['site'] = array_intersect_key(
                $id['site'], array_flip(['id', 'name', 'type'])
            );
        }
    }

    // overview — scalar summary fields
    if (isset($d['overview']) && is_array($d['overview'])) {
        $out['overview'] = array_intersect_key($d['overview'], array_flip([
            'status', 'uptime', 'lastSeen', 'cpu', 'ram', 'tx', 'rx',
        ]));
    }

    // top-level ip
    if (array_key_exists('ipAddress', $d)) $out['ipAddress'] = $d['ipAddress'];

    // site summary
    if (isset($d['site']) && is_array($d['site'])) {
        $out['site'] = array_intersect_key($d['site'], array_flip(['id', 'name']));
    }

    // wireless — scalar summary fields only (no station lists, no scan arrays)
    if (isset($d['wireless']) && is_array($d['wireless'])) {
        $out['wireless'] = array_intersect_key($d['wireless'], array_flip([
            'mode', 'frequency', 'channelWidth', 'ssid', 'security',
            'signal', 'noiseFloor', 'txCapacity', 'rxCapacity',
            'ccq', 'txPower', 'encryption', 'apMac', 'distance', 'stationsCount',
        ]));
    }

    // interfaces — id/name/status only (no per-interface statistics)
    if (!empty($d['interfaces']) && is_array($d['interfaces'])) {
        $out['interfaces'] = array_map(function (array $iface): array {
            $i = array_intersect_key($iface, array_flip(['id', 'name']));
            if (isset($iface['identification']['name'])) {
                $i['identification'] = ['name' => $iface['identification']['name']];
            }
            if (isset($iface['status']) && is_array($iface['status'])) {
                $i['status'] = array_intersect_key(
                    $iface['status'], array_flip(['plugged', 'speed'])
                );
            }
            return $i;
        }, array_values($d['interfaces']));
    }

    // attributes — preserve parentId for OLT→ONU relationship mapping
    if (isset($d['attributes']['parentId'])) {
        $out['attributes'] = ['parentId' => $d['attributes']['parentId']];
    }

    return $out;
}

// ── Authenticated POST ────────────────────────────────────────────────────────

/**
 * Authenticated POST request to a UISP server. Returns decoded JSON.
 * $body = associative array (will be JSON-encoded), or null for an empty body.
 * Uses the quick timeout (test/single-device) — backup operations are fast.
 */
function uisp_post(array $server, string $path, ?array $body = null): mixed {
    $api_key  = decrypt_value($server['api_key_encrypted']);
    $base_url = uisp_validate_api_url((string)$server['api_url']);
    $url      = $base_url . '/' . ltrim($path, '/');
    $config   = get_config();
    $timeout  = (int)($server['timeout_quick'] ?? 0) > 0
        ? (int)$server['timeout_quick']
        : (int)($config['uisp_timeout_quick'] ?? $config['uisp_timeout'] ?? 15);
    $verify   = (bool)$server['verify_ssl'];

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body !== null ? json_encode($body) : '{}',
        CURLOPT_HTTPHEADER     => [
            'X-Auth-Token: ' . $api_key,
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
    ] + uisp_curl_secure_options());
    $resp  = curl_exec($ch);
    $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $error !== '') {
        ncc_log('WARN', 'uisp', 'UISP POST failed', ['url' => $url, 'error' => $error]);
        throw new UispApiException('Could not reach the UISP server.');
    }
    if ($code < 200 || $code >= 300) {
        $dec = json_decode($resp, true);
        $msg = $dec['message'] ?? $dec['error'] ?? "HTTP $code";
        ncc_log('WARN', 'uisp', 'UISP POST failed', ['url' => $url, 'status' => $code, 'message' => $msg]);
        throw new UispApiException('UISP returned an error (HTTP ' . $code . ').');
    }
    if (trim($resp) === '') return null;
    $data = json_decode($resp, true);
    if ($data === null) {
        ncc_log('WARN', 'uisp', 'UISP POST returned non-JSON', ['url' => $url]);
        throw new UispApiException('UISP returned an unexpected response.');
    }
    return $data;
}

// ── Server-side file cache ────────────────────────────────────────────────────
//
// Device + site lists → /var/cache/ncc/ (persistent across reboots)
// Stats / device-detail → /tmp (short-lived, auto-cleaned by OS)
// All browser clients share the same on-disk cache.

function uisp_cache_dir(): string {
    static $dir = null;
    if ($dir === null) {
        $candidate = '/var/cache/ncc';
        $dir = (is_dir($candidate) && is_writable($candidate)) ? $candidate : sys_get_temp_dir();
    }
    return $dir;
}

function uisp_cache_path(string $key): string {
    $safe       = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $key);
    $persistent = (bool)preg_match('/_devices$|_sites$/', $safe);
    $base       = $persistent ? uisp_cache_dir() : sys_get_temp_dir();
    return $base . '/ncc_uisp_' . $safe . '.json';
}

/**
 * Read from cache. Returns ['payload' => mixed, 'cached_at' => int] or null on miss/expired.
 */
function uisp_cache_get(string $key, int $ttl): ?array {
    if ($ttl <= 0) return null;
    $file = uisp_cache_path($key);
    if (!file_exists($file)) return null;
    $raw = file_get_contents($file);
    if ($raw === false) return null;
    $data = json_decode($raw, true);
    if (!isset($data['ts'], $data['payload'])) return null;
    if ((time() - $data['ts']) > $ttl) return null;
    return ['payload' => $data['payload'], 'cached_at' => $data['ts']];
}

/**
 * Write to cache. Returns the unix timestamp of the write.
 */
function uisp_cache_set(string $key, mixed $payload): int {
    $ts = time();
    file_put_contents(
        uisp_cache_path($key),
        json_encode(['ts' => $ts, 'payload' => $payload]),
        LOCK_EX
    );
    return $ts;
}

/**
 * Age of a cache entry in seconds, or -1 if it doesn't exist.
 */
function uisp_cache_age(string $key): int {
    $file = uisp_cache_path($key);
    if (!file_exists($file)) return -1;
    $raw  = file_get_contents($file);
    $data = $raw ? json_decode($raw, true) : null;
    if (!isset($data['ts'])) return -1;
    return time() - (int)$data['ts'];
}

/**
 * Write a tiny per-server summary file used by the main Dashboard.
 * Avoids decoding the full device list on every dashboard refresh.
 * Called after the device list is cached.
 */
function uisp_write_device_summary(int $server_id, array $devices): void {
    $online  = 0;
    $offline = 0;
    foreach ($devices as $d) {
        $status = $d['overview']['status'] ?? '';
        if ($status === 'active') $online++;
        else $offline++;
    }
    $path = uisp_cache_dir() . '/ncc_uisp_' . $server_id . '_summary.json';
    file_put_contents($path, json_encode([
        'total'   => count($devices),
        'online'  => $online,
        'offline' => $offline,
        'ts'      => time(),
    ]), LOCK_EX);
}

/**
 * Delete all cache files belonging to a server_id from all cache locations.
 */
function uisp_cache_clear_server(int $server_id): void {
    $dirs = array_unique([sys_get_temp_dir(), uisp_cache_dir()]);
    foreach ($dirs as $dir) {
        foreach (glob($dir . '/ncc_uisp_' . $server_id . '_*.json') as $file) {
            @unlink($file);
        }
    }
}

// ── CRM API helpers ───────────────────────────────────────────────────────────
//
// UISP CRM uses a separate API key (X-Auth-App-Key) and base path (/crm/api/v1.0).
// The CRM host is the same as the NMS host — derived by stripping the NMS path.

/**
 * Derive the CRM API base URL from the server's NMS API URL.
 * e.g. https://uisp.example.com/nms/api/v2.1 → https://uisp.example.com/crm/api/v1.0
 */
function crm_base_url(array $server): string {
    $url = uisp_validate_api_url((string)$server['api_url']);
    // Strip any /nms/api/vX.Y or /api/vX.Y suffix to get the bare host
    $url = preg_replace('#/(nms/)?api/v[0-9.]+$#i', '', $url);
    return $url . '/crm/api/v1.0';
}

/**
 * Authenticated GET request to the UISP CRM API (X-Auth-App-Key).
 * Throws if CRM key is not configured or on any HTTP/network error.
 */
function crm_get(array $server, string $path, array $params = []): mixed {
    if (empty($server['crm_api_key_encrypted'])) {
        throw new InvalidArgumentException('CRM API key is not configured for this server. Add it in server settings.');
    }
    $key      = decrypt_value($server['crm_api_key_encrypted']);
    $base_url = crm_base_url($server);
    $url      = $base_url . '/' . ltrim($path, '/');
    if (!empty($params)) $url .= '?' . http_build_query($params);
    $verify   = (bool)$server['verify_ssl'];
    $config   = get_config();
    $timeout  = (int)($server['timeout_quick'] ?? 0) > 0
        ? (int)$server['timeout_quick']
        : (int)($config['uisp_timeout_quick'] ?? $config['uisp_timeout'] ?? 15);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['X-Auth-App-Key: ' . $key, 'Accept: application/json'],
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
    ] + uisp_curl_secure_options());
    $body  = curl_exec($ch);
    $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($body === false || $error !== '') {
        ncc_log('WARN', 'uisp', 'UISP CRM request failed', ['url' => $url, 'error' => $error]);
        throw new UispApiException('Could not reach the UISP CRM server.');
    }
    if ($code === 401 || $code === 403)
        throw new UispApiException('UISP CRM authentication failed. Check the CRM API key.');
    if ($code === 404)
        throw new UispApiException('UISP CRM endpoint not found.');
    if ($code < 200 || $code >= 300) {
        $decoded = json_decode($body, true);
        $msg = $decoded['message'] ?? $decoded['error'] ?? "HTTP $code";
        ncc_log('WARN', 'uisp', 'UISP CRM request failed', ['url' => $url, 'status' => $code, 'message' => $msg]);
        throw new UispApiException('UISP CRM returned an error (HTTP ' . $code . ').');
    }
    if (trim($body) === '') return null;
    $data = json_decode($body, true);
    if ($data === null) {
        ncc_log('WARN', 'uisp', 'UISP CRM returned non-JSON', ['url' => $url]);
        throw new UispApiException('UISP CRM returned an unexpected response.');
    }
    return $data;
}

/**
 * Authenticated PATCH request to the UISP CRM API.
 */
function crm_patch(array $server, string $path, array $body): mixed {
    if (empty($server['crm_api_key_encrypted'])) {
        throw new InvalidArgumentException('CRM API key is not configured for this server.');
    }
    $key      = decrypt_value($server['crm_api_key_encrypted']);
    $base_url = crm_base_url($server);
    $url      = $base_url . '/' . ltrim($path, '/');
    $verify   = (bool)$server['verify_ssl'];
    $config   = get_config();
    $timeout  = (int)($server['timeout_quick'] ?? 0) > 0
        ? (int)$server['timeout_quick']
        : (int)($config['uisp_timeout_quick'] ?? $config['uisp_timeout'] ?? 15);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'PATCH',
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => [
            'X-Auth-App-Key: ' . $key,
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
    ] + uisp_curl_secure_options());
    $resp  = curl_exec($ch);
    $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $error !== '') {
        ncc_log('WARN', 'uisp', 'UISP CRM PATCH failed', ['url' => $url, 'error' => $error]);
        throw new UispApiException('Could not reach the UISP CRM server.');
    }
    if ($code === 401 || $code === 403)
        throw new UispApiException('UISP CRM authentication failed. Check the CRM API key.');
    if ($code < 200 || $code >= 300) {
        $dec = json_decode($resp, true);
        $msg = $dec['message'] ?? $dec['error'] ?? "HTTP $code";
        ncc_log('WARN', 'uisp', 'UISP CRM PATCH failed', ['url' => $url, 'status' => $code, 'message' => $msg]);
        throw new UispApiException('UISP CRM returned an error (HTTP ' . $code . ').');
    }
    if (trim($resp) === '') return null;
    $data = json_decode($resp, true);
    if ($data === null) {
        ncc_log('WARN', 'uisp', 'UISP CRM PATCH returned non-JSON', ['url' => $url]);
        throw new UispApiException('UISP CRM returned an unexpected response.');
    }
    return $data;
}

/**
 * Authenticated POST request to the UISP CRM API.
 */
function crm_post(array $server, string $path, array $body): mixed {
    if (empty($server['crm_api_key_encrypted'])) {
        throw new InvalidArgumentException('CRM API key is not configured for this server.');
    }
    $key      = decrypt_value($server['crm_api_key_encrypted']);
    $base_url = crm_base_url($server);
    $url      = $base_url . '/' . ltrim($path, '/');
    $verify   = (bool)$server['verify_ssl'];
    $config   = get_config();
    $timeout  = (int)($server['timeout_quick'] ?? 0) > 0
        ? (int)$server['timeout_quick']
        : (int)($config['uisp_timeout_quick'] ?? $config['uisp_timeout'] ?? 15);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => [
            'X-Auth-App-Key: ' . $key,
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
    ] + uisp_curl_secure_options());
    $resp  = curl_exec($ch);
    $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $error !== '') {
        ncc_log('WARN', 'uisp', 'UISP CRM POST failed', ['url' => $url, 'error' => $error]);
        throw new UispApiException('Could not reach the UISP CRM server.');
    }
    if ($code === 401 || $code === 403)
        throw new UispApiException('UISP CRM authentication failed. Check the CRM API key.');
    if ($code < 200 || $code >= 300) {
        $dec = json_decode($resp, true);
        $msg = $dec['message'] ?? $dec['error'] ?? "HTTP $code";
        ncc_log('WARN', 'uisp', 'UISP CRM POST failed', ['url' => $url, 'status' => $code, 'message' => $msg]);
        throw new UispApiException('UISP CRM returned an error (HTTP ' . $code . ').');
    }
    if (trim($resp) === '') return null;
    $data = json_decode($resp, true);
    if ($data === null) {
        ncc_log('WARN', 'uisp', 'UISP CRM POST returned non-JSON', ['url' => $url]);
        throw new UispApiException('UISP CRM returned an unexpected response.');
    }
    return $data;
}

/**
 * Authenticated DELETE request to the UISP CRM API.
 */
function crm_delete(array $server, string $path): void {
    if (empty($server['crm_api_key_encrypted'])) {
        throw new InvalidArgumentException('CRM API key is not configured for this server.');
    }
    $key      = decrypt_value($server['crm_api_key_encrypted']);
    $base_url = crm_base_url($server);
    $url      = $base_url . '/' . ltrim($path, '/');
    $verify   = (bool)$server['verify_ssl'];
    $config   = get_config();
    $timeout  = (int)($server['timeout_quick'] ?? 0) > 0
        ? (int)$server['timeout_quick']
        : (int)($config['uisp_timeout_quick'] ?? $config['uisp_timeout'] ?? 15);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'DELETE',
        CURLOPT_HTTPHEADER     => [
            'X-Auth-App-Key: ' . $key,
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
    ] + uisp_curl_secure_options());
    $resp  = curl_exec($ch);
    $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $error !== '') {
        ncc_log('WARN', 'uisp', 'UISP CRM DELETE failed', ['url' => $url, 'error' => $error]);
        throw new UispApiException('Could not reach the UISP CRM server.');
    }
    if ($code === 401 || $code === 403)
        throw new UispApiException('UISP CRM authentication failed. Check the CRM API key.');
    if ($code < 200 || $code >= 300) {
        $dec = json_decode($resp, true);
        $msg = $dec['message'] ?? $dec['error'] ?? "HTTP $code";
        ncc_log('WARN', 'uisp', 'UISP CRM DELETE failed', ['url' => $url, 'status' => $code, 'message' => $msg]);
        throw new UispApiException('UISP CRM returned an error (HTTP ' . $code . ').');
    }
}

// ── NMS mutating requests ──────────────────────────────────────────────────────

/**
 * Authenticated mutating request (PUT/POST/DELETE) to the UISP NMS API.
 * Returns decoded JSON response, or null for empty 2xx bodies (e.g. DELETE 200).
 * Throws on curl failure or any non-2xx HTTP response.
 *
 * @param string     $method  HTTP verb (PUT, POST, DELETE, PATCH)
 * @param array      $server  Server row from get_uisp_server()
 * @param string     $path    Path relative to api_url (e.g. "sites/{id}")
 * @param array|null $body    Request body; null = no body (e.g. DELETE)
 */
function uisp_mutate(string $method, array $server, string $path, ?array $body = null): mixed {
    $api_key = decrypt_value($server['api_key_encrypted']);
    $url     = uisp_validate_api_url((string)$server['api_url']) . '/' . ltrim($path, '/');
    $config  = get_config();
    $timeout = (int)($server['timeout_quick'] ?? 0) > 0
        ? (int)$server['timeout_quick']
        : (int)($config['uisp_timeout_quick'] ?? $config['uisp_timeout'] ?? 15);
    $verify  = (bool)$server['verify_ssl'];

    $headers = ['X-Auth-Token: ' . $api_key, 'Accept: application/json'];
    if ($body !== null) $headers[] = 'Content-Type: application/json';

    $ch = curl_init();
    $opts = [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
    ] + uisp_curl_secure_options();
    if ($body !== null) $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    curl_setopt_array($ch, $opts);

    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $cerr !== '') {
        ncc_log('WARN', 'uisp', 'UISP mutation failed', ['url' => $url, 'error' => $cerr]);
        throw new UispApiException('Could not reach the UISP server.');
    }
    if ($code < 200 || $code >= 300) {
        $dec = json_decode($resp, true);
        $msg = $dec['message'] ?? $dec['error'] ?? "HTTP $code";
        ncc_log('WARN', 'uisp', 'UISP mutation failed', ['url' => $url, 'status' => $code, 'message' => $msg]);
        if ($code === 409) {
            throw new UispApiException('UISP refused the change because the object is still in use (HTTP 409).');
        }
        throw new UispApiException('UISP returned an error (HTTP ' . $code . ').');
    }
    if (trim((string)$resp) === '') return null;
    $decoded = json_decode($resp, true);
    if ($decoded === null) {
        ncc_log('WARN', 'uisp', 'UISP mutation returned non-JSON', ['url' => $url]);
        throw new UispApiException('UISP returned an unexpected response.');
    }
    return $decoded;
}
