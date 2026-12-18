<?php
/**
 * Small key/value settings store (app_settings) and audit logging.
 */

function setting_get(string $key, string $default = ''): string
{
    if (!isset($GLOBALS['__ncc_settings_cache'])) {
        $GLOBALS['__ncc_settings_cache'] = [];
    }
    $cache = &$GLOBALS['__ncc_settings_cache'];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        $db = get_db();
        $stmt = $db->prepare('SELECT value FROM app_settings WHERE key = :k LIMIT 1');
        $stmt->bindValue(':k', $key, SQLITE3_TEXT);
        $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
        $val = $row ? (string)$row['value'] : $default;
    } catch (Throwable $e) {
        $val = $default;
    }
    $cache[$key] = $val;
    return $val;
}

function setting_set(string $key, string $value): void
{
    $db = get_db();
    $stmt = $db->prepare(
        'INSERT INTO app_settings (key, value, updated_at) VALUES (:k, :v, CURRENT_TIMESTAMP)
         ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = CURRENT_TIMESTAMP'
    );
    $stmt->bindValue(':k', $key, SQLITE3_TEXT);
    $stmt->bindValue(':v', $value, SQLITE3_TEXT);
    $stmt->execute();
    unset($GLOBALS['__ncc_settings_cache'][$key]);
}

/** Clear the per-request settings cache (used after saving). */
function setting_cache_clear(): void
{
    $GLOBALS['__ncc_settings_cache'] = [];
}

/** Write one audit row and an app log line. Never store secrets in $details. */
function ncc_audit(string $action, string $target = '', array $details = []): void
{
    try {
        $db = get_db();
        $uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
        $uname = isset($_SESSION['username']) ? (string)$_SESSION['username'] : 'system';
        $stmt = $db->prepare(
            'INSERT INTO audit_log (user_id, username, action, target, details, ip)
             VALUES (:uid, :u, :a, :t, :d, :ip)'
        );
        $stmt->bindValue(':uid', $uid, $uid === null ? SQLITE3_NULL : SQLITE3_INTEGER);
        $stmt->bindValue(':u', $uname, SQLITE3_TEXT);
        $stmt->bindValue(':a', $action, SQLITE3_TEXT);
        $stmt->bindValue(':t', $target, SQLITE3_TEXT);
        $stmt->bindValue(':d', $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '', SQLITE3_TEXT);
        $stmt->bindValue(':ip', function_exists('auth_client_ip') ? auth_client_ip() : '', SQLITE3_TEXT);
        $stmt->execute();
    } catch (Throwable $e) {
        // Audit must never break a request. The app log below still records it.
    }
    ncc_log('INFO', 'audit', $action, array_merge(['target' => $target], $details));
}
