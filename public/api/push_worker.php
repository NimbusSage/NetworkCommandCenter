<?php
/**
 * Command Pusher Worker
 *
 * CLI-only subprocess spawned by push_scan.php via proc_open.
 * Reads one JSON payload from stdin (ip, credentials, commands, options),
 * performs: ICMP ping → TCP discovery fallback → optional port scan →
 * SSH banner grab → SSH auth → command execution → structured output parsing,
 * then writes a single JSON result to stdout.
 *
 * Port states: 'open' | 'closed' (ECONNREFUSED = host alive) | 'filtered' (timeout)
 * alive_method: 'icmp' | 'tcp:{port}:open' | 'tcp:{port}:closed' | 'none'
 *
 * Direct HTTP access is blocked — only proc_open from push_scan.php.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../../vendor/autoload.php';

$input       = json_decode(stream_get_contents(STDIN), true);
$ip          = $input['ip']          ?? '';
$credentials = $input['credentials'] ?? [];   // [{username, password, port}]
$commands    = $input['commands']    ?? [];   // [{key, command, label, parser}]
$options     = $input['options']     ?? [];

$timeout         = max(1, min(30, (int) ($options['timeout']          ?? 5)));
$do_portscan     = !empty($options['port_scan']);
$force_ssh       = !empty($options['force_ssh']);
$scan_ports      = $options['ports']           ?? [22, 23, 80, 443, 8080, 8291, 2000, 8728];
$discovery_mode  = $options['discovery_mode']  ?? 'ping_tcp'; // ping_tcp | ping_only | tcp_only
$discovery_ports = $options['discovery_ports'] ?? [22, 80, 443, 8291, 23];

$result = [
    'ip'         => $ip,
    'ping'       => ['alive' => false, 'latency_ms' => null, 'alive_method' => 'none'],
    'ports'      => [],
    'ssh'        => ['connected' => false, 'banner' => null, 'auth' => false],
    'data'       => [],
    'raw_output' => [],
    'error'      => null,
];

if (!$ip) {
    $result['error'] = 'No IP provided';
    echo json_encode($result);
    exit;
}

/**
 * Probe one TCP port. Returns 'open', 'closed', or 'filtered'.
 *
 * 'open'     — connection accepted (service listening)
 * 'closed'   — ECONNREFUSED (errno 111/61): host is UP, no service on this port
 * 'filtered' — timeout or other error: state is ambiguous
 */
function probe_tcp(string $ip, int $port, float $connect_timeout = 1.0): string
{
    $fp = @fsockopen('tcp://' . $ip, $port, $errno, $errstr, $connect_timeout);
    if (is_resource($fp)) {
        fclose($fp);
        return 'open';
    }
    // errno 111 = ECONNREFUSED (Linux), 61 = ECONNREFUSED (macOS/BSD)
    // Both mean the host is alive but no service is listening on this port.
    if ($errno === 111 || $errno === 61) {
        return 'closed';
    }
    return 'filtered';
}

// ── Phase 1: ICMP ping ────────────────────────────────────────────────────────
if ($discovery_mode === 'ping_tcp' || $discovery_mode === 'ping_only') {
    $ping_lines = [];
    exec('ping -c1 -W1 ' . escapeshellarg($ip) . ' 2>/dev/null', $ping_lines, $ping_exit);

    if ($ping_exit === 0) {
        $result['ping']['alive']        = true;
        $result['ping']['alive_method'] = 'icmp';
        foreach ($ping_lines as $line) {
            if (preg_match('/time[=<]\s*(\d+\.?\d*)\s*ms/i', $line, $m)) {
                $result['ping']['latency_ms'] = (float) $m[1];
                break;
            }
        }
    }
}

// ── Phase 1b: TCP discovery fallback ─────────────────────────────────────────
// Runs when ICMP is blocked/failed and mode allows TCP probing,
// or when discovery_mode is 'tcp_only' (ICMP skipped entirely).
if (!$result['ping']['alive']
    && ($discovery_mode === 'ping_tcp' || $discovery_mode === 'tcp_only'))
{
    foreach ((array) $discovery_ports as $dport) {
        $dport = (int) $dport;
        $state = probe_tcp($ip, $dport, 1.0);

        // Cache the result to avoid duplicate probes during port scan
        $result['ports'][(string) $dport] = $state;

        if ($state === 'open' || $state === 'closed') {
            // Definitely alive — open = accepted, closed = RST'd us
            $result['ping']['alive']        = true;
            $result['ping']['alive_method'] = 'tcp:' . $dport . ':' . $state;
            break;
        }
        // 'filtered' = timeout, ambiguous — try next discovery port
    }
}

// ── Phase 2: Port scan ────────────────────────────────────────────────────────
if ($do_portscan) {
    $scan_timeout = (float) min($timeout, 3);
    foreach ((array) $scan_ports as $port) {
        $port = (int) $port;
        $key  = (string) $port;
        if (isset($result['ports'][$key])) {
            continue; // Already probed during TCP discovery — reuse result
        }
        $result['ports'][$key] = probe_tcp($ip, $port, $scan_timeout);
    }
}

// ── Phase 3: SSH ──────────────────────────────────────────────────────────────
$do_ssh = !empty($credentials) && ($result['ping']['alive'] || $force_ssh);

