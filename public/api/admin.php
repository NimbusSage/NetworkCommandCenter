<?php
/**
 * Admin Panel API
 *
 * Actions:
 *   GET  get_log_sources  — list available log files with labels and metadata
 *   GET  get_logs         — read, parse, and filter last N lines of a log file
 *   GET  get_system_info  — PHP/server info for the overview cards
 *   POST clear_ncc_log    — truncate the NCC app log (CSRF required)
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
header('Content-Type: application/json');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
require_permission_api('logs.view');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
}

$action = $_GET['action'] ?? '';

// ── Helpers ────────────────────────────────────────────────────────────────────

/**
 * Read the last $n lines of a file efficiently using tail(1), falling back to
 * file() on systems without tail. Returns lines oldest-first.
 */
function adm_tail(string $file, int $n): array {
    if (!file_exists($file) || !is_readable($file)) return [];
    $out = @shell_exec('tail -n ' . (int)$n . ' ' . escapeshellarg($file) . ' 2>/dev/null');
    if ($out !== null) {
        $lines = explode("\n", rtrim($out, "\n"));
        return array_values(array_filter($lines, fn($l) => $l !== ''));
    }
    $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    return $lines !== false ? array_slice($lines, -$n) : [];
}

// ── Log parsers ────────────────────────────────────────────────────────────────

function adm_parse_ncc(string $line): array {
    static $rx = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] \[([A-Z]+)\] \[([a-z_]+)\] (.+)$/';
    if (!preg_match($rx, $line, $m)) {
        return ['raw' => $line, 'timestamp' => '', 'level' => 'INFO', 'category' => '', 'message' => $line];
    }
    return ['raw' => $line, 'timestamp' => $m[1], 'level' => $m[2], 'category' => $m[3], 'message' => $m[4]];
}

function adm_parse_nginx_access(string $line): array {
    static $rx = '/^(\S+) \S+ \S+ \[([^\]]+)\] "(\w+) ([^\s"]+)[^"]*" (\d+) (\d+)/';
    if (!preg_match($rx, $line, $m)) {
        return ['raw' => $line, 'timestamp' => '', 'level' => 'INFO', 'category' => 'access', 'message' => $line];
    }
    $status = (int)$m[5];
    $level  = $status >= 500 ? 'ERROR' : ($status >= 400 ? 'WARN' : ($status >= 300 ? 'INFO' : 'OK'));
    // Parse nginx timestamp: 25/Nov/2024:10:00:00 +0000
    $ts = '';
    if (preg_match('/(\d+)\/(\w+)\/(\d+):(\d{2}:\d{2}:\d{2})/', $m[2], $t)) {
        $mon = ['Jan'=>'01','Feb'=>'02','Mar'=>'03','Apr'=>'04','May'=>'05','Jun'=>'06',
                'Jul'=>'07','Aug'=>'08','Sep'=>'09','Oct'=>'10','Nov'=>'11','Dec'=>'12'];
        $ts = "{$t[3]}-" . ($mon[$t[2]] ?? '01') . "-{$t[1]} {$t[4]}";
    }
    return [
        'raw'       => $line,
        'timestamp' => $ts,
        'level'     => $level,
        'category'  => 'access',
        'message'   => "{$m[3]} {$m[4]}",
        'ip'        => $m[1],
        'method'    => $m[3],
        'path'      => $m[4],
        'status'    => $status,
        'bytes'     => (int)$m[6],
    ];
}

