<?php
/**
 * UISP Background Cache Refresh — CLI cron script
 *
 * Runs every 5 minutes via /etc/cron.d/ncc-uisp.
 * For each enabled UISP server, checks whether the device + site cache
 * is stale (> configured TTL consumed) and re-fetches if so.
 *
 * On failure, retries up to 2 more times (3 attempts total) with a
 * short delay, then logs an ERROR to the NCC application log
 * (visible in Admin → Logs under the ncc_app source).
 *
 * A lock file prevents overlapping runs if a previous fetch is still
 * in progress when cron fires again.
 *
 * This ensures the disk cache (/var/cache/ncc/) is always populated,
 * so users never see an empty device list even after a reboot or if
 * no one has visited the UISP Dashboard yet.
 *
 * Usage (cron): php /var/www/ncc/public/api/uisp_cron.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/uisp_helpers.php';

// Generous memory limit — same logic as uisp.php web endpoint.
$_mem_kb = (int)@shell_exec("awk '/MemTotal/{print $2}' /proc/meminfo");
ini_set('memory_limit', ($_mem_kb > 0 ? max(256, (int)($_mem_kb / 1024)) : 512) . 'M');
unset($_mem_kb);

// ── Overlap guard ─────────────────────────────────────────────────────────────
// If a previous run is still fetching (e.g. large deployment with slow UISP),
// skip rather than pile on and make things worse.
$lock_file = sys_get_temp_dir() . '/ncc_uisp_cron.lock';
$lock_fh   = fopen($lock_file, 'c');
if (!$lock_fh || !flock($lock_fh, LOCK_EX | LOCK_NB)) {
    // Another instance is running — exit silently (not an error).
    exit(0);
}

// ── Config ────────────────────────────────────────────────────────────────────
$config     = get_config();
$global_ttl = (int)($config['uisp_cache_devices_ttl'] ?? 14400); // default 4 h

// Number of fetch attempts before giving up (1 = no retry, 3 = retry twice).
$max_attempts    = 3;
$retry_delay_sec = 15; // seconds between retries

// ── Database ──────────────────────────────────────────────────────────────────
try {
    $db  = get_db();
    $res = $db->query('SELECT * FROM uisp_servers WHERE enabled = 1 ORDER BY id');
} catch (\Throwable $e) {
    ncc_log('ERROR', 'uisp_cron', 'Failed to open database: ' . $e->getMessage());
    flock($lock_fh, LOCK_UN);
    exit(1);
}

$refreshed = 0;
$skipped   = 0;
$errors    = 0;

// ── Per-server refresh ────────────────────────────────────────────────────────
while ($server = $res->fetchArray(SQLITE3_ASSOC)) {
    $id  = (int)$server['id'];
    $ttl = ((int)($server['cache_ttl_devices'] ?? 0) > 0)
        ? (int)$server['cache_ttl_devices']
        : $global_ttl;

    // Skip if the cache is still fresh (less than the full TTL has elapsed).
    // The cron fires every 5 minutes; the TTL controls how often we actually
    // re-fetch, so each server is refreshed at the interval the user configured.
    $dev_age = uisp_cache_age("{$id}_devices");
    if ($dev_age >= 0 && $dev_age < $ttl) {
        ncc_log('INFO', 'uisp_cron', "Server {$id} ({$server['label']}): cache fresh ({$dev_age}s / TTL {$ttl}s), skipping");
        $skipped++;
        continue;
    }

    ncc_log('INFO', 'uisp_cron', "Server {$id} ({$server['label']}): refreshing cache (age={$dev_age}s, TTL={$ttl}s)");

    // ── Devices — with retry ──────────────────────────────────────────────────
    $devices   = null;
    $last_err  = '';
    $succeeded = false;

    for ($attempt = 1; $attempt <= $max_attempts; $attempt++) {
        try {
            $devices   = uisp_get($server, 'devices', [], false);
            $succeeded = true;
            break; // got a response — no more retries needed
        } catch (\Throwable $e) {
            $last_err = $e->getMessage();
            if ($attempt < $max_attempts) {
                ncc_log('WARN', 'uisp_cron',
                    "Server {$id} ({$server['label']}): device fetch attempt {$attempt}/{$max_attempts} failed, "
                    . "retrying in {$retry_delay_sec}s — {$last_err}");
                sleep($retry_delay_sec);
            }
        }
    }

    if (!$succeeded) {
        // All attempts exhausted — log a prominent ERROR visible in Admin → Logs.
        ncc_log('ERROR', 'uisp_cron',
            "Server {$id} ({$server['label']}): automated device list refresh FAILED after "
            . "{$max_attempts} attempts — {$last_err}");

        // Actionable hints for common failure modes
        if (preg_match('/HTTP (502|503|504)/', $last_err, $m)) {
            $hint = $m[1] === '504'
                ? "UISP request timed out (HTTP 504). Consider increasing 'Fetch Timeout (large)' in server settings, or check if the UISP server is under heavy load."
                : "UISP returned HTTP {$m[1]} — server may be temporarily unavailable or restarting. The next cron run will retry automatically. Check UISP server health.";
            ncc_log('WARN', 'uisp_cron', "Server {$id}: {$hint}");
        } elseif (strpos($last_err, 'curl failed') !== false || strpos($last_err, 'No HTTP response') !== false) {
            ncc_log('WARN', 'uisp_cron', "Server {$id}: Network-level failure — verify the NCC server can reach the UISP API URL. Run: curl -v \"{$server['api_url']}\" to diagnose.");
        }

        // Warn if cache is now very stale (> 3× TTL)
        $stale_age = uisp_cache_age("{$id}_devices");
        if ($stale_age > 0 && $stale_age > $ttl * 3) {
            ncc_log('WARN', 'uisp_cron',
                "Server {$id} ({$server['label']}): device cache is critically stale "
                . "({$stale_age}s old, TTL={$ttl}s). Users will see outdated data until connectivity is restored.");
        }

        $errors++;
        continue; // don't attempt sites if devices failed
    }

    // Cache the successful device list
    if (is_array($devices)) $devices = array_map('uisp_slim_device', $devices);
    $cached_at = uisp_cache_set("{$id}_devices", $devices);
    if (is_array($devices)) uisp_write_device_summary($id, $devices);
    $count = is_array($devices) ? count($devices) : 0;
    ncc_log('OK', 'uisp_cron', "Server {$id} ({$server['label']}): devices cached ({$count} devices, ts={$cached_at})");

    // ── Sites — single attempt, non-fatal ────────────────────────────────────
    try {
        $sites = uisp_get($server, 'sites', [], true);
        uisp_cache_set("{$id}_sites", $sites);
        $count = is_array($sites) ? count($sites) : 0;
        ncc_log('OK', 'uisp_cron', "Server {$id}: sites cached ({$count} sites)");
    } catch (\Throwable $e) {
        ncc_log('WARN', 'uisp_cron', "Server {$id}: site fetch failed (non-fatal) — " . $e->getMessage());
    }

    $refreshed++;
}

ncc_log('INFO', 'uisp_cron', "Cron run complete", [
    'refreshed' => $refreshed,
    'skipped'   => $skipped,
    'errors'    => $errors,
]);

flock($lock_fh, LOCK_UN);
exit($errors > 0 ? 1 : 0);
