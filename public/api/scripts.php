<?php
/**
 * Script hosting API.
 *
 * Metadata is stored in SQLite. Script content and full history live in a git
 * repository outside the web docroot. All writes are validated and audited.
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/scripts_helpers.php';
require_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
}

$raw = file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body)) $body = [];
$action = $_GET['action'] ?? ($body['action'] ?? '');
$write_actions = ['create', 'save', 'update_meta', 'set_enabled', 'delete', 'restore', 'save_settings', 'collab_token'];
if (in_array($action, $write_actions, true)) {
    api_require_method('POST');
}
$db = get_db();

function sc_fail(int $code, string $msg): void
{
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit;
}

function sc_meta(SQLite3 $db, string $name): ?array
{
    $stmt = $db->prepare('SELECT * FROM scripts WHERE name = :n LIMIT 1');
    $stmt->bindValue(':n', $name, SQLITE3_TEXT);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    return $row ?: null;
}

function sc_format_meta(array $row, ?array $editors = null): array
{
    $name = $row['name'];
    return [
        'name' => $name,
        'editors' => $editors ?? [],
        'description' => $row['description'],
        'enabled' => (int)$row['enabled'] === 1,
        'created_by' => $row['created_by'],
        'created_at' => $row['created_at'],
        'updated_by' => $row['updated_by'],
        'updated_at' => $row['updated_at'],
        'size' => scripts_file_size($name),
        'url' => scripts_public_base_url() . '/scripts/' . rawurlencode($name),
    ];
}

function sc_valid_name_or_fail(string $name): void
{
    if (!script_name_valid($name)) {
        sc_fail(400, 'Use a name like my-script.rsc (letters, numbers, dash and underscore only).');
    }
}

function sc_valid_content_or_fail(string $content): string
{
    $content = scripts_normalize_content($content);
    $prob = script_content_problem($content);
    if ($prob !== null) sc_fail(400, $prob);
    return $content;
}

try {
    switch ($action) {

        case 'list': {
            require_permission_api('scripts.view');
            $rows = [];
            $liveEditors = scripts_collab_rooms();
            $res = $db->query('SELECT * FROM scripts ORDER BY name COLLATE NOCASE');
            while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
                $rows[] = sc_format_meta($r, $liveEditors[$r['name']] ?? []);
            }
            $out = [
                'scripts' => $rows,
                'can_edit' => user_can('scripts.edit'),
                'can_publish' => user_can('scripts.publish'),
                'base_url' => scripts_public_base_url(),
            ];
            if (user_can('scripts.publish')) {
                $out['allowed_sources'] = setting_get('scripts_allowed_sources', '');
                $out['public_base_url'] = setting_get('scripts_public_base_url', '');
                $out['allowlist_configured'] = count(scripts_parse_allowlist($out['allowed_sources'])) > 0;
            }
            echo json_encode($out);
            break;
        }

        case 'get': {
            require_permission_api('scripts.edit');
            $name = (string)($body['name'] ?? $_GET['name'] ?? '');
            sc_valid_name_or_fail($name);
            $meta = sc_meta($db, $name);
            if (!$meta) sc_fail(404, 'Script not found.');
            $content = scripts_read_current($name);
            if ($content === null) sc_fail(404, 'Script file is missing from the repository.');
            echo json_encode([
                'ok' => true,
                'meta' => sc_format_meta($meta),
                'content' => $content,
                'can_edit' => user_can('scripts.edit'),
                'can_publish' => user_can('scripts.publish'),
            ]);
            break;
        }

        case 'history': {
            require_permission_api('scripts.view');
            $name = (string)($body['name'] ?? $_GET['name'] ?? '');
            sc_valid_name_or_fail($name);
            if (!sc_meta($db, $name)) sc_fail(404, 'Script not found.');
            echo json_encode(['ok' => true, 'history' => scripts_history($name, 100)]);
            break;
        }

        case 'version': {
            require_permission_api('scripts.view');
            $name = (string)($body['name'] ?? $_GET['name'] ?? '');
            $hash = (string)($body['hash'] ?? $_GET['hash'] ?? '');
            sc_valid_name_or_fail($name);
            if (!sc_meta($db, $name)) sc_fail(404, 'Script not found.');
            $content = scripts_show_version($name, $hash);
            if ($content === null) sc_fail(404, 'Version not found.');
            echo json_encode(['ok' => true, 'name' => $name, 'hash' => $hash, 'content' => $content]);
            break;
        }

        case 'collab_token': {
            require_permission_api('scripts.edit');
            $name = (string)($body['name'] ?? $_GET['name'] ?? '');
            sc_valid_name_or_fail($name);
            if (!sc_meta($db, $name)) sc_fail(404, 'Script not found.');
            // Tokens are short-lived; the editor fetches a fresh one before reconnecting.
            $sessionHash = !empty($_SESSION['session_token'])
                ? hash('sha256', (string)$_SESSION['session_token'])
                : '';
            $token = scripts_collab_token($name, get_current_user_id(), get_current_user_name(), user_can('scripts.edit'), 600, $sessionHash);
            header('Cache-Control: no-store');
            echo json_encode(['ok' => true, 'token' => $token, 'name' => $name]);
            break;
        }

        case 'create': {
            require_permission_api('scripts.edit');
            $name = trim((string)($body['name'] ?? ''));
            if ($name !== '' && strpos($name, '.') === false) $name .= '.rsc';
            sc_valid_name_or_fail($name);
            $content = sc_valid_content_or_fail((string)($body['content'] ?? ''));
            $description = trim((string)($body['description'] ?? ''));
            if (mb_strlen($description) > 300) sc_fail(400, 'Description is too long.');
            if (sc_meta($db, $name)) sc_fail(409, 'A script with that name already exists.');

            scripts_git_ensure_repo();
            $user = get_current_user_name();
            $res = scripts_git_commit_file($name, $content, $user, 'Create ' . $name, null);
            if (!$res['changed']) sc_fail(409, 'The script was not changed.');

            $stmt = $db->prepare(
                'INSERT INTO scripts (name, description, enabled, created_by, updated_by, updated_at)
                 VALUES (:n, :d, 1, :u, :u, CURRENT_TIMESTAMP)'
            );
            $stmt->bindValue(':n', $name, SQLITE3_TEXT);
            $stmt->bindValue(':d', $description, SQLITE3_TEXT);
            $stmt->bindValue(':u', $user, SQLITE3_TEXT);
            $stmt->execute();
            ncc_audit('script.created', $name, ['commit' => $res['short']]);
            echo json_encode(['ok' => true, 'name' => $name, 'commit' => $res['short']]);
            break;
        }

        case 'save': {
            require_permission_api('scripts.edit');
            $name = trim((string)($body['name'] ?? ''));
            sc_valid_name_or_fail($name);
            if (!sc_meta($db, $name)) sc_fail(404, 'Script not found.');
            $content = sc_valid_content_or_fail((string)($body['content'] ?? ''));
            $message = trim((string)($body['message'] ?? ''));
            if ($message === '') $message = 'Update ' . $name;
            if (mb_strlen($message) > 200) sc_fail(400, 'Commit message is too long.');
            $user = get_current_user_name();
            $res = scripts_git_commit_file($name, $content, $user, $message, null);
            if (!$res['changed']) {
                echo json_encode(['ok' => true, 'changed' => false, 'message' => 'No changes to save.']);
                break;
            }
            $upd = $db->prepare('UPDATE scripts SET updated_by = :u, updated_at = CURRENT_TIMESTAMP WHERE name = :n');
            $upd->bindValue(':u', $user, SQLITE3_TEXT);
            $upd->bindValue(':n', $name, SQLITE3_TEXT);
            $upd->execute();
            ncc_audit('script.saved', $name, ['commit' => $res['short']]);
            scripts_collab_notify_saved($name, $user, $res['short']);
            echo json_encode(['ok' => true, 'changed' => true, 'commit' => $res['short']]);
            break;
        }

        case 'update_meta': {
            require_permission_api('scripts.edit');
            $name = (string)($body['name'] ?? '');
            sc_valid_name_or_fail($name);
            if (!sc_meta($db, $name)) sc_fail(404, 'Script not found.');
            $description = trim((string)($body['description'] ?? ''));
            if (mb_strlen($description) > 300) sc_fail(400, 'Description is too long.');
            $upd = $db->prepare('UPDATE scripts SET description = :d, updated_by = :u, updated_at = CURRENT_TIMESTAMP WHERE name = :n');
            $upd->bindValue(':d', $description, SQLITE3_TEXT);
            $upd->bindValue(':u', get_current_user_name(), SQLITE3_TEXT);
            $upd->bindValue(':n', $name, SQLITE3_TEXT);
            $upd->execute();
            ncc_audit('script.meta_updated', $name);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'set_enabled': {
            require_permission_api('scripts.publish');
            $name = (string)($body['name'] ?? '');
            sc_valid_name_or_fail($name);
            if (!sc_meta($db, $name)) sc_fail(404, 'Script not found.');
            $enabled = !empty($body['enabled']) ? 1 : 0;
            $upd = $db->prepare('UPDATE scripts SET enabled = :e, updated_by = :u, updated_at = CURRENT_TIMESTAMP WHERE name = :n');
            $upd->bindValue(':e', $enabled, SQLITE3_INTEGER);
            $upd->bindValue(':u', get_current_user_name(), SQLITE3_TEXT);
            $upd->bindValue(':n', $name, SQLITE3_TEXT);
            $upd->execute();
            ncc_audit($enabled ? 'script.enabled' : 'script.disabled', $name);
            echo json_encode(['ok' => true, 'enabled' => $enabled === 1]);
            break;
        }

        case 'delete': {
            require_permission_api('scripts.publish');
            $name = (string)($body['name'] ?? '');
            sc_valid_name_or_fail($name);
            if (!sc_meta($db, $name)) sc_fail(404, 'Script not found.');
            $user = get_current_user_name();
            scripts_git_delete_file($name, $user, 'Delete ' . $name, null);
            $stmt = $db->prepare('DELETE FROM scripts WHERE name = :n');
            $stmt->bindValue(':n', $name, SQLITE3_TEXT);
            $stmt->execute();
            scripts_collab_invalidate($name);
            ncc_audit('script.deleted', $name);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'restore': {
            require_permission_api('scripts.publish');
            $name = (string)($body['name'] ?? '');
            $hash = (string)($body['hash'] ?? '');
            sc_valid_name_or_fail($name);
            if (!sc_meta($db, $name)) sc_fail(404, 'Script not found.');
            $content = scripts_show_version($name, $hash);
            if ($content === null) sc_fail(404, 'Version not found.');
            $content = scripts_normalize_content($content);
            $prob = script_content_problem($content);
            if ($prob !== null) sc_fail(400, 'That version cannot be restored: ' . $prob);
            $user = get_current_user_name();
            $res = scripts_git_commit_file($name, $content, $user, 'Restore ' . substr($hash, 0, 7) . ' of ' . $name, null);
            if (!$res['changed']) {
                echo json_encode(['ok' => true, 'changed' => false, 'message' => 'That version is already current.']);
                break;
            }
            $upd = $db->prepare('UPDATE scripts SET updated_by = :u, updated_at = CURRENT_TIMESTAMP WHERE name = :n');
            $upd->bindValue(':u', $user, SQLITE3_TEXT);
            $upd->bindValue(':n', $name, SQLITE3_TEXT);
            $upd->execute();
            scripts_collab_invalidate($name);
            ncc_audit('script.restored', $name, ['from' => substr($hash, 0, 7), 'commit' => $res['short']]);
            echo json_encode(['ok' => true, 'changed' => true, 'commit' => $res['short']]);
            break;
        }

        case 'save_settings': {
            require_permission_api('scripts.publish');
            $allow = (string)($body['allowed_sources'] ?? '');
            $bad = scripts_allowlist_errors($allow);
            if ($bad) {
                sc_fail(400, 'Invalid IP or CIDR: ' . implode(', ', array_slice($bad, 0, 5)));
            }
            $clean = implode("\n", scripts_parse_allowlist($allow));
            $base = trim((string)($body['public_base_url'] ?? ''));
            if ($base !== '') {
                $parts = parse_url($base);
                if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
                    sc_fail(400, 'Public base URL must be a full http:// or https:// URL.');
                }
                if ($parts['scheme'] !== 'https' && !in_array($parts['host'], ['localhost', '127.0.0.1'], true)) {
                    sc_fail(400, 'Public base URL must use https://.');
                }
                if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['path']) && $parts['path'] !== '/') {
                    sc_fail(400, 'Public base URL must be only scheme, host and optional port.');
                }
                $base = rtrim($base, '/');
            }
            setting_set('scripts_allowed_sources', $clean);
            setting_set('scripts_public_base_url', $base);
            ncc_audit('script.settings_updated', 'scripts', ['allowed_sources' => count(scripts_parse_allowlist($clean))]);
            echo json_encode(['ok' => true, 'allowed_sources' => $clean, 'public_base_url' => $base]);
            break;
        }

        case 'fetch_log': {
            require_permission_api('scripts.publish');
            $rows = [];
            $res = $db->query('SELECT script_name, ip, status, user_agent, created_at FROM script_fetch_log ORDER BY id DESC LIMIT 100');
            while ($r = $res->fetchArray(SQLITE3_ASSOC)) $rows[] = $r;
            echo json_encode(['ok' => true, 'log' => $rows]);
            break;
        }

        default:
            sc_fail(400, 'Unknown action.');
    }
} catch (InvalidArgumentException $e) {
    sc_fail(400, $e->getMessage());
} catch (Throwable $e) {
    api_log_exception($e, 'scripts');
    sc_fail(500, 'Request failed.');
}