function adm_parse_nginx_error(string $line): array {
    static $rx = '/^(\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}:\d{2}) \[(\w+)\] \d+#\d+: (.+)$/';
    if (!preg_match($rx, $line, $m)) {
        return ['raw' => $line, 'timestamp' => '', 'level' => 'ERROR', 'category' => 'nginx', 'message' => $line];
    }
    $lvl_map = ['error'=>'ERROR','crit'=>'ERROR','alert'=>'ERROR','emerg'=>'ERROR',
                'warn'=>'WARN','notice'=>'INFO','info'=>'INFO','debug'=>'DEBUG'];
    return [
        'raw'       => $line,
        'timestamp' => str_replace('/', '-', substr($m[1], 0, 10)) . substr($m[1], 10),
        'level'     => $lvl_map[strtolower($m[2])] ?? 'INFO',
        'category'  => 'nginx',
        'message'   => $m[3],
    ];
}

function adm_parse_phpfpm(string $line): array {
    static $rx = '/^\[(\d{2}-\w{3}-\d{4} \d{2}:\d{2}:\d{2})\] ([A-Z]+): (.+)$/';
    if (!preg_match($rx, $line, $m)) {
        return ['raw' => $line, 'timestamp' => '', 'level' => 'INFO', 'category' => 'php-fpm', 'message' => $line];
    }
    $lvl_map = ['ERROR'=>'ERROR','WARNING'=>'WARN','NOTICE'=>'INFO','DEBUG'=>'DEBUG'];
    // Parse: 25-Nov-2024 10:00:00
    $ts = '';
    if (preg_match('/(\d{2})-(\w{3})-(\d{4}) (\d{2}:\d{2}:\d{2})/', $m[1], $t)) {
        $mon = ['Jan'=>'01','Feb'=>'02','Mar'=>'03','Apr'=>'04','May'=>'05','Jun'=>'06',
                'Jul'=>'07','Aug'=>'08','Sep'=>'09','Oct'=>'10','Nov'=>'11','Dec'=>'12'];
        $ts = "{$t[3]}-" . ($mon[$t[2]] ?? '01') . "-{$t[1]} {$t[4]}";
    }
    return [
        'raw'       => $line,
        'timestamp' => $ts,
        'level'     => $lvl_map[$m[2]] ?? 'INFO',
        'category'  => 'php-fpm',
        'message'   => $m[3],
    ];
}

/**
 * Locate PHP-FPM log files using multiple detection strategies so the path is
 * found automatically regardless of distro, PHP version, or FPM config choices.
 *
 * Strategy order (highest to lowest confidence):
 *   1. Construct path from the running PHP version (exact match on Debian/Ubuntu)
 *   2. Parse PHP-FPM main config files for the error_log directive
 *   3. Parse PHP-FPM pool configs for php_admin_value[error_log]
 *   4. Glob common fallback patterns (covers RHEL, Arch, custom builds)
 *
 * Returns de-duplicated array of paths that actually exist and are readable.
 */
