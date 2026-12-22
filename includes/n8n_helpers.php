<?php
/**
 * Helpers for the Integrations -> n8n tab.
 *
 * The web user cannot read or write /etc/n8n/n8n.env. A small root helper
 * (/usr/local/bin/ncc-n8n-config, shipped in deploy/n8n/) accepts one JSON
 * request on stdin, validates every value again and restarts n8n with a
 * health check and rollback. This file validates the same input first and
 * calls the helper through a fixed sudo rule.
 */

const NCC_N8N_HELPER = '/usr/local/bin/ncc-n8n-config';
const NCC_N8N_SUDO = '/usr/bin/sudo';

require_once __DIR__ . '/n8n_catalog.php';

class NccSudoRequired extends RuntimeException {}

/** True when the root helper and sudo are installed. */
function n8n_helper_available(): bool
{
    return is_executable(NCC_N8N_HELPER) && is_executable(NCC_N8N_SUDO);
}

/**
 * Call the root helper. Returns the decoded JSON response, or an array with
 * ok=false and an error message. Secrets are passed only on stdin.
 */
function n8n_helper_call(array $payload, int $timeout = 70): array
{
    if (!n8n_helper_available()) {
        return [
            'ok' => false,
            'error' => 'The n8n server helper is not installed. Run the n8n installer (deploy/n8n/install-n8n.sh) as root.',
        ];
    }
    $json = json_encode($payload);
    if ($json === false || strlen($json) > 65536) {
        return ['ok' => false, 'error' => 'Could not encode the request.'];
    }
    $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = @proc_open([NCC_N8N_SUDO, '-n', NCC_N8N_HELPER], $spec, $pipes);
    if (!is_resource($proc)) {
        return ['ok' => false, 'error' => 'Could not start the n8n server helper.'];
    }
    fwrite($pipes[0], $json);
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $stdout = '';
    $stderr = '';
    $deadline = microtime(true) + $timeout;
    $timedOut = false;
    while (true) {
        $read = [];
        if (!feof($pipes[1])) {
            $read[] = $pipes[1];
        }
        if (!feof($pipes[2])) {
            $read[] = $pipes[2];
        }
        if (!$read) {
            break;
        }
        $remaining = $deadline - microtime(true);
        if ($remaining <= 0) {
            $timedOut = true;
            break;
        }
        $write = null;
        $except = null;
        $ready = @stream_select($read, $write, $except, (int)$remaining, 200000);
        if ($ready === false) {
            break;
        }
        if ($ready > 0) {
            foreach ($read as $stream) {
                $chunk = stream_get_contents($stream);
                if ($chunk === false || $chunk === '') {
                    continue;
                }
                if ($stream === $pipes[1]) {
                    $stdout .= $chunk;
                } else {
                    $stderr .= $chunk;
                    if (strlen($stderr) > 4096) {
                        $stderr = substr($stderr, -4096);
                    }
                }
            }
        }
        $status = proc_get_status($proc);
        if (!$status['running'] && feof($pipes[1]) && feof($pipes[2])) {
            break;
        }
    }
    if ($timedOut) {
        proc_terminate($proc);
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);
    if ($timedOut) {
        return ['ok' => false, 'error' => 'The n8n helper timed out.'];
    }
    $decoded = json_decode(trim($stdout), true);
    if (trim($stderr) !== '') {
        try {
            ncc_log('WARN', 'n8n', 'n8n helper wrote to stderr', ['stderr' => substr(trim($stderr), 0, 500)]);
        } catch (Throwable $e) {
        }
    }
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'The n8n helper returned an unexpected response (exit ' . $exit . ').'];
    }
    return $decoded;
}

