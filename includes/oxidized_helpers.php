<?php
/**
 * Oxidized config backup helpers — used by public/api/oxidized.php.
 *
 * Talks to the Oxidized REST API (oxidized-web) from the server side so browser
 * clients never receive Oxidized credentials and never call the Oxidized host
 * directly. Works with any Oxidized server whose web interface is reachable
 * from the NCC host (HTTP or HTTPS, optional Basic auth).
 *
 * Requires: bootstrap.php (get_db, encrypt_value, decrypt_value, ncc_log).
 */

class OxidizedApiException extends RuntimeException {}

// ── URL and request validation ────────────────────────────────────────────────

/**
 * Validate and normalise an Oxidized web base URL.
 * Only http(s) URLs with a host are allowed; credentials, query strings,
 * fragments, control characters and link-local/metadata hosts are rejected.
 */
function oxidized_validate_base_url(string $url): string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 2048) {
        throw new InvalidArgumentException('Server URL is required.');
    }
    if (preg_match('/[\x00-\x20\x7F]/', $url)) {
        throw new InvalidArgumentException('Server URL contains invalid characters.');
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        throw new InvalidArgumentException('Server URL must be a full http:// or https:// URL.');
    }
    $scheme = strtolower((string)$parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        throw new InvalidArgumentException('Server URL must use http:// or https://.');
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        throw new InvalidArgumentException('Server URL must not contain login details. Use the username and password fields instead.');
    }
    if (isset($parts['query']) || isset($parts['fragment'])) {
        throw new InvalidArgumentException('Server URL must not contain a query string or fragment.');
    }
    if (isset($parts['port']) && ((int)$parts['port'] < 1 || (int)$parts['port'] > 65535)) {
        throw new InvalidArgumentException('Server URL port is invalid.');
    }
    $host = strtolower(trim((string)$parts['host'], '[]'));
    if ($host === '' || !preg_match('/^[a-z0-9._\-:]+$/', $host)) {
        throw new InvalidArgumentException('Server URL host is invalid.');
    }
    if (in_array($host, ['metadata.google.internal', 'metadata', 'instance-data'], true)) {
        throw new InvalidArgumentException('Server URL host is not allowed.');
    }
    $packed = @inet_pton($host);
    if ($packed !== false) {
        $isLinkLocal = (strlen($packed) === 4 && strncmp($packed, "\xA9\xFE", 2) === 0)
            || (strlen($packed) === 16 && strncmp($packed, "\xFE\x80", 2) === 0);
        $isMulticast = (strlen($packed) === 4 && ord($packed[0]) >= 224 && ord($packed[0]) <= 239)
            || (strlen($packed) === 16 && ord($packed[0]) === 0xFF);
        $isUnspecified = $packed === str_repeat("\0", strlen($packed));
        if ($isLinkLocal || $isMulticast || $isUnspecified) {
            throw new InvalidArgumentException('Server URL host is not allowed.');
        }
    }
    if (isset($parts['path']) && strpos($parts['path'], '..') !== false) {
        throw new InvalidArgumentException('Server URL path is invalid.');
    }
    return rtrim($url, '/');
}

/** Common cURL options for Oxidized calls (no redirects, HTTP(S) only). */
function oxidized_curl_secure_options(): array
{
    return [
        CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION  => false,
    ];
}

/** Optional Basic auth cURL options. Returns [] when no credentials are saved. */
function oxidized_basic_auth_options(array $server): array
{
    $user = trim((string)($server['auth_username'] ?? ''));
    $enc  = (string)($server['auth_password_encrypted'] ?? '');
    if ($user === '' || $enc === '') {
        return [];
    }
    $pass = decrypt_value($enc);
    if ($pass === '') {
        return [];
    }
    return [
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD  => $user . ':' . $pass,
    ];
}

/** Validate a Basic auth username. */
function oxidized_validate_auth_username(string $username): string
{
    $username = trim($username);
    if ($username === '') {
        return '';
    }
    if (strlen($username) > 128 || preg_match('/[\x00-\x1F\x7F:]/', $username)) {
        throw new InvalidArgumentException('Username is invalid (no colons or control characters).');
    }
    return $username;
}

// ── Server rows ───────────────────────────────────────────────────────────────

/**
 * Load one Oxidized server row. With $enabledOnly = true a disabled server is
 * treated as not found (used by browsing actions).
 */
