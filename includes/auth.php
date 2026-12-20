<?php
/**
 * Authentication, session security, login throttling and TOTP helpers.
 *
 * Login is two-step: password first, then TOTP. A password-only session is
 * never treated as logged in. Every full session is stored server-side
 * (user_sessions) so it can be revoked, expires, and has an idle timeout.
 */

function auth_cfg(string $key, $default = null)
{
    try {
        $config = get_config();
        return $config[$key] ?? $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function auth_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    $trusted = auth_cfg('trusted_proxies', ['127.0.0.1', '::1']);
    if (in_array($remote, (array)$trusted, true)) {
        $proto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        if ($proto === 'https') {
            return true;
        }
    }
    return false;
}

/**
 * Client IP, using X-Forwarded-For only when the immediate peer is a trusted
 * proxy. Entries are scanned right-to-left and trusted proxy hops are skipped,
 * so a client cannot spoof its address by prepending values to the header.
 */
function auth_client_ip(): string
{
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $trusted = array_map('strval', (array)auth_cfg('trusted_proxies', ['127.0.0.1', '::1']));
    if (in_array($remote, $trusted, true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']);
        for ($i = count($parts) - 1; $i >= 0; $i--) {
            $ip = trim($parts[$i]);
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                continue;
            }
            if (in_array($ip, $trusted, true)) {
                continue;
            }
            return $ip;
        }
    }
    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '';
}

/** Cookie options used when clearing the session cookie (keeps SameSite). */
function auth_session_cookie_delete_options(): array
{
    $p = session_get_cookie_params();
    return [
        'expires'  => time() - 42000,
        'path'     => ($p['path'] ?? '') !== '' ? (string)$p['path'] : '/',
        'domain'   => (string)($p['domain'] ?? ''),
        'secure'   => (bool)($p['secure'] ?? false),
        'httponly' => (bool)($p['httponly'] ?? true),
        'samesite' => (string)($p['samesite'] ?? 'Strict'),
    ];
}

/** Enforce an HTTP method for an API endpoint, returning JSON 405 on mismatch. */
function api_require_method(string $method): void
{
    $want = strtoupper($method);
    $have = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($have !== $want) {
        http_response_code(405);
        header('Content-Type: application/json');
        header('Allow: ' . $want);
        echo json_encode(['error' => 'Method not allowed.']);
        exit;
    }
}

/** Verify the session CSRF token for a state-changing API request. */
function api_require_csrf(): void
{
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verify_csrf_token($csrf)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Invalid CSRF token. Please reload the page.']);
        exit;
    }
}

/** Log an unexpected API exception without exposing internals to the client. */
function api_log_exception(Throwable $e, string $category = 'api'): void
{
    if (function_exists('ncc_log')) {
        ncc_log('ERROR', $category, get_class($e) . ': ' . $e->getMessage(), [
            'file' => basename($e->getFile()),
            'line' => $e->getLine(),
            'action' => isset($_GET['action']) ? (string)$_GET['action'] : '',
        ]);
    }
}

/**
 * Map an API exception to [httpStatus, safeMessage].
 * InvalidArgumentException is treated as user-facing validation input;
 * everything else is logged and replaced with a generic message.
 */
function api_exception_response(Throwable $e, string $fallback = 'Request failed.'): array
{
    api_log_exception($e);
    if ($e instanceof InvalidArgumentException) {
        return [400, $e->getMessage()];
    }
    return [500, $fallback];
}

function auth_password_problem(string $password): ?string
{
    $min = (int)auth_cfg('password_min_length', 10);
    if ($min < 8) {
        $min = 8;
    }
    if (strlen($password) < $min) {
        return "Password must be at least {$min} characters.";
    }
    if (strlen($password) > 200) {
        return 'Password is too long.';
    }
    return null;
}

function auth_username_problem(string $username): ?string
{
    if (strlen($username) < 3 || strlen($username) > 64) {
        return 'Username must be 3 to 64 characters.';
    }
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $username)) {
        return 'Username may use letters, numbers, dots, dashes and underscores.';
    }
    return null;
}

function is_logged_in(): bool
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['mfa_ok'])) {
        return false;
    }
    return auth_validate_session();
}

function require_auth(): void
{
    if (!is_logged_in()) {
        header('Location: /login.php');
        exit;
    }
}

