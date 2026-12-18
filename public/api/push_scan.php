<?php
/**
 * Command Pusher — SSE Scan Stream
 *
 * Reads scan config stored in session by push.php?action=prepare_scan,
 * expands all CIDRs to individual IPs, then spawns a parallel pool of
 * push_worker.php subprocesses (up to $concurrency at a time) via proc_open.
 *
 * Results stream back as SSE events as each worker finishes, so the UI
 * updates in real-time regardless of completion order.
 *
 * Nginx requirements for this location block:
 *   fastcgi_buffering    off;
 *   fastcgi_read_timeout 600;
 */

require_once __DIR__ . '/../../includes/bootstrap.php';

if (!is_logged_in()) {
    http_response_code(401);
    exit;
}
if (!user_can('tools.push')) {
    http_response_code(403);
    exit;
}

// SSE headers — disable all buffering
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');
header('Connection: keep-alive');

while (ob_get_level()) {
    ob_end_clean();
}
ini_set('output_buffering', 'off');
set_time_limit(0);

function sse(array $data): void
{
    echo 'data: ' . json_encode($data) . "\n\n";
    flush();
}

// Pull config from session and release the lock immediately so the session
// isn't held open for the entire duration of the scan stream.
$scan_config = $_SESSION['push_scan_config'] ?? null;
unset($_SESSION['push_scan_config']);
session_write_close();

if (!$scan_config) {
    sse(['type' => 'error', 'message' => 'No scan configured. Prepare a scan first.']);
    exit;
}

$db = get_db();

// Load selected credentials and decrypt passwords
$cred_ids    = $scan_config['credential_ids'] ?? [];
$credentials = [];

if (!empty($cred_ids)) {
    $placeholders = implode(',', array_fill(0, count($cred_ids), '?'));
    $stmt = $db->prepare(
        "SELECT id, username, password_encrypted, ssh_port
           FROM push_credentials
          WHERE id IN ({$placeholders})
          ORDER BY sort_order, id"
    );
    foreach ($cred_ids as $i => $id) {
        $stmt->bindValue($i + 1, (int) $id, SQLITE3_INTEGER);
    }
    $res = $stmt->execute();
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $credentials[] = [
            'username' => $row['username'],
            'password' => $row['password_encrypted'] ? decrypt_value($row['password_encrypted']) : '',
            'port'     => (int) ($row['ssh_port'] ?? 22),
        ];
    }
}

$commands = $scan_config['commands'] ?? [];
$options  = $scan_config['options']  ?? [];

// ── Expand CIDRs → individual IPs ────────────────────────────────────────────