function adm_find_phpfpm_logs(): array {
    $found = [];
    $seen  = [];

    $add = static function (string $raw) use (&$found, &$seen): void {
        $path = trim($raw);
        if ($path === '') return;
        // Resolve symlinks so we don't add the same file twice
        $real = realpath($path) ?: $path;
        if (isset($seen[$real])) return;
        $seen[$real] = true;
        if (file_exists($path) && is_readable($path)) {
            $found[] = $path;
        }
    };

    // ── 1. Running PHP version → Debian/Ubuntu conventional path ─────────────
    $ver = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    $add("/var/log/php{$ver}-fpm.log");

    // ── 2. PHP-FPM main config: look for "error_log = ..." ───────────────────
    $main_confs = array_unique(array_merge(
        glob("/etc/php/{$ver}/fpm/php-fpm.conf") ?: [],  // Debian versioned
        glob('/etc/php/*/fpm/php-fpm.conf')       ?: [],  // all Debian versions
        glob('/etc/php-fpm.conf')                  ?: [],  // RHEL / generic
        glob('/etc/php-fpm.d/../php-fpm.conf')     ?: []
    ));
    foreach ($main_confs as $conf) {
        if (!is_readable($conf)) continue;
        foreach (file($conf, FILE_IGNORE_NEW_LINES) ?: [] as $ln) {
            // Matches:  error_log = /var/log/php8.2-fpm.log
            if (preg_match('/^\s*error_log\s*=\s*(.+)$/', $ln, $m)) {
                $add($m[1]);
            }
        }
    }

    // ── 3. PHP-FPM pool configs: per-pool error_log override ─────────────────
    $pool_confs = array_unique(array_merge(
        glob("/etc/php/{$ver}/fpm/pool.d/*.conf") ?: [],
        glob('/etc/php/*/fpm/pool.d/*.conf')       ?: [],
        glob('/etc/php-fpm.d/*.conf')              ?: []   // RHEL
    ));
    foreach ($pool_confs as $conf) {
        if (!is_readable($conf)) continue;
        foreach (file($conf, FILE_IGNORE_NEW_LINES) ?: [] as $ln) {
            // Matches:  php_admin_value[error_log] = /var/log/...
            if (preg_match('/^\s*php_admin_value\s*\[error_log\]\s*=\s*(.+)$/', $ln, $m)) {
                $add($m[1]);
            }
        }
    }

    // ── 4. Glob fallback patterns (RHEL, Arch, custom) ───────────────────────
    foreach ([
        '/var/log/php*-fpm.log',
        '/var/log/php-fpm.log',
        '/var/log/php-fpm/error.log',
        '/var/log/php-fpm/www-error.log',
        '/var/log/php/error.log',
    ] as $pat) {
        foreach (glob($pat) ?: [] as $f) {
            $add($f);
        }
    }

    return $found;
}

/**
 * Detect available log sources. Returns array of source descriptors.
 */
function adm_get_sources(): array {
    $ncc_path = ncc_log_path();
    $sources  = [];

    // NCC App log — always first
    $sources[] = [
        'id'        => 'ncc_app',
        'label'     => 'NCC App Log',
        'path'      => $ncc_path,
        'type'      => 'ncc',
        'exists'    => file_exists($ncc_path),
        'size'      => file_exists($ncc_path) ? filesize($ncc_path) : 0,
        'clearable' => true,
    ];

    $nginx_logs = [
        ['id' => 'nginx_error',  'label' => 'Nginx Error Log',  'path' => '/var/log/nginx/error.log',  'type' => 'nginx_error'],
        ['id' => 'nginx_access', 'label' => 'Nginx Access Log', 'path' => '/var/log/nginx/access.log', 'type' => 'nginx_access'],
    ];
    foreach ($nginx_logs as $s) {
        $s['exists']    = file_exists($s['path']) && is_readable($s['path']);
        $s['size']      = $s['exists'] ? filesize($s['path']) : 0;
        $s['clearable'] = false;
        $sources[] = $s;
    }

    // PHP-FPM log — multi-strategy detection
    foreach (adm_find_phpfpm_logs() as $fp) {
        $name = basename($fp, '.log');
        $sources[] = [
            'id'        => 'phpfpm_' . preg_replace('/[^a-z0-9]/', '_', $name),
            'label'     => 'PHP-FPM Log (' . $name . ')',
            'path'      => $fp,
            'type'      => 'phpfpm',
            'exists'    => is_readable($fp),
            'size'      => is_readable($fp) ? filesize($fp) : 0,
            'clearable' => false,
        ];
    }

    return $sources;
}

// ── Router ─────────────────────────────────────────────────────────────────────