if ($do_ssh) {
    $banner_port = (int) (($credentials[0] ?? [])['port'] ?? 22);

    // Grab SSH banner — also confirms the SSH port is open before phpseclib attempts auth
    $fp = @fsockopen('tcp://' . $ip, $banner_port, $errno, $errstr, 2.0);
    if ($fp) {
        $result['ssh']['connected'] = true; // SSH port is reachable
        stream_set_timeout($fp, 2);
        $banner = fgets($fp, 256);
        fclose($fp);
        if ($banner !== false && trim($banner) !== '') {
            $result['ssh']['banner'] = trim($banner);
        }
        // Record port open state if not already cached
        $bkey = (string) $banner_port;
        if (!isset($result['ports'][$bkey])) {
            $result['ports'][$bkey] = 'open';
        }
    }

    // Try credentials in order
    $authenticated = false;
    $ssh           = null;

    foreach ($credentials as $cred) {
        $ssh_port = (int) ($cred['port'] ?? 22);
        $username = $cred['username'] ?? 'admin';
        $password = $cred['password'] ?? '';

        try {
            $ssh = new \phpseclib3\Net\SSH2($ip, $ssh_port, $timeout);
            if ($ssh->login($username, $password)) {
                $authenticated              = true;
                $result['ssh']['connected'] = true;
                $result['ssh']['auth']      = true;
                break;
            }
            // Login returned false (wrong creds) — try next
            try { $ssh->disconnect(); } catch (\Exception $e2) {}
            $ssh = null;
        } catch (\Exception $e) {
            try { if ($ssh) $ssh->disconnect(); } catch (\Exception $e2) {}
            $ssh = null;
            // Connection refused / timeout — no point trying more credentials
            if (stripos($e->getMessage(), 'unable to connect') !== false
                || stripos($e->getMessage(), 'connection refused') !== false
                || stripos($e->getMessage(), 'timed out') !== false) {
                $result['error'] = 'SSH: ' . $e->getMessage();
                break;
            }
        }
    }

    if (!$authenticated && !$result['error']) {
        $result['error'] = $result['ssh']['connected']
            ? 'Authentication failed with all credentials'
            : 'SSH connection failed';
    }

    // ── Execute commands ──────────────────────────────────────────────────────
    if ($authenticated && $ssh) {
        foreach ($commands as $cmd) {
            $key     = $cmd['key']     ?? ('cmd_' . md5($cmd['command'] ?? ''));
            $command = $cmd['command'] ?? '';
            if (!$command) continue;

            try {
                $out = $ssh->exec($command);
                $result['raw_output'][$key] = trim((string) $out);
            } catch (\Exception $e) {
                $result['raw_output'][$key] = '';
            }
        }

        try { $ssh->disconnect(); } catch (\Exception $e) {}

        $result['data'] = parse_command_outputs($result['raw_output'], $commands);
    }
}

echo json_encode($result);

// ── Output parsers ────────────────────────────────────────────────────────────

function parse_command_outputs(array $raw, array $commands): array
{
    $data = [];

    foreach ($commands as $cmd) {
        $key    = $cmd['key']    ?? ('cmd_' . md5($cmd['command'] ?? ''));
        $parser = $cmd['parser'] ?? 'raw';
        $text   = $raw[$key]     ?? '';

        switch ($parser) {

            case 'mikrotik_identity':
                // /system identity print → "name: Router1"
                if (preg_match('/name:\s*(.+)/i', $text, $m)) {
                    $data['identity'] = trim($m[1]);
                } else {
                    $data['identity'] = trim($text);
                }
                break;

            case 'mikrotik_resource':
                // /system resource print — key: value lines
                foreach (explode("\n", $text) as $line) {
                    $line = trim($line);
                    if (preg_match('/^version:\s*(.+)/i', $line, $m))       $data['version']      = trim($m[1]);
                    if (preg_match('/^uptime:\s*(.+)/i', $line, $m))        $data['uptime']       = trim($m[1]);
                    if (preg_match('/^cpu-load:\s*(.+)/i', $line, $m))      $data['cpu_load']     = trim($m[1]);
                    if (preg_match('/^free-memory:\s*(.+)/i', $line, $m))   $data['free_memory']  = trim($m[1]);
                    if (preg_match('/^total-memory:\s*(.+)/i', $line, $m))  $data['total_memory'] = trim($m[1]);
                    if (preg_match('/^board-name:\s*(.+)/i', $line, $m))    $data['model']        = trim($m[1]);
                    if (preg_match('/^platform:\s*(.+)/i', $line, $m))      $data['platform']     = trim($m[1]);
                    if (preg_match('/^cpu:\s*(.+)/i', $line, $m))           $data['cpu']          = trim($m[1]);
                    if (preg_match('/^architecture-name:\s*(.+)/i', $line, $m)) $data['arch']     = trim($m[1]);
                    if (preg_match('/^bad-blocks:\s*(.+)/i', $line, $m))    $data['bad_blocks']   = trim($m[1]);
                }
                break;

            case 'mikrotik_routerboard':
                // /system routerboard print
                foreach (explode("\n", $text) as $line) {
                    $line = trim($line);
                    if (preg_match('/^model:\s*(.+)/i', $line, $m))            $data['rb_model']   = trim($m[1]);
                    if (preg_match('/^serial-number:\s*(.+)/i', $line, $m))    $data['serial']     = trim($m[1]);
                    if (preg_match('/^current-firmware:\s*(.+)/i', $line, $m)) $data['current_fw'] = trim($m[1]);
                    if (preg_match('/^upgrade-firmware:\s*(.+)/i', $line, $m)) $data['upgrade_fw'] = trim($m[1]);
                    if (preg_match('/^firmware-type:\s*(.+)/i', $line, $m))    $data['fw_type']    = trim($m[1]);
                    if (preg_match('/^routerboard:\s*(.+)/i', $line, $m))      $data['is_rb']      = trim($m[1]);
                }
                break;

            case 'hostname':
                $data['hostname'] = trim($text);
                break;

            case 'uname':
                $data['os_info'] = trim($text);
                break;

            case 'raw':
            default:
                // Store as-is under the command key so the detail panel can show it
                break;
        }
    }

    return $data;
}