function oxidized_server_row(SQLite3 $db, int $id, bool $enabledOnly = false): array
{
    $sql = 'SELECT * FROM oxidized_servers WHERE id = :id' . ($enabledOnly ? ' AND enabled = 1' : '') . ' LIMIT 1';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$row) {
        throw new InvalidArgumentException($enabledOnly ? 'Oxidized server not found or disabled.' : 'Oxidized server not found.');
    }
    return $row;
}

/** Public server fields (never returns the encrypted password). */
function oxidized_public_server(array $row): array
{
    return [
        'id'            => (int)$row['id'],
        'label'         => (string)$row['label'],
        'base_url'      => (string)$row['base_url'],
        'verify_ssl'    => (bool)$row['verify_ssl'],
        'enabled'       => (bool)$row['enabled'],
        'auth_username' => (string)($row['auth_username'] ?? ''),
        'has_password'  => (string)($row['auth_password_encrypted'] ?? '') !== '',
    ];
}

// ── HTTP calls ────────────────────────────────────────────────────────────────

/**
 * Perform one GET request to the Oxidized API. Returns
 * ['code' => int, 'body' => string, 'content_type' => string].
 * Throws OxidizedApiException on connection errors, auth failures and non-2xx.
 */
function oxidized_http_request(array $server, string $path, array $params = [], int $timeout = 30): array
{
    $base = oxidized_validate_base_url((string)($server['base_url'] ?? ''));
    if ($path === '' || $path[0] !== '/' || preg_match('/[\x00-\x20\x7F]/', $path)) {
        throw new InvalidArgumentException('Invalid Oxidized request path.');
    }
    $url = $base . $path;
    if (!empty($params)) {
        $url .= '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    $verify = (bool)($server['verify_ssl'] ?? true);
    $opts = [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Accept: application/json, text/plain;q=0.9, */*;q=0.5'],
        CURLOPT_TIMEOUT        => max(1, $timeout),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
    ] + oxidized_curl_secure_options() + oxidized_basic_auth_options($server);

    $ch = curl_init();
    curl_setopt_array($ch, $opts);
    $body  = curl_exec($ch);
    $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    $ctype = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    if ($body === false || $error !== '') {
        ncc_log('WARN', 'oxidized', 'Oxidized request failed', ['path' => $path, 'error' => $error]);
        throw new OxidizedApiException('Could not reach the Oxidized server.');
    }
    if ($code === 401 || $code === 403) {
        throw new OxidizedApiException('Oxidized authentication failed. Check the username and password.');
    }
    if ($code === 404) {
        throw new OxidizedApiException('Oxidized could not find that item (HTTP 404).');
    }
    if ($code < 200 || $code >= 300) {
        ncc_log('WARN', 'oxidized', 'Oxidized request returned an error', ['path' => $path, 'status' => $code]);
        throw new OxidizedApiException('Oxidized returned an error (HTTP ' . $code . ').');
    }
    return ['code' => $code, 'body' => (string)$body, 'content_type' => $ctype];
}

/** GET a JSON document from Oxidized and decode it. */
function oxidized_get_json(array $server, string $path, array $params = [], int $timeout = 30): mixed
{
    $res  = oxidized_http_request($server, $path, $params, $timeout);
    $body = trim($res['body']);
    if ($body === '') {
        return null;
    }
    $data = json_decode($body, true);
    if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
        ncc_log('WARN', 'oxidized', 'Oxidized returned non-JSON response', ['path' => $path]);
        throw new OxidizedApiException('Oxidized returned an unexpected response. Check that the URL points to an Oxidized web interface.');
    }
    return $data;
}

/**
 * Lightweight reachability probe. Oxidized has no dedicated health endpoint, so
 * ask for a node that does not exist: "404 Node not found" proves the API is there.
 *
 * @return array{ok: bool, status: int, message: string}
 */
function oxidized_probe(array $server, int $timeout = 10): array
{
    try {
        $base = oxidized_validate_base_url((string)($server['base_url'] ?? ''));
    } catch (InvalidArgumentException $e) {
        return ['ok' => false, 'status' => 0, 'message' => $e->getMessage()];
    }
    $verify = (bool)($server['verify_ssl'] ?? true);
    $opts = [
        CURLOPT_URL            => $base . '/node/show/__ncc_probe__.json',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        CURLOPT_TIMEOUT        => max(1, $timeout),
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => $verify,
        CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
    ] + oxidized_curl_secure_options() + oxidized_basic_auth_options($server);

    $ch = curl_init();
    curl_setopt_array($ch, $opts);
    $body  = curl_exec($ch);
    $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($body === false || $error !== '') {
        return ['ok' => false, 'status' => 0, 'message' => 'Could not reach the Oxidized server.'];
    }
    if ($code === 401 || $code === 403) {
        return ['ok' => false, 'status' => $code, 'message' => 'Authentication failed. Check the username and password.'];
    }
    if (($code >= 200 && $code < 300)
        || ($code === 404 && stripos((string)$body, 'Node not found') !== false)) {
        return ['ok' => true, 'status' => $code, 'message' => 'Connected to Oxidized.'];
    }
    if ($code === 404) {
        return ['ok' => false, 'status' => $code, 'message' => 'Reached a server, but it is not an Oxidized web interface. Check the URL.'];
    }
    return ['ok' => false, 'status' => $code, 'message' => 'Oxidized returned HTTP ' . $code . '.'];
}

// ── Node names and paths ──────────────────────────────────────────────────────

/**
 * Split "Group/Node" into ['group' => ..., 'node' => ...].
 * The group may be empty and may contain slashes; the node is the last segment.
 */
function oxidized_node_identity(string $fullName): array
{
    $fullName = trim($fullName);
    if ($fullName === '' || strlen($fullName) > 512) {
        throw new InvalidArgumentException('Node name is required.');
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $fullName)) {
        throw new InvalidArgumentException('Node name contains invalid characters.');
    }
    $pos = strrpos($fullName, '/');
    if ($pos === false) {
        $group = '';
        $node  = $fullName;
    } else {
        $group = substr($fullName, 0, $pos);
        $node  = substr($fullName, $pos + 1);
    }
    if ($node === '' || $node === '.' || $node === '..') {
        throw new InvalidArgumentException('Node name is invalid.');
    }
    if ($group !== '') {
        foreach (explode('/', $group) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..') {
                throw new InvalidArgumentException('Node name is invalid.');
            }
        }
    }
    return ['group' => $group, 'node' => $node];
}