function get_current_user_name(): string
{
    return $_SESSION['username'] ?? 'Unknown';
}

function get_current_user_id(): int
{
    return (int)($_SESSION['user_id'] ?? 0);
}

function get_current_user_role(): string
{
    return $_SESSION['role'] ?? 'viewer';
}

/** Clear logged-in state without destroying the whole session (keeps CSRF token). */
function auth_clear_session(): void
{
    unset(
        $_SESSION['user_id'], $_SESSION['username'], $_SESSION['role'],
        $_SESSION['mfa_ok'], $_SESSION['session_token'], $_SESSION['totp_reenroll'],
        $_SESSION['n8n_sudo_until']
    );
}

/**
 * Validate the server-side session row and refresh the cached role.
 * Called on every authenticated request.
 */
function auth_validate_session(): bool
{
    static $checked = [];
    $token = (string)($_SESSION['session_token'] ?? '');
    if ($token === '') {
        auth_clear_session();
        return false;
    }
    $hash = hash('sha256', $token);
    if (isset($checked[$hash])) {
        return $checked[$hash];
    }
    try {
        $db = get_db();
        $stmt = $db->prepare(
            'SELECT s.id AS sid, s.user_id, s.last_seen_at, s.expires_at,
                    u.username, u.role, u.disabled, u.totp_enabled
             FROM user_sessions s
             JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = :h AND s.revoked_at IS NULL LIMIT 1'
        );
        $stmt->bindValue(':h', $hash, SQLITE3_TEXT);
        $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
        if (!$row || (int)$row['disabled'] === 1) {
            $checked[$hash] = false;
            auth_clear_session();
            return false;
        }
        $now = time();
        $expires = strtotime($row['expires_at'] . ' UTC');
        $lastSeen = strtotime($row['last_seen_at'] . ' UTC');
        $idle = (int)auth_cfg('session_idle_timeout', 7200);
        if (($expires !== false && $expires < $now) || ($lastSeen !== false && ($now - $lastSeen) > $idle)) {
            $rev = $db->prepare('UPDATE user_sessions SET revoked_at = CURRENT_TIMESTAMP WHERE id = :id');
            $rev->bindValue(':id', (int)$row['sid'], SQLITE3_INTEGER);
            $rev->execute();
            $checked[$hash] = false;
            auth_clear_session();
            return false;
        }
        // Refresh username/role so role changes take effect immediately.
        $_SESSION['username'] = $row['username'];
        $_SESSION['role'] = $row['role'];
        if ($_SESSION['user_id'] != (int)$row['user_id']) {
            $checked[$hash] = false;
            auth_clear_session();
            return false;
        }
        if ($lastSeen === false || ($now - $lastSeen) > 60) {
            $upd = $db->prepare('UPDATE user_sessions SET last_seen_at = :now WHERE id = :id');
            $upd->bindValue(':now', gmdate('Y-m-d H:i:s', $now), SQLITE3_TEXT);
            $upd->bindValue(':id', (int)$row['sid'], SQLITE3_INTEGER);
            $upd->execute();
        }
        $checked[$hash] = true;
        return true;
    } catch (Throwable $e) {
        // No database available (for example a partial CLI context): fail closed.
        auth_clear_session();
        return false;
    }
}

function create_user(string $username, string $password, string $role = 'admin'): bool
{
    $db = get_db();
    if (!in_array($role, ['admin', 'tech', 'viewer'], true)) {
        $role = 'viewer';
    }
    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $stmt = $db->prepare('INSERT INTO users (username, password_hash, role) VALUES (:username, :hash, :role)');
    $stmt->bindValue(':username', $username, SQLITE3_TEXT);
    $stmt->bindValue(':hash', $hash, SQLITE3_TEXT);
    $stmt->bindValue(':role', $role, SQLITE3_TEXT);
    return $stmt->execute() !== false;
}

function has_any_users(): bool
{
    $db = get_db();
    return (int) $db->querySingle('SELECT COUNT(*) FROM users') > 0;
}

function generate_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token(string $token): bool
{
    return isset($_SESSION['csrf_token']) && $token !== '' && hash_equals($_SESSION['csrf_token'], $token);
}

