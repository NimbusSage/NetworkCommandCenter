<?php
require_once __DIR__ . '/../includes/permissions.php';

test('default role matrix: admin all, tech tools+edit, viewer read-only', function () {
    $db = fresh_db();
    assert_true(role_can($db, 'admin', 'users.manage'));
    assert_true(role_can($db, 'admin', 'tools.push'));
    assert_true(role_can($db, 'tech', 'tools.bgp'));
    assert_true(role_can($db, 'tech', 'scripts.edit'));
    assert_true(!role_can($db, 'tech', 'scripts.publish'));
    assert_true(!role_can($db, 'tech', 'users.manage'));
    assert_true(role_can($db, 'viewer', 'scripts.view'));
    assert_true(!role_can($db, 'viewer', 'scripts.edit'));
    assert_true(!role_can($db, 'viewer', 'tools.bgp'));
});

test('unknown permission is always denied', function () {
    $db = fresh_db();
    assert_true(!role_can($db, 'admin', 'does.not.exist'));
    assert_true(!role_can($db, 'tech', ''));
});

test('save_role_permissions updates only known permissions for tech/viewer', function () {
    $db = fresh_db();
    save_role_permissions($db, 'viewer', ['scripts.view', 'scripts.edit', 'bogus.perm', 'scripts.edit']);
    assert_true(role_can($db, 'viewer', 'scripts.edit'));
    assert_true(!role_can($db, 'viewer', 'bogus.perm'));
    $perms = get_role_permissions($db, 'viewer');
    assert_eq(['scripts.edit', 'scripts.view'], $perms);
});

test('admin role permissions cannot be edited', function () {
    $db = fresh_db();
    $threw = false;
    try { save_role_permissions($db, 'admin', []); } catch (InvalidArgumentException $e) { $threw = true; }
    assert_true($threw, 'admin matrix must stay fixed');
});

test('nav filter uses permissions and permission_any', function () {
    $cfg = [
        ['category' => 'A', 'items' => [
            ['title' => 'Dash', 'icon' => 'i', 'url' => '/index.php', 'permission' => 'tools.dashboard'],
            ['title' => 'Admin', 'icon' => 'i', 'url' => '/admin.php', 'permission_any' => ['logs.view', 'users.manage']],
        ]],
    ];
    $viewer = filter_nav_for_permissions($cfg, fn($p) => in_array($p, ['tools.dashboard'], true), 'viewer');
    $titles = [];
    foreach ($viewer as $g) foreach ($g['items'] as $it) $titles[] = $it['title'];
    assert_eq(['Dash'], $titles);
    $admin = filter_nav_for_permissions($cfg, fn($p) => true, 'admin');
    assert_eq(1, count($admin));
    assert_eq(2, count($admin[0]['items']));
});

test('real nav config only shows Automations/Scripting Portal when permitted', function () {
    global $nav_config;
    require_once __DIR__ . '/../includes/nav_items.php';
    $titles = function ($groups) {
        $out = [];
        foreach ($groups as $g) foreach ($g['items'] as $it) $out[] = $it['title'];
        return $out;
    };
    $viewer = $titles(filter_nav_for_permissions($nav_config, fn($p) => in_array($p, ['tools.dashboard','scripts.view','automations.view'], true), 'viewer'));
    assert_contains($viewer, 'Automations');
    assert_contains($viewer, 'Scripting Portal');
    assert_true(!in_array('Command Pusher', $viewer, true));
});