/** URL-encode a slash-separated path segment by segment. */
function oxidized_encode_segments(string $value): string
{
    return implode('/', array_map('rawurlencode', explode('/', $value)));
}

/** API path for the current configuration of a node. */
function oxidized_fetch_path(string $fullName): string
{
    $id = oxidized_node_identity($fullName);
    $node = rawurlencode($id['node']);
    if ($id['group'] === '') {
        return '/node/fetch/' . $node . '.json';
    }
    return '/node/fetch/' . oxidized_encode_segments($id['group']) . '/' . $node . '.json';
}

/** Accept epoch seconds, numeric strings or Oxidized's date strings. */
function oxidized_parse_time(mixed $value): int
{
    if (is_int($value) || is_float($value)) {
        return (int)$value;
    }
    if (is_string($value) && trim($value) !== '') {
        $value = trim($value);
        if (ctype_digit($value)) {
            return (int)$value;
        }
        $ts = strtotime($value);
        return $ts === false ? 0 : $ts;
    }
    return 0;
}

/** Make sure a config string is valid UTF-8 so json_encode never fails. */
function oxidized_utf8(string $text): string
{
    if (mb_check_encoding($text, 'UTF-8')) {
        return $text;
    }
    return mb_convert_encoding($text, 'UTF-8', 'UTF-8');
}

// ── Node list ─────────────────────────────────────────────────────────────────

/**
 * Compact one Oxidized node entry to the whitelist of fields the UI uses.
 * Returns null when the entry has no usable node name.
 */