/** Pure role check: 'admin' satisfies any requirement; others must match exactly. */
function role_satisfies(string $have, string $need): bool
{
    if ($have === 'admin') return true;
    return $have === $need;
}

function get_user_role(SQLite3 $db, int $id): string
{
    $stmt = $db->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    return $row ? (string)$row['role'] : '';
}

function count_users_by_role(SQLite3 $db, string $role): int
{
    $stmt = $db->prepare('SELECT COUNT(*) AS c FROM users WHERE role = :r');
    $stmt->bindValue(':r', $role, SQLITE3_TEXT);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    return (int)($row['c'] ?? 0);
}

function count_enabled_admins(SQLite3 $db, int $excludeId = 0): int
{
    $stmt = $db->prepare("SELECT COUNT(*) AS c FROM users WHERE role = 'admin' AND disabled = 0 AND id != :id");
    $stmt->bindValue(':id', $excludeId, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    return (int)($row['c'] ?? 0);
}

/** Legacy role guards (kept for old callers). Prefer require_permission(). */
function require_role(string $role): void
{
    if (!role_satisfies(get_current_user_role(), $role)) {
        header('Location: /index.php');
        exit;
    }
}

function require_role_api(string $role): void
{
    if (!role_satisfies(get_current_user_role(), $role)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Forbidden: requires ' . $role . ' role.']);
        exit;
    }
}

// ── Login throttling ─────────────────────────────────────────────────────────

function login_throttle_remaining(string $username, string $ip): int
{
    try {
        $db = get_db();
        $window = (int)auth_cfg('login_lock_seconds', 900);
        $maxUser = (int)auth_cfg('login_max_attempts', 5);
        $maxIp = (int)auth_cfg('login_max_attempts_ip', 12);
        $since = gmdate('Y-m-d H:i:s', time() - $window);

        $uStmt = $db->prepare('SELECT COUNT(*) AS c FROM login_attempts WHERE username = :u AND success = 0 AND attempted_at >= :since');
        $uStmt->bindValue(':u', $username, SQLITE3_TEXT);
        $uStmt->bindValue(':since', $since, SQLITE3_TEXT);
        $uCount = (int)($uStmt->execute()->fetchArray(SQLITE3_ASSOC)['c'] ?? 0);

        $iStmt = $db->prepare('SELECT COUNT(*) AS c FROM login_attempts WHERE ip = :ip AND success = 0 AND attempted_at >= :since');
        $iStmt->bindValue(':ip', $ip, SQLITE3_TEXT);
        $iStmt->bindValue(':since', $since, SQLITE3_TEXT);
        $iCount = (int)($iStmt->execute()->fetchArray(SQLITE3_ASSOC)['c'] ?? 0);

        if ($uCount >= $maxUser || $iCount >= $maxIp) {
            return $window;
        }
    } catch (Throwable $e) {
        // Fail open on logging failure but never weaken password checks.
    }
    return 0;
}

function record_login_attempt(string $username, string $ip, bool $success): void
{
    try {
        $db = get_db();
        $stmt = $db->prepare('INSERT INTO login_attempts (username, ip, success) VALUES (:u, :ip, :s)');
        $stmt->bindValue(':u', $username, SQLITE3_TEXT);
        $stmt->bindValue(':ip', $ip, SQLITE3_TEXT);
        $stmt->bindValue(':s', $success ? 1 : 0, SQLITE3_INTEGER);
        $stmt->execute();
        if (random_int(1, 50) === 1) {
            $db->exec("DELETE FROM login_attempts WHERE attempted_at < '" . gmdate('Y-m-d H:i:s', time() - 86400) . "'");
        }
    } catch (Throwable $e) {
    }
}

// ── Two-step login ───────────────────────────────────────────────────────────

/**
 * Check username and password. Does NOT log the user in unless 2FA is
 * disabled by policy and never enrolled.
 * Returns ['status' => invalid|throttled|mfa|setup|ok, 'error' => string].
 */
function attempt_login(string $username, string $password): array
{
    $ip = auth_client_ip();
    $wait = login_throttle_remaining($username, $ip);
    if ($wait > 0) {
        ncc_log('WARN', 'auth', 'Login throttled', ['username' => $username, 'ip' => $ip]);
        return ['status' => 'throttled', 'error' => 'Too many sign-in attempts. Wait a few minutes and try again.'];
    }

    $db = get_db();
    $stmt = $db->prepare(
        'SELECT id, username, password_hash, role, disabled, totp_enabled, totp_secret_encrypted
         FROM users WHERE username = :username LIMIT 1'
    );
    $stmt->bindValue(':username', $username, SQLITE3_TEXT);
    $user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

    // Constant-ish timing even when the user does not exist.
    $dummy = '$2y$12$abcdefghijklmnopqrstuuJ0mQeQ0f0cV2zF6l8W5Q0qYy1vG6eS'; // bcrypt-shaped dummy
    $verified = password_verify($password, $user ? $user['password_hash'] : $dummy);

    if (!$user || !$verified || (int)$user['disabled'] === 1) {
        record_login_attempt($username, $ip, false);
        ncc_log('WARN', 'auth', 'Login failed', ['username' => $username, 'ip' => $ip]);
        return ['status' => 'invalid', 'error' => 'Invalid username or password.'];
    }

    record_login_attempt($username, $ip, true);

    // Pending session state; no authenticated flags yet.
    auth_clear_session();
    session_regenerate_id(true);
    $_SESSION['pending_2fa_user_id'] = (int)$user['id'];
    $_SESSION['pending_2fa_started'] = time();
    $_SESSION['pending_2fa_setup'] = ((int)$user['totp_enabled'] === 0) ? 1 : 0;

    if ((int)$user['totp_enabled'] === 1) {
        return ['status' => 'mfa', 'error' => ''];
    }

    $require2fa = auth_cfg('require_2fa', true) !== false;
    if ($require2fa) {
        return ['status' => 'setup', 'error' => ''];
    }

    // 2FA policy disabled: complete login directly (legacy installs only).
    unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_started'], $_SESSION['pending_2fa_setup']);
    complete_login($user);
    return ['status' => 'ok', 'error' => ''];
}

/** Create the authenticated session and server-side session row. */
function complete_login(array $user): void
{
    session_regenerate_id(true);
    auth_clear_session();
    unset(
        $_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_started'],
        $_SESSION['pending_2fa_setup'], $_SESSION['pending_totp_secret']
    );

    $token = bin2hex(random_bytes(32));
    $lifetime = (int)auth_cfg('session_lifetime', 28800);
    $db = get_db();
    $stmt = $db->prepare(
        'INSERT INTO user_sessions (user_id, token_hash, ip, user_agent, expires_at)
         VALUES (:uid, :h, :ip, :ua, :exp)'
    );
    $stmt->bindValue(':uid', (int)$user['id'], SQLITE3_INTEGER);
    $stmt->bindValue(':h', hash('sha256', $token), SQLITE3_TEXT);
    $stmt->bindValue(':ip', auth_client_ip(), SQLITE3_TEXT);
    $stmt->bindValue(':ua', substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), SQLITE3_TEXT);
    $stmt->bindValue(':exp', gmdate('Y-m-d H:i:s', time() + $lifetime), SQLITE3_TEXT);
    $stmt->execute();

    $upd = $db->prepare('UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id');
    $upd->bindValue(':id', (int)$user['id'], SQLITE3_INTEGER);
    $upd->execute();

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['username'] = (string)$user['username'];
    $_SESSION['role'] = (string)($user['role'] ?? 'viewer');
    $_SESSION['mfa_ok'] = true;
    $_SESSION['session_token'] = $token;

    ncc_log('INFO', 'auth', 'Login successful', ['user' => $user['username'], 'ip' => auth_client_ip()]);
}