/** Validate and normalize the safe n8n settings form. */
function n8n_parse_settings_input(array $in): array
{
    $out = [];
    $has = static fn(string $k): bool => array_key_exists($k, $in);

    if ($has('GENERIC_TIMEZONE')) {
        $tz = trim((string)$in['GENERIC_TIMEZONE']);
        if ($tz === '' || strlen($tz) > 64 || !preg_match('/^[A-Za-z0-9_+\/-]+$/', $tz)
            || !in_array($tz, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException('Time zone is not valid (use an IANA name such as UTC or America/Chicago).');
        }
        $out['GENERIC_TIMEZONE'] = $tz;
    }
    if ($has('N8N_LOG_LEVEL')) {
        $v = strtolower(trim((string)$in['N8N_LOG_LEVEL']));
        if (!in_array($v, ['error', 'warn', 'info', 'debug'], true)) {
            throw new InvalidArgumentException('Log level must be error, warn, info or debug.');
        }
        $out['N8N_LOG_LEVEL'] = $v;
    }
    if ($has('EXECUTIONS_DATA_PRUNE')) {
        $v = filter_var($in['EXECUTIONS_DATA_PRUNE'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($v === null) {
            throw new InvalidArgumentException('Prune executions must be true or false.');
        }
        $out['EXECUTIONS_DATA_PRUNE'] = $v ? 'true' : 'false';
    }
    if ($has('EXECUTIONS_DATA_MAX_AGE')) {
        $v = (int)$in['EXECUTIONS_DATA_MAX_AGE'];
        if ($v < 1 || $v > 8760) {
            throw new InvalidArgumentException('Execution max age must be between 1 and 8760 hours.');
        }
        $out['EXECUTIONS_DATA_MAX_AGE'] = (string)$v;
    }
    if ($has('EXECUTIONS_DATA_SAVE_ON_SUCCESS')) {
        $v = strtolower(trim((string)$in['EXECUTIONS_DATA_SAVE_ON_SUCCESS']));
        if (!in_array($v, ['none', 'all'], true)) {
            throw new InvalidArgumentException('Save on success must be none or all.');
        }
        $out['EXECUTIONS_DATA_SAVE_ON_SUCCESS'] = $v;
    }
    if ($has('EXECUTIONS_DATA_SAVE_ON_ERROR')) {
        $v = strtolower(trim((string)$in['EXECUTIONS_DATA_SAVE_ON_ERROR']));
        if (!in_array($v, ['none', 'all'], true)) {
            throw new InvalidArgumentException('Save on error must be none or all.');
        }
        $out['EXECUTIONS_DATA_SAVE_ON_ERROR'] = $v;
    }
    if ($has('N8N_PAYLOAD_SIZE_MAX')) {
        $v = (int)$in['N8N_PAYLOAD_SIZE_MAX'];
        if ($v < 1 || $v > 64) {
            throw new InvalidArgumentException('Payload size limit must be between 1 and 64 MB.');
        }
        $out['N8N_PAYLOAD_SIZE_MAX'] = (string)$v;
    }
    return $out;
}

/** Validate and normalize the n8n server SMTP form. */
function n8n_parse_smtp_input(array $in): array
{
    $clean = static function ($value, string $label, int $max, bool $allowEmpty = true): string {
        if (!is_string($value) && !is_numeric($value)) {
            throw new InvalidArgumentException($label . ' must be text.');
        }
        $value = trim((string)$value);
        if (!$allowEmpty && $value === '') {
            throw new InvalidArgumentException($label . ' is required.');
        }
        if (strlen($value) > $max) {
            throw new InvalidArgumentException($label . ' is too long.');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new InvalidArgumentException($label . ' contains control characters.');
        }
        return $value;
    };

    $host = $clean($in['host'] ?? '', 'SMTP host', 253, false);
    $isIp = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    $isHost = preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/', $host) === 1;
    if (!$isIp && !$isHost) {
        throw new InvalidArgumentException('SMTP host is not a valid host name or IPv4 address.');
    }

    $encryption = strtolower($clean($in['encryption'] ?? 'starttls', 'Encryption', 16, false));
    if (!in_array($encryption, ['ssl', 'starttls', 'none'], true)) {
        throw new InvalidArgumentException('Encryption must be ssl, starttls or none.');
    }
    $defaultPort = ['ssl' => 465, 'starttls' => 587, 'none' => 25][$encryption];
    $portRaw = $in['port'] ?? '';
    if ($portRaw === '' || $portRaw === null) {
        $port = $defaultPort;
    } else {
        if (!is_numeric($portRaw)) {
            throw new InvalidArgumentException('SMTP port must be a number.');
        }
        $port = (int)$portRaw;
    }
    if ($port < 1 || $port > 65535) {
        throw new InvalidArgumentException('SMTP port must be between 1 and 65535.');
    }

    $username = $clean($in['username'] ?? '', 'Username', 320);
    $password = $in['password'] ?? '';
    if (!is_string($password)) {
        throw new InvalidArgumentException('Password must be text.');
    }
    if (strlen($password) > 1024) {
        throw new InvalidArgumentException('Password is too long.');
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $password)) {
        throw new InvalidArgumentException('Password contains control characters.');
    }

    $fromEmail = strtolower($clean($in['from_email'] ?? '', 'From email', 254, false));
    if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('From email is not valid.');
    }
    $fromName = $clean($in['from_name'] ?? '', 'From name', 100);

    return [
        'host' => $host,
        'port' => $port,
        'encryption' => $encryption,
        'username' => $username,
        'password' => $password,
        'from_email' => $fromEmail,
        'from_name' => $fromName,
    ];
}

/**
 * Keep the embedded n8n frame on the same host as the NCC page.
 *
 * n8n's session cookie is SameSite=Lax. When NCC is opened by private IP and
 * the frame uses a DNS name, the browser treats the frame as cross-site and
 * does not send the cookie, so n8n shows "Session expired" after login. Use
 * the configured editor port and path, but the request host.
 */
function n8n_embed_url_for_request(string $configured, ?string $requestHost = null): string
{
    $configured = rtrim(trim($configured), '/');
    if ($configured === '') {
        return '';
    }
    $parts = parse_url($configured);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return '';
    }
    $scheme = strtolower((string)$parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        return '';
    }
    if (isset($parts['port']) && ((int)$parts['port'] < 1 || (int)$parts['port'] > 65535)) {
        return '';
    }
    if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
        return '';
    }
    $rawHost = $requestHost ?? (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($rawHost === '' || preg_match('/[\x00-\x20\x7F]/', $rawHost)) {
        return $configured;
    }
    $host = parse_url('http://' . $rawHost, PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        return $configured;
    }
    $host = strtolower($host);
    $isIpv4 = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    $isIpv6 = (bool)preg_match('/^\[([0-9a-f:.]+)\]$/i', $host, $m)
        && filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    $isHost = preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/i', $host) === 1;
    if (!$isIpv4 && !$isIpv6 && !$isHost) {
        return $configured;
    }
    if (strcasecmp($host, strtolower((string)$parts['host'])) === 0) {
        return $configured;
    }
    $url = $scheme . '://' . $host;
    if (isset($parts['port'])) {
        $url .= ':' . (int)$parts['port'];
    }
    if (!empty($parts['path'])) {
        $path = '/' . ltrim((string)$parts['path'], '/');
        if (preg_match('/[\x00-\x20\x7F"\'<>\\\\]/', $path)) {
            return $configured;
        }
        $url .= $path;
    }
    return rtrim($url, '/');
}

