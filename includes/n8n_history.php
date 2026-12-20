<?php
/**
 * Redacted n8n configuration change history.
 *
 * Raw secret values are never stored: secret keys are replaced with "***"
 * before the before/after maps are written to n8n_config_history.
 */

require_once __DIR__ . '/n8n_catalog.php';

function n8n_history_db(?SQLite3 $db = null): SQLite3
{
    if ($db !== null) {
        return $db;
    }
    if (isset($GLOBALS['__ncc_test_db']) && $GLOBALS['__ncc_test_db'] instanceof SQLite3) {
        return $GLOBALS['__ncc_test_db'];
    }
    if (!function_exists('get_db')) {
        require_once __DIR__ . '/db.php';
    }
    return get_db();
}

function n8n_history_is_secret(string $key): bool
{
    $entry = n8n_catalog_entry($key);
    if ($entry !== null && !empty($entry['secret'])) {
        return true;
    }
    return preg_match('/(_PASS|_TOKEN|_KEY|_SECRET)$/', $key) === 1;
}

/**
 * Compare two setting maps. Returns [{key, old, new, secret}] for changed
 * keys only; secret values are always replaced with "***".
 */
function n8n_history_diff(array $before, array $after, array $secretKeys = []): array
{
    $keys = [];
    foreach (array_keys($before) as $k) {
        $keys[] = (string)$k;
    }
    foreach (array_keys($after) as $k) {
        $k = (string)$k;
        if (!in_array($k, $keys, true)) {
            $keys[] = $k;
        }
    }
    $out = [];
    foreach ($keys as $key) {
        $hasOld = array_key_exists($key, $before);
        $hasNew = array_key_exists($key, $after);
        $old = $hasOld ? $before[$key] : '';
        $new = $hasNew ? $after[$key] : '';
        if (is_array($old) || is_object($old)) {
            $old = json_encode($old);
        }
        if (is_array($new) || is_object($new)) {
            $new = json_encode($new);
        }
        $old = (string)($old ?? '');
        $new = (string)($new ?? '');
        $secret = in_array($key, $secretKeys, true) || n8n_history_is_secret($key);
        if ($old === $new) {
            // Callers may pass an already-redacted secret on both sides to show
            // that a secret changed without exposing either value.
            if (!($secret && $old === '***' && $new === '***' && $hasOld && $hasNew)) {
                continue;
            }
        }
        if ($secret) {
            $old = '***';
            $new = '***';
        }
        $out[] = ['key' => $key, 'old' => $old, 'new' => $new, 'secret' => $secret];
    }
    return $out;
}

function n8n_history_record(
    string $action,
    array $before,
    array $after,
    string $result,
    string $message = '',
    int $revertOf = 0,
    array $secretKeys = [],
    ?SQLite3 $db = null
): int {
    $db = n8n_history_db($db);
    $diff = n8n_history_diff($before, $after, $secretKeys);
    $beforeMasked = [];
    $afterMasked = [];
    $keys = [];
    foreach ($diff as $item) {
        $keys[] = $item['key'];
        $beforeMasked[$item['key']] = $item['old'];
        $afterMasked[$item['key']] = $item['new'];
    }
    $actorId = function_exists('get_current_user_id') ? (int)get_current_user_id() : 0;
    $actorName = function_exists('get_current_user_name') ? (string)get_current_user_name() : '';
    $stmt = $db->prepare(
        'INSERT INTO n8n_config_history
           (actor_id, actor_name, action, changed_keys, before_json, after_json, result, message, revert_of)
         VALUES (:actor_id, :actor_name, :action, :changed_keys, :before_json, :after_json, :result, :message, :revert_of)'
    );
    $stmt->bindValue(':actor_id', $actorId, SQLITE3_INTEGER);
    $stmt->bindValue(':actor_name', substr($actorName, 0, 128), SQLITE3_TEXT);
    $stmt->bindValue(':action', substr($action, 0, 64), SQLITE3_TEXT);
    $stmt->bindValue(':changed_keys', json_encode($keys) ?: '[]', SQLITE3_TEXT);
    $stmt->bindValue(':before_json', json_encode($beforeMasked) ?: '{}', SQLITE3_TEXT);
    $stmt->bindValue(':after_json', json_encode($afterMasked) ?: '{}', SQLITE3_TEXT);
    $stmt->bindValue(':result', substr($result, 0, 32), SQLITE3_TEXT);
    $stmt->bindValue(':message', substr($message, 0, 500), SQLITE3_TEXT);
    $stmt->bindValue(':revert_of', max(0, $revertOf), SQLITE3_INTEGER);
    $stmt->execute();
    $id = (int)$db->lastInsertRowID();
    // Retain at most 200 rows.
    $db->exec('DELETE FROM n8n_config_history WHERE id NOT IN (SELECT id FROM n8n_config_history ORDER BY id DESC LIMIT 200)');
    return $id;
}

