<?php
/**
 * BGP Peer Identification - Server-Sent Events Stream
 *
 * Reads IPs + concurrency stored in the session by prepare_identify,
 * then spawns parallel worker processes (bgp_identify_worker.php) —
 * up to $concurrency at a time — to SSH each peer and run:
 *   :put [/system identity get name]
 *
 * Results stream back as SSE events the moment each worker finishes,
 * so the UI updates in real-time regardless of completion order.
 *
 * Not buffered by nginx (X-Accel-Buffering: no), so each event is
 * delivered immediately even on large peer lists.
 */

require_once __DIR__ . '/../../includes/bootstrap.php';

// Auth check
if (!is_logged_in()) {
    http_response_code(401);
    exit;
}
if (!user_can('tools.bgp')) {
    http_response_code(403);
    exit;
}

// SSE headers
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');
header('Connection: keep-alive');

// Kill all output buffering so flush() actually works
while (ob_get_level()) {
    ob_end_clean();
}
ini_set('output_buffering', 'off');
set_time_limit(0);

function sse(array $data): void {
    echo 'data: ' . json_encode($data) . "\n\n";
    flush();
}

// Pull IPs + concurrency from session and release the lock immediately so
// the session isn't held open for the entire duration of the stream
$ips         = $_SESSION['bgp_identify_ips']         ?? [];
$concurrency = max(1, min(50, (int) ($_SESSION['bgp_identify_concurrency'] ?? 25)));
unset($_SESSION['bgp_identify_ips'], $_SESSION['bgp_identify_concurrency']);
session_write_close();

if (empty($ips)) {
    sse(['type' => 'error', 'message' => 'No peers queued for identification. Collect peers first.']);
    exit;
}

$db = get_db();

// Load SSH credentials
$credentials = [];
$result      = $db->query('SELECT ssh_user, password_encrypted FROM ssh_passwords ORDER BY sort_order, id');
while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
    $credentials[] = [
        'user' => $row['ssh_user'],
        'pass' => decrypt_value($row['password_encrypted']),
    ];
}

if (empty($credentials)) {
    sse(['type' => 'error', 'message' => 'No SSH credentials configured.']);
    exit;
}

// Respect the server admin's max concurrency cap from config
$config      = get_config();
$max_allowed = max(1, (int) ($config['max_identify_concurrency'] ?? 50));
$concurrency = min($concurrency, $max_allowed);

$timeout     = 5;
$total       = count($ips);
$worker_path = __DIR__ . '/bgp_identify_worker.php';

/**
 * Find a usable PHP CLI binary.
 * In PHP-FPM context PHP_BINARY is the FPM daemon, not the CLI interpreter.
 */
function find_php_cli(): string {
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

$php_bin = find_php_cli();

sse(['type' => 'start', 'total' => $total, 'concurrency' => $concurrency]);

// ---- Parallel worker pool -----------------------------------------------
//
// We maintain a sliding window of $concurrency concurrent workers.
// Each worker handles exactly one IP: parent writes JSON to worker stdin,
// worker SSHes, writes JSON result to stdout, then exits.
// We use stream_select() to detect when a worker's stdout pipe is readable
// (i.e. the worker has written its result and is done), then immediately
// emit the SSE event and free that slot for the next pending IP.

$pending   = $ips;   // IPs still waiting to be started
$workers   = [];     // currently running workers
$started   = 0;      // total workers spawned so far
$completed = 0;      // total results received so far

while ($completed < $total) {

    // Fill the pool up to the configured concurrency limit
    while (count($workers) < $concurrency && !empty($pending)) {
        $ip = array_shift($pending);
        $started++;

        $spec = [
            0 => ['pipe', 'r'],  // stdin  — parent writes credential JSON here
            1 => ['pipe', 'w'],  // stdout — worker writes its JSON result here
            2 => ['pipe', 'w'],  // stderr — discarded
        ];

        $proc = proc_open([$php_bin, $worker_path], $spec, $pipes);

        if (!is_resource($proc)) {
            // Worker failed to spawn — emit error immediately and skip
            sse([
                'type'     => 'result',
                'ip'       => $ip,
                'index'    => $started,
                'total'    => $total,
                'status'   => 'error',
                'identity' => null,
                'error'    => 'Failed to spawn worker process',
            ]);
            $completed++;
            continue;
        }

        // Send credentials + IP to the worker via its stdin, then close so
        // the worker's stream_get_contents(STDIN) returns
        fwrite($pipes[0], json_encode([
            'ip'          => $ip,
            'credentials' => $credentials,
            'timeout'     => $timeout,
        ]));
        fclose($pipes[0]);
        fclose($pipes[2]);  // discard stderr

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

    // Wait up to 0.2 s for any worker stdout to become readable
    $read   = array_column($workers, 'pipe');
    $write  = null;
    $except = null;
    @stream_select($read, $write, $except, 0, 200000);

    // Read available data from every worker; emit SSE for any that finished
    foreach ($workers as $k => &$w) {
        $chunk = fread($w['pipe'], 8192);
        if ($chunk !== false && $chunk !== '') {
            $w['buf'] .= $chunk;
        }

        if (feof($w['pipe'])) {
            // Pipe closed — worker has written its full result
            $data = json_decode($w['buf'], true);
            sse([
                'type'     => 'result',
                'ip'       => $w['ip'],
                'index'    => $w['index'],
                'total'    => $total,
                'status'   => $data['status']   ?? 'error',
                'identity' => $data['identity'] ?? null,
                'error'    => $data['error']    ?? null,
            ]);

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
