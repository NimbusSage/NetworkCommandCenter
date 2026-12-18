<?php
require_once __DIR__ . '/../includes/nav_items.php';

test('filter_nav_for_role hides admin-only groups from tech', function () {
    $cfg = [
        ['category' => 'General', 'items' => [
            ['title' => 'Dashboard', 'icon' => 'i', 'url' => '/index.php', 'roles' => ['admin','tech']],
        ]],
        ['category' => 'Settings', 'items' => [
            ['title' => 'Admin Panel', 'icon' => 'i', 'url' => '/admin.php', 'roles' => ['admin']],
            ['title' => 'Integrations', 'icon' => 'i', 'url' => '/integrations.php', 'roles' => ['admin']],
        ]],
    ];
    $tech = filter_nav_for_role($cfg, 'tech');
    $titles = [];
    foreach ($tech as $g) foreach ($g['items'] as $it) $titles[] = $it['title'];
    assert_contains($titles, 'Dashboard');
    assert_true(!in_array('Admin Panel', $titles, true), 'tech must not see Admin Panel');
    assert_eq(1, count($tech), 'empty Settings group must be dropped for tech');
});

test('filter_nav_for_role: admin sees everything', function () {
    $cfg = [['category' => 'Settings', 'items' => [
        ['title' => 'Admin Panel', 'icon' => 'i', 'url' => '/admin.php', 'roles' => ['admin']],
    ]]];
    $admin = filter_nav_for_role($cfg, 'admin');
    assert_eq(1, count($admin));
});

test('filter_nav_for_role: missing roles key defaults to admin-only', function () {
    $cfg = [['category' => 'X', 'items' => [
        ['title' => 'NoRoles', 'icon' => 'i', 'url' => '/x.php'],
    ]]];
    assert_eq(0, count(filter_nav_for_role($cfg, 'tech')));
    assert_eq(1, count(filter_nav_for_role($cfg, 'admin')));
});