try {
    switch ($action) {

        case 'get_log_sources': {
            echo json_encode(['sources' => adm_get_sources()]);
            break;
        }

        case 'get_logs': {
            $source_id = $_GET['source']  ?? 'ncc_app';
            $lines     = min(5000, max(50, (int)($_GET['lines'] ?? 500)));
            $level     = $_GET['level']   ?? 'all';
            $search    = trim($_GET['search'] ?? '');

            // Find source descriptor
            $sources = adm_get_sources();
            $src = null;
            foreach ($sources as $s) {
                if ($s['id'] === $source_id) { $src = $s; break; }
            }
            if (!$src) throw new InvalidArgumentException('Unknown log source.');
            if (!$src['exists']) {
                echo json_encode(['entries' => [], 'total_lines' => 0, 'source' => $src]);
                break;
            }

            $raw_lines = adm_tail($src['path'], $lines);

            // Parse each line according to source type
            $parser = match($src['type']) {
                'ncc'          => 'adm_parse_ncc',
                'nginx_access' => 'adm_parse_nginx_access',
                'nginx_error'  => 'adm_parse_nginx_error',
                'phpfpm'       => 'adm_parse_phpfpm',
                default        => fn($l) => ['raw' => $l, 'timestamp' => '', 'level' => 'INFO', 'category' => '', 'message' => $l],
            };

            $entries = [];
            foreach ($raw_lines as $line) {
                $e = $parser($line);

                // Level filter
                if ($level !== 'all') {
                    $lvl = strtolower($e['level']);
                    $pass = match($level) {
                        'error' => in_array($lvl, ['error']),
                        'warn'  => in_array($lvl, ['error', 'warn']),
                        'info'  => in_array($lvl, ['error', 'warn', 'info', 'ok']),
                        default => true,
                    };
                    if (!$pass) continue;
                }

                // Search filter (case-insensitive on raw line)
                if ($search !== '' && stripos($e['raw'], $search) === false) continue;

                $entries[] = $e;
            }

            // Newest-first for display
            $entries = array_reverse($entries);

            echo json_encode([
                'entries'     => $entries,
                'total_lines' => count($raw_lines),
                'filtered'    => count($entries),
                'source'      => $src,
            ]);
            break;
        }

        case 'get_system_info': {
            // PHP info
            $php_ver    = PHP_VERSION;
            $mem_limit  = ini_get('memory_limit');

            // System RAM from /proc/meminfo
            $mem_total_kb = 0;
            $mem_free_kb  = 0;
            $mem_avail_kb = 0;
            if (is_readable('/proc/meminfo')) {
                foreach (file('/proc/meminfo', FILE_IGNORE_NEW_LINES) as $ln) {
                    if (preg_match('/^MemTotal:\s+(\d+)\s+kB/', $ln, $m))     $mem_total_kb = (int)$m[1];
                    if (preg_match('/^MemFree:\s+(\d+)\s+kB/', $ln, $m))      $mem_free_kb  = (int)$m[1];
                    if (preg_match('/^MemAvailable:\s+(\d+)\s+kB/', $ln, $m)) $mem_avail_kb = (int)$m[1];
                }
            }

            // Disk free for log directory
            $log_dir    = dirname(ncc_log_path());
            $disk_free  = @disk_free_space($log_dir) ?: 0;
            $disk_total = @disk_total_space($log_dir) ?: 0;

            // NCC log info
            $log_path = ncc_log_path();
            $log_size = file_exists($log_path) ? filesize($log_path) : 0;

            echo json_encode([
                'php_version'   => $php_ver,
                'memory_limit'  => $mem_limit,
                'ram_total_kb'  => $mem_total_kb,
                'ram_free_kb'   => $mem_free_kb,
                'ram_avail_kb'  => $mem_avail_kb,
                'disk_free'     => $disk_free,
                'disk_total'    => $disk_total,
                'log_path'      => $log_path,
                'log_size'      => $log_size,
            ]);
            break;
        }

        case 'clear_ncc_log': {
            api_require_method('POST');
            $path = ncc_log_path();
            if (file_exists($path)) {
                file_put_contents($path, '');
                ncc_log('INFO', 'system', 'NCC app log cleared by ' . get_current_user_name());
            }
            echo json_encode(['success' => true]);
            break;
        }

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Unknown action.']);
    }

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (\Throwable $e) {
    api_log_exception($e, 'admin');
    http_response_code(500);
    echo json_encode(['error' => 'Request failed.']);
}
