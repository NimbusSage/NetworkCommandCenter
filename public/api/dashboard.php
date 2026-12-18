<?php
/**
 * Dashboard metrics API
 *
 * GET /api/dashboard.php
 * Returns system resource stats and per-tool operational metrics as JSON.
 * No CSRF required (GET, read-only). Session auth required.
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/uisp_helpers.php';
require_auth();

header('Content-Type: application/json');
require_permission_api('tools.dashboard');

// ---------------------------------------------------------------------------
// System resources
// ---------------------------------------------------------------------------

$load = sys_getloadavg();

// Snapshot per-interface byte counters from /proc/net/dev
$read_net_dev = function(): array {
    $out = [];
    if (!is_readable('/proc/net/dev')) return $out;
    $lines = @file('/proc/net/dev');
    if (!$lines) return $out;
    foreach (array_slice($lines, 2) as $line) {
        if (!str_contains($line, ':')) continue;
        [$iface, $stats] = explode(':', $line, 2);
        $v = preg_split('/\s+/', trim($stats));
        // columns: rx_bytes(0) rx_pkts(1) ... tx_bytes(8) tx_pkts(9) ...
        $out[trim($iface)] = ['rx' => (int)($v[0] ?? 0), 'tx' => (int)($v[8] ?? 0)];
    }
    return $out;
};

// CPU stat reader — defined once, reused for both snapshots
$read_stat = is_readable('/proc/stat') ? function(): array {
    $fh = fopen('/proc/stat', 'r');
    $line = $fh ? fgets($fh) : '';
    if ($fh) fclose($fh);
    // "cpu  user nice system idle iowait irq softirq steal ..."
    $parts = preg_split('/\s+/', trim($line));
    array_shift($parts); // drop 'cpu' label
    return array_map('intval', $parts);
} : null;

// First snapshot (before shared 500 ms sample window)
$net_dev1 = $read_net_dev();
$s1       = $read_stat ? ($read_stat)() : null;

usleep(200000); // shared sample window — drives both CPU % and interface RX/TX rates

// Second snapshot
$net_dev2 = $read_net_dev();
$cpu_pct  = 0;
if ($s1 !== null && $read_stat) {
    $s2     = ($read_stat)();
    $idle1  = ($s1[3] ?? 0) + ($s1[4] ?? 0);
    $total1 = array_sum($s1);
    $idle2  = ($s2[3] ?? 0) + ($s2[4] ?? 0);
    $total2 = array_sum($s2);
    $dt = $total2 - $total1;
    $di = $idle2  - $idle1;
    $cpu_pct = $dt > 0 ? (int) round((1 - $di / $dt) * 100) : 0;
}
$cpu_count = max(1, (int) trim(@shell_exec('nproc 2>/dev/null') ?: '1'));

// Memory from /proc/meminfo (Linux only)
$mem_total_kb = 0;
$mem_avail_kb = 0;
if (is_readable('/proc/meminfo')) {
    foreach (file('/proc/meminfo') as $line) {
        if (str_starts_with($line, 'MemTotal:'))     $mem_total_kb = (int) preg_replace('/\D/', '', $line);
        if (str_starts_with($line, 'MemAvailable:')) $mem_avail_kb = (int) preg_replace('/\D/', '', $line);
    }
}
$mem_used_kb  = max(0, $mem_total_kb - $mem_avail_kb);
$mem_pct      = $mem_total_kb > 0 ? round($mem_used_kb / $mem_total_kb * 100) : 0;
$mem_used_gb  = round($mem_used_kb  / 1048576, 1);
$mem_total_gb = round($mem_total_kb / 1048576, 1);

// Disk usage for /
$disk_total = @disk_total_space('/') ?: 0;
$disk_free  = @disk_free_space('/')  ?: 0;
$disk_used  = max(0, $disk_total - $disk_free);
$disk_pct   = $disk_total > 0 ? round($disk_used / $disk_total * 100) : 0;
$disk_used_gb  = round($disk_used  / 1073741824, 1);
$disk_total_gb = round($disk_total / 1073741824, 1);

// Uptime from /proc/uptime
$uptime_str = '—';
if (is_readable('/proc/uptime')) {
    $secs  = (int) explode(' ', file_get_contents('/proc/uptime'))[0];
    $days  = intdiv($secs, 86400);
    $hours = intdiv($secs % 86400, 3600);
    $mins  = intdiv($secs % 3600, 60);
    if ($days > 0)       $uptime_str = "{$days}d {$hours}h {$mins}m";
    elseif ($hours > 0)  $uptime_str = "{$hours}h {$mins}m";
    else                 $uptime_str = "{$mins}m";
}

// ---------------------------------------------------------------------------
// Networking
// ---------------------------------------------------------------------------

// Hostname / FQDN
$hostname = gethostname() ?: '—';
$fqdn     = trim(@shell_exec('hostname -f 2>/dev/null') ?: '') ?: $hostname;

// Interfaces via 'ip -j addr' (iproute2 — standard on any modern Linux)
$ip_addr_raw = @shell_exec('ip -j addr 2>/dev/null');
$ifaces_raw  = [];
if ($ip_addr_raw) {
    $decoded = @json_decode($ip_addr_raw, true);
    if (is_array($decoded)) $ifaces_raw = $decoded;
}

// Default gateway(s) via 'ip -j route'
$ip_route_raw = @shell_exec('ip -j route 2>/dev/null');
$gateways     = [];
if ($ip_route_raw) {
    $routes = @json_decode($ip_route_raw, true);
    if (is_array($routes)) {
        foreach ($routes as $r) {
            if (($r['dst'] ?? '') === 'default' && isset($r['gateway'])) {
                $gateways[] = ['gw' => $r['gateway'], 'dev' => $r['dev'] ?? ''];
            }
        }
    }
}

// DNS servers from /etc/resolv.conf
$dns_servers = [];
if (is_readable('/etc/resolv.conf')) {
    foreach (@file('/etc/resolv.conf') as $line) {
        if (preg_match('/^\s*nameserver\s+(\S+)/i', $line, $m)) {
            $dns_servers[] = $m[1];
        }
    }
}
$dns_servers = array_values(array_unique($dns_servers));

// Public IP info via ipinfo.io — cached 5 minutes in /tmp to avoid hammering on every refresh
$pub = ['ip' => null, 'asn' => null, 'isp' => null, 'city' => null, 'region' => null, 'country' => null, 'tz' => null];
$ipinfo_cache = sys_get_temp_dir() . '/ncc_ipinfo_cache.json';
if (file_exists($ipinfo_cache) && (time() - filemtime($ipinfo_cache)) < 300) {
    $pub = json_decode(file_get_contents($ipinfo_cache), true) ?: $pub;
} else {
    $ctx = stream_context_create(['http' => ['timeout' => 3, 'user_agent' => 'NetworkCommandCenter/1.0']]);
    $raw = @file_get_contents('https://ipinfo.io/json', false, $ctx);
    if ($raw) {
        $pi  = @json_decode($raw, true);
        $org = $pi['org'] ?? '';
        $sp  = strpos($org, ' ');
        if ($pi) {
            $pub = [
                'ip'      => $pi['ip']       ?? null,
                'asn'     => $sp !== false ? substr($org, 0, $sp) : ($org ?: null),
                'isp'     => $sp !== false ? substr($org, $sp + 1) : null,
                'city'    => $pi['city']     ?? null,
                'region'  => $pi['region']   ?? null,
                'country' => $pi['country']  ?? null,
                'tz'      => $pi['timezone'] ?? null,
            ];
            @file_put_contents($ipinfo_cache, json_encode($pub));
        }
    }
}

// Build per-interface stats — combine ip addr data with /proc/net/dev delta
$interfaces = [];
foreach ($ifaces_raw as $iface) {
    $name = $iface['ifname'] ?? '';
    if (!$name) continue;
    $v4 = [];
    $v6 = [];
    foreach ($iface['addr_info'] ?? [] as $a) {
        $entry = ($a['local'] ?? '') . '/' . ($a['prefixlen'] ?? '');
        if (($a['family'] ?? '') === 'inet')  $v4[] = $entry;
        if (($a['family'] ?? '') === 'inet6') $v6[] = $entry;
    }
    $n1 = $net_dev1[$name] ?? ['rx' => 0, 'tx' => 0];
    $n2 = $net_dev2[$name] ?? ['rx' => 0, 'tx' => 0];
    $interfaces[] = [
        'name'     => $name,
        'state'    => $iface['operstate'] ?? 'UNKNOWN',
        'mac'      => $iface['address']   ?? '',
        'mtu'      => (int)($iface['mtu'] ?? 0),
        'addrs_v4' => $v4,
        'addrs_v6' => $v6,
        'rx_total' => $n2['rx'],
        'tx_total' => $n2['tx'],
        'rx_bps'   => max(0, (int)(($n2['rx'] - $n1['rx']) / 0.5)),
        'tx_bps'   => max(0, (int)(($n2['tx'] - $n1['tx']) / 0.5)),
    ];
}
// UP interfaces first, then alphabetical by name
usort($interfaces, fn($a, $b) =>
    ($b['state'] === 'UP') - ($a['state'] === 'UP') ?: strcmp($a['name'], $b['name'])
);

// ---------------------------------------------------------------------------
// Database metrics — safe helper so missing tables return defaults
// ---------------------------------------------------------------------------

$db = get_db();

function dbq(SQLite3 $db, string $sql, mixed $default = 0): mixed {
    try {
        $r = $db->querySingle($sql);
        return $r ?? $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function dbrows(SQLite3 $db, string $sql): array {
    $rows = [];
    try {
        $res = $db->query($sql);
        while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
            $rows[] = $row;
        }
    } catch (Throwable $e) {
        // table may not exist yet
    }
    return $rows;
}

// BGP tool
$bgp = [
    'routers_total'   => (int) dbq($db, 'SELECT COUNT(*) FROM bgp_routers'),
    'routers_enabled' => (int) dbq($db, 'SELECT COUNT(*) FROM bgp_routers WHERE enabled=1'),
    'credentials'     => (int) dbq($db, 'SELECT COUNT(*) FROM ssh_passwords'),
    'filters'         => (int) dbq($db, 'SELECT COUNT(*) FROM peer_filters'),
    'last_collection' => dbq($db, "SELECT created_at FROM collection_log ORDER BY id DESC LIMIT 1", null),
    'last_peers'      => (int) dbq($db, "SELECT SUM(peer_count) FROM (SELECT peer_count FROM collection_log WHERE status='success' ORDER BY id DESC LIMIT 10)"),
    'total_logs'      => (int) dbq($db, 'SELECT COUNT(*) FROM collection_log'),
    // Last 20 collection log entries for chart (oldest→newest)
    'history'         => dbrows($db, "SELECT cl.peer_count, cl.status, cl.created_at, COALESCE(r.name,'Deleted') AS router_name
                                      FROM collection_log cl
                                      LEFT JOIN bgp_routers r ON r.id = cl.router_id
                                      ORDER BY cl.id DESC LIMIT 20") ,
];
// Reverse so chart shows chronological order left→right
$bgp['history'] = array_reverse($bgp['history']);

// Command Pusher tool
$cp = [
    'subnets_total'   => (int) dbq($db, 'SELECT COUNT(*) FROM push_subnets'),
    'subnets_enabled' => (int) dbq($db, 'SELECT COUNT(*) FROM push_subnets WHERE enabled=1'),
    'credentials'     => (int) dbq($db, 'SELECT COUNT(*) FROM push_credentials'),
    'profiles'        => (int) dbq($db, 'SELECT COUNT(*) FROM push_profiles'),
];

// UISP tool — read DB counts + per-server summary files (no full device list decode)
$uisp_servers_enabled = (int) dbq($db, 'SELECT COUNT(*) FROM uisp_servers WHERE enabled=1');
$uisp_servers_total   = (int) dbq($db, 'SELECT COUNT(*) FROM uisp_servers');
$uisp_devices_total   = 0;
$uisp_devices_online  = 0;
$uisp_devices_offline = 0;
$uisp_last_scrape     = null;
$uisp_server_rows     = dbrows($db, 'SELECT id FROM uisp_servers WHERE enabled=1');
foreach ($uisp_server_rows as $srv) {
    $path = uisp_cache_dir() . '/ncc_uisp_' . (int)$srv['id'] . '_summary.json';
    if (!file_exists($path)) continue;
    $raw = @file_get_contents($path);
    $sum = $raw ? @json_decode($raw, true) : null;
    if (!is_array($sum)) continue;
    $uisp_devices_total   += (int)($sum['total']   ?? 0);
    $uisp_devices_online  += (int)($sum['online']  ?? 0);
    $uisp_devices_offline += (int)($sum['offline'] ?? 0);
    $ts = (int)($sum['ts'] ?? 0);
    if ($ts > 0 && ($uisp_last_scrape === null || $ts > $uisp_last_scrape)) {
        $uisp_last_scrape = $ts;
    }
}
$uisp = [
    'servers_total'   => $uisp_servers_total,
    'servers_enabled' => $uisp_servers_enabled,
    'devices_total'   => $uisp_devices_total,
    'devices_online'  => $uisp_devices_online,
    'devices_offline' => $uisp_devices_offline,
    'last_scrape'     => $uisp_last_scrape, // unix timestamp or null
];

// Alert Scheduler tool
$alerts = [
    'active'    => (int) dbq($db, "SELECT COUNT(*) FROM scheduled_alerts WHERE status='active'"),
    'sent'      => (int) dbq($db, "SELECT COUNT(*) FROM scheduled_alerts WHERE status='sent'"),
    'failed'    => (int) dbq($db, "SELECT COUNT(*) FROM scheduled_alerts WHERE status='failed'"),
    'paused'    => (int) dbq($db, "SELECT COUNT(*) FROM scheduled_alerts WHERE status='paused'"),
    'webhooks'  => (int) dbq($db, 'SELECT COUNT(*) FROM alert_webhooks'),
    'smtp'      => (int) dbq($db, 'SELECT COUNT(*) FROM smtp_senders'),
    'templates' => (int) dbq($db, 'SELECT COUNT(*) FROM alert_templates'),
    'next'      => dbq($db, "SELECT scheduled_at FROM scheduled_alerts WHERE status='active' ORDER BY scheduled_at ASC LIMIT 1", null),
];

echo json_encode([
    'system' => [
        'cpu_pct'     => $cpu_pct,
        'cpu_load_1'  => round($load[0], 2),
        'cpu_load_5'  => round($load[1], 2),
        'cpu_load_15' => round($load[2], 2),
        'cpu_count'   => $cpu_count,
        'mem_pct'     => $mem_pct,
        'mem_used_gb' => $mem_used_gb,
        'mem_total_gb'=> $mem_total_gb,
        'disk_pct'    => $disk_pct,
        'disk_used_gb'=> $disk_used_gb,
        'disk_total_gb'=> $disk_total_gb,
        'uptime'      => $uptime_str,
    ],
    'bgp'            => $bgp,
    'command_pusher' => $cp,
    'alerts'         => $alerts,
    'uisp'           => $uisp,
    'networking'     => [
        'hostname'   => $hostname,
        'fqdn'       => $fqdn,
        'public'     => $pub,
        'gateways'   => $gateways,
        'dns'        => $dns_servers,
        'interfaces' => $interfaces,
    ],
]);