function expand_cidr(string $cidr): array
{
    $cidr = trim($cidr);
    if ($cidr === '') return [];

    if (strpos($cidr, '/') === false) {
        return filter_var($cidr, FILTER_VALIDATE_IP) ? [$cidr] : [];
    }

    [$ip_str, $prefix] = explode('/', $cidr, 2);
    $prefix = (int) $prefix;

    if (!filter_var($ip_str, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return [];
    if ($prefix < 0 || $prefix > 32) return [];

    $host_bits = 32 - $prefix;
    $count     = 1 << $host_bits;

    // Safety: refuse subnets larger than a /14 (262144 IPs)
    if ($count > 262144) return [];

    $base = ip2long($ip_str) & (~0 << $host_bits);
    $ips  = [];
    for ($i = 0; $i < $count; $i++) {
        $ips[] = long2ip($base + $i);
    }
    return $ips;
}

$ips = [];
foreach ($scan_config['cidrs'] ?? [] as $cidr) {
    foreach (expand_cidr($cidr) as $ip) {
        $ips[] = $ip;
    }
}
$ips = array_values(array_unique($ips));

if (empty($ips)) {
    sse(['type' => 'error', 'message' => 'No valid IPs to scan. Check your subnet configuration.']);
    exit;
}

// ── Concurrency ───────────────────────────────────────────────────────────────
$config      = get_config();
$max_allowed = max(1, (int) ($config['max_identify_concurrency'] ?? 50));
$concurrency = max(1, min($max_allowed, (int) ($scan_config['concurrency'] ?? 25)));
$total       = count($ips);

// ── Locate PHP CLI binary (FPM ≠ CLI) ────────────────────────────────────────
function find_php_cli(): string
{
    $binary = PHP_BINARY;
    if (stripos(basename($binary), 'fpm') !== false) {
        $version    = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $candidates = [
            "/usr/bin/php{$version}",
            "/usr/bin/php",
            "/usr/local/bin/php{$version}",
            "/usr/local/bin/php",
        ];
        foreach ($candidates as $c) {
            if (is_executable($c)) return $c;
        }
        $which = trim((string) shell_exec('which php 2>/dev/null'));
        return $which ?: 'php';
    }
    return $binary;
}

$php_bin     = find_php_cli();
$worker_path = __DIR__ . '/push_worker.php';

sse(['type' => 'start', 'total' => $total, 'concurrency' => $concurrency]);

// ── Parallel worker pool ──────────────────────────────────────────────────────
//
// Identical sliding-window pattern to bgp_identify.php:
// maintain up to $concurrency concurrent workers, feed pending IPs as slots
// free up, emit SSE events the moment each worker's stdout pipe closes.

$worker_base = [
    'credentials' => $credentials,
    'commands'    => $commands,
    'options'     => $options,
];

$pending   = $ips;
$workers   = [];
$started   = 0;
$completed = 0;

while ($completed < $total) {

    // Fill the pool
    while (count($workers) < $concurrency && !empty($pending)) {
        $ip = array_shift($pending);
        $started++;

        $spec = [
            0 => ['pipe', 'r'],  // stdin
            1 => ['pipe', 'w'],  // stdout (result JSON)
            2 => ['pipe', 'w'],  // stderr (discarded)
        ];

        $proc = proc_open([$php_bin, $worker_path], $spec, $pipes);

        if (!is_resource($proc)) {
            sse([
                'type'       => 'result',
                'ip'         => $ip,
                'index'      => $started,
                'total'      => $total,
                'ping'       => ['alive' => false, 'latency_ms' => null],
                'ports'      => [],
                'ssh'        => ['connected' => false, 'banner' => null, 'auth' => false],
                'data'       => [],
                'raw_output' => [],
                'error'      => 'Failed to spawn worker process',
            ]);
            $completed++;
            continue;
        }

        $payload        = $worker_base;
        $payload['ip']  = $ip;

        fwrite($pipes[0], json_encode($payload));
        fclose($pipes[0]);
        fclose($pipes[2]);

        stream_set_blocking($pipes[1], false);

        $workers[] = [
            'proc'  => $proc,
            'pipe'  => $pipes[1],
            'ip'    => $ip,
            'index' => $started,
            'buf'   => '',
        ];
    }

    if (empty($workers)) break;

    // Wait up to 0.2 s for any stdout to become readable
    $read   = array_column($workers, 'pipe');
    $write  = null;
    $except = null;
    @stream_select($read, $write, $except, 0, 200000);

    foreach ($workers as $k => &$w) {
        $chunk = fread($w['pipe'], 65536);
        if ($chunk !== false && $chunk !== '') {
            $w['buf'] .= $chunk;
        }

        if (feof($w['pipe'])) {
            $data = json_decode($w['buf'], true);
            if (!is_array($data)) {
                $data = ['ip' => $w['ip'], 'error' => 'Worker produced invalid output'];
            }
            $data['type']  = 'result';
            $data['index'] = $w['index'];
            $data['total'] = $total;
            if (!isset($data['ip'])) $data['ip'] = $w['ip'];

            sse($data);

            fclose($w['pipe']);
            proc_close($w['proc']);
            unset($workers[$k]);
            $completed++;
        }
    }
    unset($w);
    $workers = array_values($workers);
}

sse(['type' => 'done', 'total' => $total]);
