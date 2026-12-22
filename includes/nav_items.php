<?php
/**
 * Navigation Configuration
 *
 * To add a new tool, add an entry to this array.
 * Each item needs: title, icon (Font Awesome class), url, optional badge,
 * and 'permission' (a key from ncc_permissions()) or 'permission_any'.
 * Items without a permission default to admin-only.
 */

$nav_config = [
    [
        'category' => 'General',
        'items' => [
            [
                'title'      => 'Dashboard',
                'icon'       => 'fa-solid fa-gauge-high',
                'url'        => '/index.php',
                'permission' => 'tools.dashboard',
            ],
        ],
    ],
    [
        'category' => 'Automations',
        'items' => [
            [
                'title'      => 'Automations',
                'icon'       => 'fa-solid fa-robot',
                'url'        => '/automations.php',
                'permission' => 'automations.view',
            ],
            [
                'title'      => 'Scripting Portal',
                'icon'       => 'fa-solid fa-code',
                'url'        => '/scripts.php',
                'permission' => 'scripts.view',
            ],
        ],
    ],
    [
        'category' => 'Network Tools',
        'items' => [
            [
                'title'      => 'BGP Peer Collector',
                'icon'       => 'fa-solid fa-network-wired',
                'url'        => '/getBGPpeers.php',
                'permission' => 'tools.bgp',
            ],
            [
                'title'      => 'Command Pusher',
                'icon'       => 'fa-solid fa-terminal',
                'url'        => '/pushCommand.php',
                'permission' => 'tools.push',
            ],
            [
                'title'      => 'Oxidized Configs',
                'icon'       => 'fa-solid fa-file-code',
                'url'        => '/oxidized.php',
                'permission' => 'tools.oxidized',
            ],
        ],
    ],
    [
        'category' => 'Communication & Alerts',
        'items' => [
            [
                'title'      => 'Alert Scheduler',
                'icon'       => 'fa-solid fa-bell',
                'url'        => '/alertScheduler.php',
                'permission' => 'tools.alerts',
            ],
        ],
    ],
    [
        'category' => 'UISP',
        'items' => [
            [
                'title'      => 'UISP Dashboard',
                'icon'       => 'fa-solid fa-tower-broadcast',
                'url'        => '/uispDashboard.php',
                'permission' => 'tools.uisp',
            ],
            [
                'title'      => 'Site Explorer',
                'icon'       => 'fa-solid fa-map-location-dot',
                'url'        => '/uispSites.php',
                'permission' => 'tools.uisp',
            ],
        ],
    ],
    [
        'category' => 'Settings',
        'items' => [
            [
                'title'          => 'Admin Panel',
                'icon'           => 'fa-solid fa-screwdriver-wrench',
                'url'            => '/admin.php',
                'permission_any' => ['logs.view', 'users.manage'],
            ],
            [
                'title'      => 'Integrations',
                'icon'       => 'fa-solid fa-plug',
                'url'        => '/integrations.php',
                'permission' => 'settings.manage',
            ],
        ],
    ],
];

/**
 * Legacy helper kept for compatibility. Prefer filter_nav_for_permissions().
 */
function filter_nav_for_role(array $nav_config, string $role): array
{
    $out = [];
    foreach ($nav_config as $group) {
        $items = [];
        foreach ($group['items'] as $item) {
            $allowed = $item['roles'] ?? ['admin'];
            if ($role === 'admin' || in_array($role, $allowed, true)) {
                $items[] = $item;
            }
        }
        if ($items) { $group['items'] = $items; $out[] = $group; }
    }
    return $out;
}
