<?php
/**
 * NetworkCommandCenter - Application Configuration
 *
 * Copy this file to config/app.php and update the values.
 * The install script does this automatically.
 */

return [
    // Encryption key for storing SSH passwords (auto-generated during install)
    'encryption_key' => 'CHANGE_ME_TO_RANDOM_64_CHAR_HEX',

    // Session lifetime in seconds (default: 8 hours)
    'session_lifetime' => 28800,

    // Application title
    'app_name' => 'Network Command Center',

    // Path to SQLite database (relative to project root)
    'db_path' => __DIR__ . '/../database/ncc.sqlite',

    // SSH connection timeout in seconds
    'ssh_timeout' => 10,

    // Maximum SSH authentication attempts per router
    'max_auth_attempts' => 5,

    // Maximum concurrent SSH connections allowed for peer identification.
    // Users can set concurrency up to this value from the GUI.
    // Lower this if the server has limited memory or file descriptors.
    'max_identify_concurrency' => 50,

    // UISP Dashboard: HTTP timeouts (seconds) for requests to the UISP API.
    // Two separate values because device-list and statistics responses can be
    // very large on a loaded UISP server, while single-device lookups are quick.
    'uisp_timeout_quick' => 15,   // test connection, single device detail, site list
    'uisp_timeout_large' => 60,   // device list (/devices), statistics (can be slow)

    // UISP Dashboard: server-side file cache TTLs (seconds).
    // Device + site lists are cached in /var/cache/ncc/ (persistent across reboots)
    // so users always see the last-known device state even after a server restart.
    // All browser clients share the same cache — UISP is hit at most once per TTL.
    // Set to 0 to disable caching (not recommended on a slow/overloaded UISP server).
    'uisp_cache_devices_ttl' => 14400,  //  4 h    — device + site lists (persistent on disk)
    'uisp_cache_device_ttl'  => 300,    //  5 min  — single device detail (current status)
    'uisp_cache_stats_ttl'   => 300,    //  5 min  — statistics covering the current window
    // Statistics for time windows ending >1h in the past use 12h TTL automatically
    // (historical data never changes, so it's safe to cache aggressively).

    // ── Security ─────────────────────────────────────────────────────────────
    // Proxies whose X-Forwarded-For / X-Forwarded-Proto headers are trusted
    // (Caddy runs on the same host and connects from loopback).
    'trusted_proxies' => ['127.0.0.1', '::1'],

    // Account policy
    'password_min_length' => 10,
    'require_2fa' => true,
    'session_idle_timeout' => 7200,     // seconds without activity before sign-out
    'login_max_attempts' => 5,          // failed attempts per username per window
    'login_max_attempts_ip' => 12,      // failed attempts per IP per window
    'login_lock_seconds' => 900,        // throttle window in seconds

    // ── Automations (n8n) ────────────────────────────────────────────────────
    // Local address used for the health check. Must be loopback.
    'n8n_internal_url' => 'http://127.0.0.1:5678',

    // ── Oxidized config backups ──────────────────────────────────────────────
    // Server-side cache TTL (seconds) for the Oxidized node list. The trimmed
    // list is shared by all users; configs and versions are fetched live.
    'oxidized_cache_nodes_ttl' => 300,

    // ── Script hosting ───────────────────────────────────────────────────────
    // Git working repository for hosted .rsc scripts (outside the web docroot).
    'scripts_repo_path' => '/var/lib/ncc/scripts',
    'collab_state_dir' => '/var/lib/ncc/collab-state',
    'collab_port' => 8787,
    'script_max_bytes' => 262144,
];
