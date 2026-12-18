<?php
/**
 * NCC Application Logger
 *
 * Writes structured log entries to /var/log/ncc/app.log.
 * If that directory is not writable, uses a private per-UID directory under
 * the system temp dir (0700) rather than a predictable shared file name.
 */

function ncc_log_path(): string {
    static $path = null;
    if ($path === null) {
        $preferred = '/var/log/ncc/app.log';
        $dir = dirname($preferred);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            $path = $preferred;
        } else {
            $fallbackDir = rtrim(sys_get_temp_dir(), '/') . '/ncc-log-' . getmyuid();
            if (!is_dir($fallbackDir)) {
                @mkdir($fallbackDir, 0700, true);
            }
            $owned = is_dir($fallbackDir) && is_writable($fallbackDir)
                && (!function_exists('posix_geteuid') || @fileowner($fallbackDir) === posix_geteuid());
            $path = $owned ? $fallbackDir . '/app.log' : '';
        }
    }
    return $path;
}

/**
 * Write a log entry.
 *
 * @param string $level    'ERROR' | 'WARN' | 'INFO'
 * @param string $category Short tag: 'uisp', 'auth', 'bgp', 'push', 'alert', 'system', 'migration'
 * @param string $message  Human-readable description
 * @param array  $context  Optional key→value pairs serialised as JSON on the same line
 */
function ncc_log(string $level, string $category, string $message, array $context = []): void {
    $ts   = date('Y-m-d H:i:s');
    $ctx  = empty($context) ? '' : ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $line = "[$ts] [$level] [$category] $message$ctx" . PHP_EOL;
    $path = ncc_log_path();
    if ($path === '') {
        error_log(rtrim($line));
        return;
    }
    $isNew = !file_exists($path);
    if (@file_put_contents($path, $line, FILE_APPEND | LOCK_EX) === false) {
        error_log(rtrim($line));
    } elseif ($isNew) {
        @chmod($path, 0600);
    }
}