/** Return the user row for a pending password-verified login, or null if expired. */
function auth_pending_user(): ?array
{
    $id = (int)($_SESSION['pending_2fa_user_id'] ?? 0);
    $started = (int)($_SESSION['pending_2fa_started'] ?? 0);
    if ($id <= 0 || $started <= 0 || (time() - $started) > 600) {
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_started'], $_SESSION['pending_2fa_setup']);
        return null;
    }
    $db = get_db();
    $stmt = $db->prepare(
        'SELECT id, username, role, disabled, totp_enabled, totp_secret_encrypted, totp_recovery_hashes, totp_last_step
         FROM users WHERE id = :id LIMIT 1'
    );
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$row || (int)$row['disabled'] === 1) {
        return null;
    }
    return $row;
}

/** Verify a TOTP code (or recovery code) for the pending user and finish login. */
function auth_verify_mfa(string $code): array
{
    $user = auth_pending_user();
    if (!$user) {
        return ['ok' => false, 'error' => 'Sign-in expired. Start again.'];
    }
    if ((int)$user['totp_enabled'] !== 1) {
        return ['ok' => false, 'error' => 'Two-factor authentication is not set up yet.'];
    }
    if (login_throttle_remaining($user['username'], auth_client_ip()) > 0) {
        return ['ok' => false, 'error' => 'Too many attempts. Wait a few minutes and try again.'];
    }
    $code = trim($code);
    $secretEnc = (string)$user['totp_secret_encrypted'];
    $secret = $secretEnc !== '' ? decrypt_value($secretEnc) : '';
    if ($secret !== '') {
        $res = totp_verify($secret, $code, (int)$user['totp_last_step']);
        if ($res['ok']) {
            $db = get_db();
            $upd = $db->prepare('UPDATE users SET totp_last_step = :s WHERE id = :id');
            $upd->bindValue(':s', (int)$res['step'], SQLITE3_INTEGER);
            $upd->bindValue(':id', (int)$user['id'], SQLITE3_INTEGER);
            $upd->execute();
            complete_login($user);
            return ['ok' => true, 'error' => ''];
        }
    }
    // Try a recovery code (accept codes with or without dashes).
    $hashes = json_decode((string)$user['totp_recovery_hashes'], true);
    if (!is_array($hashes)) {
        $hashes = [];
    }
    [$ok, $remaining] = totp_consume_recovery($code, $hashes);
    if ($ok) {
        $db = get_db();
        $upd = $db->prepare('UPDATE users SET totp_recovery_hashes = :h WHERE id = :id');
        $upd->bindValue(':h', json_encode($remaining), SQLITE3_TEXT);
        $upd->bindValue(':id', (int)$user['id'], SQLITE3_INTEGER);
        $upd->execute();
        ncc_log('WARN', 'auth', 'Recovery code used', ['user' => $user['username'], 'ip' => auth_client_ip()]);
        complete_login($user);
        return ['ok' => true, 'error' => '', 'recovery_used' => true];
    }
    record_login_attempt($user['username'], auth_client_ip(), false);
    ncc_log('WARN', 'auth', 'MFA code rejected', ['user' => $user['username'], 'ip' => auth_client_ip()]);
    return ['ok' => false, 'error' => 'Invalid or expired code.'];
}

