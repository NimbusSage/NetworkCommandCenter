<?php
/**
 * User, account security and role-permission API.
 *
 * All POST requests require the session CSRF token.
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
}

$_raw_input = file_get_contents('php://input');
$_json_body = json_decode($_raw_input, true) ?? [];
$action = $_GET['action'] ?? ($_json_body['action'] ?? '');
$write_actions = [
    'update_profile', 'regenerate_recovery', 'revoke_other_sessions',
    'admin_create_user', 'admin_update_user', 'admin_delete_user',
    'admin_revoke_sessions', 'update_role_permissions',
];
if (in_array($action, $write_actions, true)) {
    api_require_method('POST');
}
$db = get_db();

function user_api_fail(int $code, string $msg): void
{
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit;
}

function user_api_row(SQLite3 $db, int $id): ?array
{
    $stmt = $db->prepare(
        'SELECT id, username, role, disabled, totp_enabled, must_change_password, last_login_at, created_at
         FROM users WHERE id = :id LIMIT 1'
    );
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    return $row ?: null;
}

try {
    switch ($action) {

        case 'get_profile': {
            $uid = get_current_user_id();
            $row = user_api_row($db, $uid);
            if (!$row) user_api_fail(404, 'User not found.');
            $stmt = $db->prepare('SELECT totp_recovery_hashes FROM users WHERE id = :id');
            $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
            $rec = json_decode((string)($stmt->execute()->fetchArray(SQLITE3_ASSOC)['totp_recovery_hashes'] ?? ''), true);
            $roles = ncc_roles();
            echo json_encode([
                'username' => $row['username'],
                'role' => $row['role'],
                'role_label' => $roles[$row['role']] ?? $row['role'],
                'totp_enabled' => (bool)$row['totp_enabled'],
                'recovery_codes_left' => is_array($rec) ? count($rec) : 0,
                'last_login_at' => $row['last_login_at'],
            ]);
            break;
        }

        case 'update_profile': {
            $input = $_json_body;
            $current_pw = (string)($input['current_password'] ?? '');
            $new_username = isset($input['new_username']) ? trim((string)$input['new_username']) : null;
            $new_password = isset($input['new_password']) ? (string)$input['new_password'] : null;

            if ($current_pw === '') user_api_fail(400, 'Current password is required.');
            if ($new_username === null && $new_password === null) {
                user_api_fail(400, 'Provide a new username or password.');
            }
            if ($new_username === '') $new_username = null;

            $uid = get_current_user_id();
            $row = user_api_row($db, $uid);
            if (!$row) user_api_fail(404, 'User not found.');

            $stmt = $db->prepare('SELECT password_hash FROM users WHERE id = :id');
            $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
            $hash = (string)($stmt->execute()->fetchArray(SQLITE3_ASSOC)['password_hash'] ?? '');
            if (!password_verify($current_pw, $hash)) {
                http_response_code(403);
                echo json_encode(['error' => 'Current password is incorrect.']);
                exit;
            }

            $final_username = $row['username'];
            $final_hash = $hash;
            if ($new_username !== null && $new_username !== $row['username']) {
                $prob = auth_username_problem($new_username);
                if ($prob) user_api_fail(400, $prob);
                $chk = $db->prepare('SELECT id FROM users WHERE username = :u AND id != :id LIMIT 1');
                $chk->bindValue(':u', $new_username, SQLITE3_TEXT);
                $chk->bindValue(':id', $uid, SQLITE3_INTEGER);
                if ($chk->execute()->fetchArray()) user_api_fail(409, 'That username is already taken.');
                $final_username = $new_username;
            }
            if ($new_password !== null) {
                $prob = auth_password_problem($new_password);
                if ($prob) user_api_fail(400, $prob);
                if ($new_password === $current_pw) user_api_fail(400, 'Choose a password that is different from the current one.');
                $final_hash = password_hash($new_password, PASSWORD_BCRYPT, ['cost' => 12]);
            }

            $upd = $db->prepare('UPDATE users SET username = :u, password_hash = :h WHERE id = :id');
            $upd->bindValue(':u', $final_username, SQLITE3_TEXT);
            $upd->bindValue(':h', $final_hash, SQLITE3_TEXT);
            $upd->bindValue(':id', $uid, SQLITE3_INTEGER);
            $upd->execute();
            $_SESSION['username'] = $final_username;

            if ($new_password !== null) {
                auth_revoke_user_sessions($db, $uid, true);
            }

            ncc_audit('user.profile_updated', $final_username, [
                'username_changed' => $final_username !== $row['username'],
                'password_changed' => $new_password !== null,
            ]);
            echo json_encode(['ok' => true, 'username' => $final_username]);
            break;
        }

        case 'regenerate_recovery': {
            $current_pw = (string)($_json_body['current_password'] ?? '');
            if ($current_pw === '') user_api_fail(400, 'Current password is required.');
            $uid = get_current_user_id();
            $stmt = $db->prepare('SELECT username, password_hash, totp_enabled FROM users WHERE id = :id');
            $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
            $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
            if (!$row || !password_verify($current_pw, $row['password_hash'])) {
                user_api_fail(403, 'Current password is incorrect.');
            }
            if ((int)$row['totp_enabled'] !== 1) user_api_fail(400, 'Two-factor authentication is not enabled.');
            $recovery = totp_generate_recovery_codes(8);
            $upd = $db->prepare('UPDATE users SET totp_recovery_hashes = :h WHERE id = :id');
            $upd->bindValue(':h', json_encode($recovery['hashes']), SQLITE3_TEXT);
            $upd->bindValue(':id', $uid, SQLITE3_INTEGER);
            $upd->execute();
            ncc_audit('user.recovery_regenerated', $row['username']);
            echo json_encode(['ok' => true, 'codes' => $recovery['plain']]);
            break;
        }

        case 'revoke_other_sessions': {
            $current_pw = (string)($_json_body['current_password'] ?? '');
            $uid = get_current_user_id();
            $stmt = $db->prepare('SELECT username, password_hash FROM users WHERE id = :id');
            $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
            $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
            if (!$row || !password_verify($current_pw, $row['password_hash'])) {
                user_api_fail(403, 'Current password is incorrect.');
            }
            auth_revoke_user_sessions($db, $uid, true);
            ncc_audit('user.sessions_revoked', $row['username']);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'list_users': {
            require_permission_api('users.manage');
            $rows = [];
            $res = $db->query(
                "SELECT u.id, u.username, u.role, u.disabled, u.totp_enabled, u.must_change_password,
                        u.last_login_at, u.created_at,
                        (SELECT COUNT(*) FROM user_sessions s
                         WHERE s.user_id = u.id AND s.revoked_at IS NULL
                           AND s.expires_at > CURRENT_TIMESTAMP) AS active_sessions
                 FROM users u ORDER BY u.username COLLATE NOCASE"
            );
            while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
                foreach (['id', 'disabled', 'totp_enabled', 'must_change_password', 'active_sessions'] as $intKey) {
                    $r[$intKey] = (int)$r[$intKey];
                }
                $rows[] = $r;
            }
            echo json_encode(['users' => $rows, 'roles' => ncc_roles()]);
            break;
        }

        case 'admin_create_user': {
            require_permission_api('users.manage');
            $u = trim((string)($_json_body['username'] ?? ''));
            $pw = (string)($_json_body['password'] ?? '');
            $role = (string)($_json_body['role'] ?? 'viewer');
            $prob = auth_username_problem($u);
            if ($prob) user_api_fail(400, $prob);
            if (!ncc_role_valid($role)) user_api_fail(400, 'Choose a valid role.');
            $prob = auth_password_problem($pw);
            if ($prob) user_api_fail(400, $prob);
            $chk = $db->prepare('SELECT id FROM users WHERE username = :u LIMIT 1');
            $chk->bindValue(':u', $u, SQLITE3_TEXT);
            if ($chk->execute()->fetchArray()) user_api_fail(409, 'That username is already taken.');
            if (!create_user($u, $pw, $role)) user_api_fail(500, 'Could not create the user.');
            ncc_audit('user.created', $u, ['role' => $role]);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'admin_update_user': {
            require_permission_api('users.manage');
            $id = (int)($_json_body['id'] ?? 0);
            $target = user_api_row($db, $id);
            if (!$target) user_api_fail(404, 'User not found.');
            $selfId = get_current_user_id();

            $newRole = isset($_json_body['role']) ? (string)$_json_body['role'] : $target['role'];
            if (!ncc_role_valid($newRole)) user_api_fail(400, 'Choose a valid role.');
            $newDisabled = isset($_json_body['disabled']) ? ((int)$_json_body['disabled'] ? 1 : 0) : (int)$target['disabled'];
            $password = isset($_json_body['password']) && $_json_body['password'] !== null && $_json_body['password'] !== ''
                ? (string)$_json_body['password'] : null;
            $reset2fa = !empty($_json_body['reset_2fa']);

            if ($target['username'] === $_SESSION['username'] && ($newRole !== 'admin' || $newDisabled)) {
                user_api_fail(400, 'You cannot demote or disable your own account.');
            }
            $losingAdmin = $target['role'] === 'admin' && ($newRole !== 'admin' || $newDisabled);
            if ($losingAdmin && count_enabled_admins($db, $id) === 0) {
                user_api_fail(400, 'At least one enabled administrator must remain.');
            }
            if ($password !== null) {
                $prob = auth_password_problem($password);
                if ($prob) user_api_fail(400, $prob);
            }

            $sets = ['role = :role', 'disabled = :disabled'];
            if ($password !== null) $sets[] = 'password_hash = :hash';
            if ($reset2fa) {
                $sets[] = "totp_enabled = 0";
                $sets[] = "totp_secret_encrypted = ''";
                $sets[] = "totp_recovery_hashes = ''";
                $sets[] = 'totp_last_step = 0';
            }
            $upd = $db->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = :id');
            $upd->bindValue(':role', $newRole, SQLITE3_TEXT);
            $upd->bindValue(':disabled', $newDisabled, SQLITE3_INTEGER);
            $upd->bindValue(':id', $id, SQLITE3_INTEGER);
            if ($password !== null) {
                $upd->bindValue(':hash', password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), SQLITE3_TEXT);
            }
            $upd->execute();

            if ($newDisabled || $password !== null || $reset2fa) {
                auth_revoke_user_sessions($db, $id);
            }
            ncc_audit('user.updated', $target['username'], [
                'role' => $newRole,
                'disabled' => $newDisabled,
                'password_reset' => $password !== null,
                'totp_reset' => $reset2fa,
            ]);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'admin_delete_user': {
            require_permission_api('users.manage');
            $id = (int)($_json_body['id'] ?? 0);
            $target = user_api_row($db, $id);
            if (!$target) user_api_fail(404, 'User not found.');
            if ($id === get_current_user_id()) user_api_fail(400, 'You cannot delete your own account.');
            if ($target['role'] === 'admin' && count_enabled_admins($db, $id) === 0) {
                user_api_fail(400, 'At least one enabled administrator must remain.');
            }
            $stmt = $db->prepare('DELETE FROM users WHERE id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();
            ncc_audit('user.deleted', $target['username'], ['role' => $target['role']]);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'admin_revoke_sessions': {
            require_permission_api('users.manage');
            $id = (int)($_json_body['id'] ?? 0);
            $target = user_api_row($db, $id);
            if (!$target) user_api_fail(404, 'User not found.');
            auth_revoke_user_sessions($db, $id, $id === get_current_user_id());
            ncc_audit('user.sessions_revoked', $target['username']);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'get_roles': {
            require_permission_api('users.manage');
            $matrix = [];
            foreach (array_keys(ncc_roles()) as $role) {
                $matrix[$role] = get_role_permissions($db, $role);
            }
            echo json_encode([
                'roles' => ncc_roles(),
                'permissions' => ncc_permissions(),
                'matrix' => $matrix,
            ]);
            break;
        }

        case 'update_role_permissions': {
            require_permission_api('users.manage');
            $role = (string)($_json_body['role'] ?? '');
            if (!in_array($role, ['tech', 'viewer'], true)) {
                user_api_fail(400, 'Only the tech and viewer roles can be edited.');
            }
            $perms = $_json_body['permissions'] ?? [];
            if (!is_array($perms)) $perms = [];
            save_role_permissions($db, $role, $perms);
            ncc_audit('role.permissions_updated', $role, ['permissions' => array_values(array_intersect($perms, array_keys(ncc_permissions())))]);
            echo json_encode(['ok' => true]);
            break;
        }

        default:
            user_api_fail(400, 'Unknown action.');
    }
} catch (InvalidArgumentException $e) {
    user_api_fail(400, $e->getMessage());
} catch (Throwable $e) {
    api_log_exception($e, 'user');
    user_api_fail(500, 'Request failed.');
}
