<?php
/**
 * Role-based permissions.
 *
 * Three fixed roles (admin, tech, viewer). The admin role always has every
 * permission. Tech and viewer permissions live in role_permissions and can be
 * changed from Admin -> Roles. Pages and APIs call require_permission() or
 * user_can() so a changed matrix takes effect on the next request.
 */

require_once __DIR__ . '/auth.php';

function ncc_roles(): array
{
    return [
        'admin'  => 'Administrator',
        'tech'   => 'Technician',
        'viewer' => 'Viewer',
    ];
}

function ncc_role_valid(string $role): bool
{
    return array_key_exists($role, ncc_roles());
}

/** All known permissions: key => [label, description]. */
function ncc_permissions(): array
{
    return [
        'tools.dashboard'    => ['Dashboard', 'View system health on the dashboard'],
        'tools.bgp'          => ['BGP Peer Collector', 'Use the BGP Peer Collector tool'],
        'tools.push'         => ['Command Pusher', 'Push commands to devices'],
        'tools.alerts'       => ['Alert Scheduler', 'Manage scheduled alerts and webhooks'],
        'tools.uisp'         => ['UISP tools', 'Use the UISP Dashboard and Site Explorer'],
        'tools.oxidized'     => ['Oxidized Configs', 'Browse and compare device configuration backups from Oxidized'],
        'scripts.view'       => ['View scripts', 'See scripts, versions and history'],
        'scripts.edit'       => ['Edit scripts', 'Create, upload and save script changes'],
        'scripts.publish'    => ['Publish scripts', 'Enable, disable, restore or delete scripts'],
        'automations.view'   => ['Use Automations', 'Open the Automations tab and n8n'],
        'automations.manage' => ['Configure Automations', 'Change n8n URL and embed settings'],
        'logs.view'          => ['View logs', 'Read application and system logs'],
        'users.manage'       => ['Manage users', 'Create users, reset 2FA, edit roles and permissions'],
        'settings.manage'    => ['Manage integrations', 'Change UISP and other integration settings'],
        'integrations.n8n.advanced' => ['Advanced n8n configuration', 'Change advanced or dangerous n8n settings, custom environment keys, packages and backups'],
    ];
}

/** Default permissions for the tech and viewer roles (admin is implicit all). */
function ncc_default_role_permissions(): array
{
    return [
        'tech' => [
            'tools.dashboard', 'tools.bgp', 'tools.push', 'tools.alerts', 'tools.uisp', 'tools.oxidized',
            'scripts.view', 'scripts.edit', 'automations.view',
        ],
        'viewer' => [
            'tools.dashboard', 'scripts.view', 'automations.view',
        ],
    ];
}

/** True if $role has $permission, reading the matrix from the database. */
function role_can(SQLite3 $db, string $role, string $permission): bool
{
    if (!array_key_exists($permission, ncc_permissions())) {
        return false;
    }
    if ($role === 'admin') {
        return true;
    }
    if (!in_array($role, ['tech', 'viewer'], true)) {
        return false;
    }
    $stmt = $db->prepare('SELECT 1 FROM role_permissions WHERE role = :r AND permission = :p LIMIT 1');
    $stmt->bindValue(':r', $role, SQLITE3_TEXT);
    $stmt->bindValue(':p', $permission, SQLITE3_TEXT);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    return $row !== false;
}

/** Check a permission for a given role+db (testable without a session). */
function permission_granted(SQLite3 $db, string $role, string $permission): bool
{
    return role_can($db, $role, $permission);
}

/** Current logged-in user has $permission. */
function user_can(string $permission): bool
{
    return role_can(get_db(), get_current_user_role(), $permission);
}

/** Replace the permission set for tech or viewer. Admin is not editable (always all). */
function save_role_permissions(SQLite3 $db, string $role, array $permissions): void
{
    if (!in_array($role, ['tech', 'viewer'], true)) {
        throw new InvalidArgumentException('Only the tech and viewer roles can be edited.');
    }
    $valid = array_keys(ncc_permissions());
    $clean = array_values(array_unique(array_intersect($permissions, $valid)));

    $db->exec('BEGIN TRANSACTION');
    try {
        $del = $db->prepare('DELETE FROM role_permissions WHERE role = :r');
        $del->bindValue(':r', $role, SQLITE3_TEXT);
        $del->execute();
        $ins = $db->prepare('INSERT OR IGNORE INTO role_permissions (role, permission) VALUES (:r, :p)');
        foreach ($clean as $perm) {
            $ins->bindValue(':r', $role, SQLITE3_TEXT);
            $ins->bindValue(':p', $perm, SQLITE3_TEXT);
            $ins->execute();
            $ins->reset();
        }
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

/** Permissions currently stored for a role (admin returns all keys). */
function get_role_permissions(SQLite3 $db, string $role): array
{
    if ($role === 'admin') {
        return array_keys(ncc_permissions());
    }
    $out = [];
    $stmt = $db->prepare('SELECT permission FROM role_permissions WHERE role = :r ORDER BY permission');
    $stmt->bindValue(':r', $role, SQLITE3_TEXT);
    $res = $stmt->execute();
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $out[] = $row['permission'];
    }
    return $out;
}

/** Page guard: send the user to the dashboard if they lack the permission. */
function require_permission(string $permission): void
{
    if (!user_can($permission)) {
        header('Location: /index.php');
        exit;
    }
}

/** API guard: 403 JSON if the user lacks the permission. */
function require_permission_api(string $permission): void
{
    if (!user_can($permission)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Forbidden: you do not have permission (' . $permission . ').']);
        exit;
    }
}

/**
 * Filter nav groups for the given permission checker.
 * Each item uses 'permission' (or legacy 'roles'); items without either
 * default to admin-only. Empty groups are dropped.
 */
function filter_nav_for_permissions(array $nav_config, callable $can, ?string $role = null): array
{
    $out = [];
    foreach ($nav_config as $group) {
        $items = [];
        foreach ($group['items'] as $item) {
            if (isset($item['permission_any']) && is_array($item['permission_any'])) {
                $ok = false;
                foreach ($item['permission_any'] as $perm) {
                    if ($can($perm)) { $ok = true; break; }
                }
            } elseif (isset($item['permission'])) {
                $ok = $can($item['permission']);
            } elseif (isset($item['roles'])) {
                $ok = $role !== null && ($role === 'admin' || in_array($role, $item['roles'], true));
            } else {
                $ok = $role === 'admin';
            }
            if ($ok) {
                $items[] = $item;
            }
        }
        if ($items) {
            $group['items'] = $items;
            $out[] = $group;
        }
    }
    return $out;
}