/** Return the pending TOTP secret, creating one on first call. */
function auth_pending_totp_secret(): string
{
    if (empty($_SESSION['pending_totp_secret'])) {
        $_SESSION['pending_totp_secret'] = totp_generate_secret();
    }
    return (string)$_SESSION['pending_totp_secret'];
}

/** Verify the first code, enable TOTP, and finish login. Returns recovery codes on success. */
function auth_complete_totp_enrollment(string $code): array
{
    $user = auth_pending_user();
    if (!$user) {
        return ['ok' => false, 'error' => 'Sign-in expired. Start again.'];
    }
    if (login_throttle_remaining($user['username'], auth_client_ip()) > 0) {
        return ['ok' => false, 'error' => 'Too many attempts. Wait a few minutes and try again.'];
    }
    $secret = (string)($_SESSION['pending_totp_secret'] ?? '');
    if ($secret === '') {
        return ['ok' => false, 'error' => 'No setup in progress.'];
    }
    $res = totp_verify($secret, $code, 0, 1);
    if (!$res['ok']) {
        record_login_attempt($user['username'], auth_client_ip(), false);
        return ['ok' => false, 'error' => 'That code did not match. Check the time on your phone and try again.'];
    }
    $recovery = totp_generate_recovery_codes(8);
    $db = get_db();
    $upd = $db->prepare(
        'UPDATE users SET totp_secret_encrypted = :sec, totp_enabled = 1,
         totp_recovery_hashes = :rec, totp_last_step = :step WHERE id = :id'
    );
    $upd->bindValue(':sec', encrypt_value($secret), SQLITE3_TEXT);
    $upd->bindValue(':rec', json_encode($recovery['hashes']), SQLITE3_TEXT);
    $upd->bindValue(':step', (int)$res['step'], SQLITE3_INTEGER);
    $upd->bindValue(':id', (int)$user['id'], SQLITE3_INTEGER);
    $upd->execute();
    unset($_SESSION['pending_totp_secret']);
    $_SESSION['flash_recovery_codes'] = $recovery['plain'];
    ncc_log('INFO', 'auth', 'TOTP enrolled', ['user' => $user['username'], 'ip' => auth_client_ip()]);
    complete_login($user);
    return ['ok' => true, 'error' => ''];
}