/**
 * Validate a custom environment key name. Mirror of the root helper rules;
 * the helper re-checks everything before writing.
 */
function n8n_validate_custom_key(string $key): string
{
    if (!preg_match('/^[A-Z][A-Z0-9_]{1,63}$/', $key)) {
        throw new InvalidArgumentException('Custom key must be 2 to 64 uppercase letters, digits or underscores.');
    }
    if ($key === 'TZ') {
        return $key;
    }
    $special = ['NODE_OPTIONS', 'NODE_FUNCTION_ALLOW_BUILTIN', 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY', 'NO_PROXY'];
    $prefixOk = str_starts_with($key, 'N8N_')
        || str_starts_with($key, 'GENERIC_')
        || str_starts_with($key, 'EXECUTIONS_');
    if (!$prefixOk && !in_array($key, $special, true)) {
        throw new InvalidArgumentException('Custom keys must start with N8N_, GENERIC_ or EXECUTIONS_, or be TZ, NODE_OPTIONS, NODE_FUNCTION_ALLOW_BUILTIN or an approved proxy key.');
    }
    if (str_ends_with($key, '_FILE')) {
        throw new InvalidArgumentException('Keys ending in _FILE are not allowed.');
    }
    if (str_starts_with($key, 'NPM_CONFIG_')) {
        throw new InvalidArgumentException('NPM_CONFIG_ keys are not allowed.');
    }
    $reserved = [
        'PATH', 'HOME', 'LD_PRELOAD', 'LD_LIBRARY_PATH', 'PYTHONPATH',
        'BASH_ENV', 'ENV', 'SHELL', 'IFS', 'N8N_CONFIG_FILES', 'NODES_EXCLUDE', 'NODES_INCLUDE',
        'N8N_EMAIL_MODE', 'N8N_SMTP_HOST', 'N8N_SMTP_PORT', 'N8N_SMTP_SSL', 'N8N_SMTP_STARTTLS',
        'N8N_SMTP_USER', 'N8N_SMTP_PASS', 'N8N_SMTP_SENDER',
        'N8N_COMMUNITY_PACKAGES', 'N8N_COMMUNITY_PACKAGES_MANAGED_BY_ENV',
    ];
    if (in_array($key, $reserved, true) || n8n_catalog_entry($key) !== null) {
        throw new InvalidArgumentException($key . ' is reserved or managed by the settings catalog.');
    }
    return $key;
}

/** Validate a custom environment value. Never logs or echoes the value. */
function n8n_validate_custom_value($value, bool $secret): string
{
    if (is_bool($value) || is_array($value) || is_object($value) || $value === null) {
        throw new InvalidArgumentException('Custom value must be text.');
    }
    if (!is_string($value) && !is_numeric($value)) {
        throw new InvalidArgumentException('Custom value must be text.');
    }
    $value = (string)$value;
    if (strlen($value) > 4096) {
        throw new InvalidArgumentException('Custom value is too long (max 4096 characters).');
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
        throw new InvalidArgumentException('Custom value contains control characters or newlines.');
    }
    return $value;
}

/** True while the current session is inside the 5-minute re-auth window. */
function n8n_sudo_active(?int $now = null): bool
{
    $now = $now ?? time();
    $until = (int)($_SESSION['n8n_sudo_until'] ?? 0);
    return $until > $now;
}

/**
 * Verify a TOTP code (or the account password when TOTP is not enabled) and
 * open a 5-minute sudo window. Returns ['ok' => bool, 'error' => string].
 */
function n8n_sudo_grant($code, ?int $now = null): array
{
    $now = $now ?? time();
    if (is_int($code)) {
        $code = (string)$code;
    }
    if (!is_string($code)) {
        return ['ok' => false, 'error' => 'Enter a 6-digit code.'];
    }
    $code = trim($code);
    if ($code === '' || $code === '0') {
        return ['ok' => false, 'error' => 'Enter a 6-digit code.'];
    }
    $userId = function_exists('get_current_user_id') ? get_current_user_id() : (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return ['ok' => false, 'error' => 'Sign in again to continue.'];
    }
    try {
        $db = get_db();
        $stmt = $db->prepare(
            'SELECT id, totp_enabled, totp_secret_encrypted, totp_last_step, password_hash
             FROM users WHERE id = :id AND disabled = 0 LIMIT 1'
        );
        $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
        $user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not verify the code right now.'];
    }
    if (!$user) {
        return ['ok' => false, 'error' => 'Sign in again to continue.'];
    }
    if ((int)$user['totp_enabled'] === 1) {
        if (!preg_match('/^\d{6}$/', $code)) {
            return ['ok' => false, 'error' => 'Enter a 6-digit code.'];
        }
        require_once __DIR__ . '/totp.php';
        require_once __DIR__ . '/crypto.php';
        $secret = '';
        try {
            $secret = decrypt_value((string)$user['totp_secret_encrypted']);
        } catch (Throwable $e) {
            $secret = '';
        }
        if ($secret === '') {
            return ['ok' => false, 'error' => 'Two-factor authentication is not configured.'];
        }
        $res = totp_verify($secret, $code, (int)$user['totp_last_step'], 1, $now);
        if (empty($res['ok'])) {
            return ['ok' => false, 'error' => 'That code was not accepted.'];
        }
        try {
            $upd = $db->prepare('UPDATE users SET totp_last_step = :s WHERE id = :id');
            $upd->bindValue(':s', (int)$res['step'], SQLITE3_INTEGER);
            $upd->bindValue(':id', (int)$user['id'], SQLITE3_INTEGER);
            $upd->execute();
        } catch (Throwable $e) {
        }
    } else {
        if (!password_verify($code, (string)$user['password_hash'])) {
            return ['ok' => false, 'error' => 'Password was not accepted.'];
        }
    }
    $_SESSION['n8n_sudo_until'] = $now + 300;
    return ['ok' => true, 'error' => ''];
}

/** Throw NccSudoRequired unless the session is inside the sudo window. */
function n8n_require_sudo(): void
{
    if (!n8n_sudo_active()) {
        throw new NccSudoRequired('Verify your second factor to continue.');
    }
}

/** True when a backup id matches the helper-generated format. */
function n8n_backup_id_valid(string $id): bool
{
    return preg_match('/^[0-9]{8}T[0-9]{6}Z-[a-f0-9]{6,12}$/', $id) === 1;
}

/** True when an update target is an exact version (no tags, ranges or shell text). */
function n8n_update_version_valid(string $v): bool
{
    return strlen($v) <= 64
        && preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $v) === 1;
}

/** Strip terminal escapes and control characters from journal lines. */
function n8n_log_lines_sanitize(array $lines): array
{
    $out = [];
    foreach ($lines as $line) {
        if (!is_string($line)) {
            $line = is_scalar($line) ? (string)$line : '';
        }
        $line = preg_replace('/\x1B\[[0-9;?]*[ -\/]*[@-~]/', '', $line) ?? '';
        $line = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $line) ?? '';
        if (strlen($line) > 2000) {
            $line = substr($line, 0, 2000);
        }
        $out[] = rtrim($line, "\r\n");
    }
    return $out;
}