function n8n_history_list(int $limit = 50, ?SQLite3 $db = null): array
{
    $limit = max(1, min(200, $limit));
    $db = n8n_history_db($db);
    $stmt = $db->prepare(
        'SELECT id, ts, actor_id, actor_name, action, changed_keys, before_json, after_json, result, message, revert_of
         FROM n8n_config_history ORDER BY id DESC LIMIT :limit'
    );
    $stmt->bindValue(':limit', $limit, SQLITE3_INTEGER);
    $res = $stmt->execute();
    $out = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $row['id'] = (int)$row['id'];
        $row['actor_id'] = (int)$row['actor_id'];
        $row['revert_of'] = (int)$row['revert_of'];
        $out[] = $row;
    }
    return $out;
}

function n8n_history_get(int $id, ?SQLite3 $db = null): ?array
{
    if ($id <= 0) {
        return null;
    }
    $db = n8n_history_db($db);
    $stmt = $db->prepare(
        'SELECT id, ts, actor_id, actor_name, action, changed_keys, before_json, after_json, result, message, revert_of
         FROM n8n_config_history WHERE id = :id LIMIT 1'
    );
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    return $row ?: null;
}

/**
 * Settings payload to restore the "before" values of a history row. Masked
 * secret placeholders ("***") are skipped because the original secret cannot
 * be recovered from history. Catalog re-validation rejects locked keys.
 */
function n8n_history_revert_payload(array $row, array $current): array
{
    $raw = (string)($row['before_json'] ?? '{}');
    $before = json_decode($raw, true);
    if (!is_array($before) || !$before) {
        throw new InvalidArgumentException('This change has no previous values to restore.');
    }
    $payload = [];
    foreach ($before as $key => $value) {
        $key = (string)$key;
        if (!is_string($value) && !is_numeric($value)) {
            continue;
        }
        $value = (string)$value;
        if ($value === '***' || n8n_history_is_secret($key)) {
            continue; // secrets are never recoverable from history
        }
        $payload[$key] = $value;
    }
    if (!$payload) {
        throw new InvalidArgumentException('This change only touched secret values, which must be re-entered manually.');
    }
    return n8n_validate_settings($payload, 'dangerous');
}

/** Convert the helper's masked `changed` list into before/after maps. */
function n8n_history_changes_maps(array $changed): array
{
    $before = [];
    $after = [];
    foreach ($changed as $change) {
        if (!is_array($change)) {
            continue;
        }
        $key = (string)($change['key'] ?? '');
        if ($key === '') {
            continue;
        }
        $before[$key] = (string)($change['old'] ?? '');
        $after[$key] = (string)($change['new'] ?? '');
    }
    return [$before, $after];
}

/** Record a successful helper apply from its masked `changed` list. */
function n8n_history_record_apply(string $action, array $result, string $message = '', int $revertOf = 0): int
{
    [$before, $after] = n8n_history_changes_maps(is_array($result['changed'] ?? null) ? $result['changed'] : []);
    return n8n_history_record($action, $before, $after, 'ok', $message, $revertOf);
}