function oxidized_trim_node(array $n): ?array
{
    $name  = oxidized_utf8(trim((string)($n['name'] ?? '')));
    $group = oxidized_utf8(trim((string)($n['group'] ?? '')));
    $full  = oxidized_utf8(trim((string)($n['full_name'] ?? '')));
    if ($full === '') {
        if ($name === '') {
            return null;
        }
        $full = $group !== '' ? $group . '/' . $name : $name;
    }
    if ($name === '') {
        $pos  = strrpos($full, '/');
        $name = $pos === false ? $full : substr($full, $pos + 1);
    }
    if ($group === '' && strpos($full, '/') !== false) {
        $group = substr($full, 0, strrpos($full, '/'));
    }

    $status = '';
    $timeRaw = $n['time'] ?? ($n['last'] ?? null);
    if (isset($n['status']) && is_string($n['status'])) {
        $status = strtolower(trim($n['status']));
    }
    if (isset($n['last']) && is_array($n['last'])) {
        $last = $n['last'];
        if ($status === '' || $status === 'never') {
            $status = strtolower(trim((string)($last['status'] ?? '')));
        }
        if (isset($last['end'])) {
            $timeRaw = $last['end'];
        }
    } elseif (!isset($n['time']) && isset($n['mtime'])) {
        $timeRaw = $n['mtime'];
    }
    if ($status === '') {
        $status = 'never';
    }
    $status = preg_replace('/[^a-z0-9_]/', '_', $status);
    $status = substr($status, 0, 40);
    if ($status === '') {
        $status = 'unknown';
    }

    return [
        'name'      => $name,
        'full_name' => $full,
        'group'     => $group,
        'model'     => mb_substr(oxidized_utf8((string)($n['model'] ?? '')), 0, 80),
        'status'    => $status,
        'time'      => oxidized_parse_time($timeRaw),
    ];
}

/** Fetch the full node list and trim every entry. */
function oxidized_list_nodes(array $server, int $timeout = 30): array
{
    $data = oxidized_get_json($server, '/nodes.json', [], $timeout);
    if (!is_array($data)) {
        throw new OxidizedApiException('Oxidized returned an unexpected node list.');
    }
    $out = [];
    foreach ($data as $n) {
        if (!is_array($n)) {
            continue;
        }
        $trimmed = oxidized_trim_node($n);
        if ($trimmed !== null) {
            $out[] = $trimmed;
        }
    }
    return $out;
}

// ── Configuration and versions ────────────────────────────────────────────────

/** Current configuration of a node, as a list of lines. */
function oxidized_fetch_config(array $server, string $fullName, int $timeout = 30): array
{
    $data = oxidized_get_json($server, oxidized_fetch_path($fullName), [], $timeout);
    if (is_string($data)) {
        $data = explode("\n", $data);
    }
    if (!is_array($data)) {
        throw new OxidizedApiException('Oxidized returned an unexpected configuration response.');
    }
    $lines = [];
    foreach ($data as $line) {
        $lines[] = is_string($line) ? $line : '';
    }
    return $lines;
}

/**
 * Join an Oxidized JSON string-line array (e.g. from /node/fetch or
 * /node/version/diffs) back into text. Oxidized emits Ruby String#lines
 * output, so each element usually already ends with "\n". Joining with an
 * extra newline would double every line break.
 */
function oxidized_join_lines(array $lines): string
{
    $anyNewline = false;
    foreach ($lines as $line) {
        if (is_string($line) && str_contains($line, "\n")) {
            $anyNewline = true;
            break;
        }
    }
    $clean = array_map(fn($l) => is_string($l) ? $l : '', $lines);
    return $anyNewline ? implode('', $clean) : implode("\n", $clean);
}

/**
 * Version history of a node, newest first. Each entry:
 * ['oid', 'epoch', 'num', 'message'] where num is Oxidized's 1-based version
 * number (oldest = 1).
 */
function oxidized_versions(array $server, string $fullName, int $timeout = 45): array
{
    $id = oxidized_node_identity($fullName);
    $param = $id['group'] === '' ? $id['node'] : $id['group'] . '/' . $id['node'];
    $data = oxidized_get_json($server, '/node/version.json', ['node_full' => $param], $timeout);
    if (!is_array($data)) {
        return [];
    }
    $out = [];
    foreach ($data as $v) {
        if (!is_array($v)) {
            continue;
        }
        $oid = (string)($v['oid'] ?? '');
        if (!preg_match('/^[0-9a-f]{7,64}$/i', $oid)) {
            continue;
        }
        $out[] = [
            'oid'     => $oid,
            'epoch'   => oxidized_parse_time($v['time'] ?? 0),
            'num'     => 0,
            'message' => mb_substr(oxidized_utf8(trim((string)($v['message'] ?? ''))), 0, 200),
        ];
    }
    // Number oldest = 1, newest = N (same convention as the Oxidized web UI),
    // then present newest first.
    usort($out, fn($a, $b) => $a['epoch'] <=> $b['epoch']);
    foreach ($out as $i => &$row) {
        $row['num'] = $i + 1;
    }
    unset($row);
    return array_reverse($out);
}