// ── Authenticator re-enrolment (signed-in users) ────────────────────────────

/** Lifetime in seconds of a pending authenticator re-enrolment. */
function auth_totp_reenroll_ttl(): int
{
    return 600;
}

/** Start a pending authenticator re-enrolment for a signed-in user. */
function auth_totp_reenroll_start(int $userId, string $secret, ?int $now = null): void
{
    $_SESSION['totp_reenroll'] = [
        'user_id' => $userId,
        'secret'  => $secret,
        'started' => $now ?? time(),
    ];
}

/**
 * Return the pending re-enrolment secret for $userId, or null.
 * Expired/malformed entries are discarded; another user's entry is left alone.
 */
function auth_totp_reenroll_pending(int $userId, ?int $now = null): ?string
{
    $pending = $_SESSION['totp_reenroll'] ?? null;
    if (!is_array($pending)) {
        return null;
    }
    $secret = (string)($pending['secret'] ?? '');
    $owner = (int)($pending['user_id'] ?? 0);
    $started = (int)($pending['started'] ?? 0);
    if ($secret === '' || $started <= 0) {
        unset($_SESSION['totp_reenroll']);
        return null;
    }
    $now = $now ?? time();
    if (($now - $started) > auth_totp_reenroll_ttl()) {
        unset($_SESSION['totp_reenroll']);
        return null;
    }
    return $owner === $userId ? $secret : null;
}

/** Discard any pending re-enrolment. */
function auth_totp_reenroll_clear(): void
{
    unset($_SESSION['totp_reenroll']);
}

/** Revoke a user's sessions (optionally except the current session). */
function auth_revoke_user_sessions(SQLite3 $db, int $userId, bool $keepCurrent = false): void
{
    if ($keepCurrent && !empty($_SESSION['session_token'])) {
        $stmt = $db->prepare(
            'UPDATE user_sessions SET revoked_at = CURRENT_TIMESTAMP
             WHERE user_id = :uid AND revoked_at IS NULL AND token_hash != :h'
        );
        $stmt->bindValue(':h', hash('sha256', (string)$_SESSION['session_token']), SQLITE3_TEXT);
    } else {
        $stmt = $db->prepare(
            'UPDATE user_sessions SET revoked_at = CURRENT_TIMESTAMP
             WHERE user_id = :uid AND revoked_at IS NULL'
        );
    }
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $stmt->execute();

    $exceptSid = ($keepCurrent && !empty($_SESSION['session_token']))
        ? hash('sha256', (string)$_SESSION['session_token'])
        : '';
    try {
        require_once __DIR__ . '/scripts_helpers.php';
        scripts_collab_revoke_user($userId, $exceptSid);
    } catch (Throwable $e) {
        // Collaboration service is optional; revocation of DB sessions still applies.
    }
}

/** Revoke the current session row and destroy the PHP session. */
function logout_session(): void
{
    $userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $sid = !empty($_SESSION['session_token']) ? hash('sha256', (string)$_SESSION['session_token']) : '';
    if (!empty($_SESSION['session_token'])) {
        try {
            $db = get_db();
            $stmt = $db->prepare('UPDATE user_sessions SET revoked_at = CURRENT_TIMESTAMP WHERE token_hash = :h');
            $stmt->bindValue(':h', hash('sha256', (string)$_SESSION['session_token']), SQLITE3_TEXT);
            $stmt->execute();
        } catch (Throwable $e) {
        }
    }
    if ($userId > 0) {
        try {
            require_once __DIR__ . '/scripts_helpers.php';
            scripts_collab_revoke_user($userId, '', $sid);
        } catch (Throwable $e) {
        }
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            setcookie(session_name(), '', auth_session_cookie_delete_options());
        }
        session_destroy();
    }
}