/** Configuration of one historical version (raw text). */
function oxidized_version_config(array $server, string $fullName, string $oid, ?int $epoch = null, ?int $num = null, int $timeout = 20): string
{
    $id  = oxidized_node_identity($fullName);
    $oid = trim($oid);
    if (!preg_match('/^[0-9a-f]{7,64}$/i', $oid)) {
        throw new InvalidArgumentException('Invalid version ID.');
    }
    $params = [
        'node'   => $id['node'],
        'group'  => $id['group'],
        'oid'    => $oid,
        'format' => 'text',
    ];
    if ($epoch !== null && $epoch > 0) {
        $params['epoch'] = $epoch;
    }
    if ($num !== null && $num > 0) {
        $params['num'] = $num;
    }
    $res = oxidized_http_request($server, '/node/version/view', $params, $timeout);
    return $res['body'];
}

/**
 * Unified diff for a version (against its parent, or against $oid2 when given).
 * Returns patch text, or a plain "no differences" message when the patch is empty.
 */
function oxidized_version_diff(array $server, string $fullName, string $oid, ?string $oid2 = null, ?int $epoch = null, ?int $num = null, int $timeout = 30): string
{
    $id  = oxidized_node_identity($fullName);
    $oid = trim($oid);
    if (!preg_match('/^[0-9a-f]{7,64}$/i', $oid)) {
        throw new InvalidArgumentException('Invalid version ID.');
    }
    $params = [
        'node'   => $id['node'],
        'group'  => $id['group'],
        'oid'    => $oid,
        'format' => 'json',
    ];
    if ($epoch !== null && $epoch > 0) {
        $params['epoch'] = $epoch;
    }
    if ($num !== null && $num > 0) {
        $params['num'] = $num;
    }
    if ($oid2 !== null && $oid2 !== '') {
        $oid2 = trim($oid2);
        if (!preg_match('/^[0-9a-f]{7,64}$/i', $oid2)) {
            throw new InvalidArgumentException('Invalid comparison version ID.');
        }
        $params['oid2'] = $oid2;
    }
    $data = oxidized_get_json($server, '/node/version/diffs', $params, $timeout);
    if (is_string($data)) {
        return $data;
    }
    if (!is_array($data)) {
        return 'No diff available.';
    }
    $text = oxidized_join_lines($data);
    return trim($text) === '' ? 'No differences found.' : $text;
}

// ── Server-side node list cache ───────────────────────────────────────────────

function oxidized_cache_dir(): string
{
    static $dir = null;
    if ($dir === null) {
        $candidate = '/var/cache/ncc';
        $dir = (is_dir($candidate) && is_writable($candidate)) ? $candidate : sys_get_temp_dir();
    }
    return $dir;
}

function oxidized_cache_path(int $serverId, string $key): string
{
    $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $key);
    return oxidized_cache_dir() . '/ncc_oxidized_' . $serverId . '_' . $safe . '.json';
}

/** Read a cache entry. Returns ['payload' => mixed, 'cached_at' => int] or null. */
function oxidized_cache_get(int $serverId, string $key, int $ttl): ?array
{
    if ($ttl <= 0) {
        return null;
    }
    $file = oxidized_cache_path($serverId, $key);
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false) {
        return null;
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['ts']) || !array_key_exists('payload', $data)) {
        return null;
    }
    if ((time() - (int)$data['ts']) > $ttl) {
        return null;
    }
    return ['payload' => $data['payload'], 'cached_at' => (int)$data['ts']];
}

/** Write a cache entry. Returns the unix timestamp of the write. */
function oxidized_cache_set(int $serverId, string $key, mixed $payload): int
{
    $ts   = time();
    $file = oxidized_cache_path($serverId, $key);
    @file_put_contents($file, json_encode(['ts' => $ts, 'payload' => $payload]), LOCK_EX);
    @chmod($file, 0640);
    return $ts;
}

/** Delete every cache file belonging to a server. */
function oxidized_cache_clear_server(int $serverId): void
{
    foreach (glob(oxidized_cache_dir() . '/ncc_oxidized_' . $serverId . '_*.json') ?: [] as $file) {
        @unlink($file);
    }
}
