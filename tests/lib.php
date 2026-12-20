<?php
/**
 * Zero-dependency test harness for NCC.
 * Usage: define tests with test('name', fn). Assertions throw on failure.
 * Run all via `php tests/run.php`.
 */
$GLOBALS['__tests_run'] = 0;
$GLOBALS['__tests_failed'] = 0;

function test(string $name, callable $fn): void {
    $GLOBALS['__tests_run']++;
    try {
        $fn();
        fwrite(STDOUT, "PASS  {$name}\n");
    } catch (\Throwable $e) {
        $GLOBALS['__tests_failed']++;
        fwrite(STDOUT, "FAIL  {$name}\n      {$e->getMessage()}\n");
    }
}

function assert_true($cond, string $msg = 'expected true'): void {
    if (!$cond) throw new \Exception($msg);
}

function assert_eq($expected, $actual, string $msg = ''): void {
    if ($expected !== $actual) {
        $e = var_export($expected, true);
        $a = var_export($actual, true);
        throw new \Exception(($msg ? $msg . ' — ' : '') . "expected {$e}, got {$a}");
    }
}

function assert_contains(array $haystack, $needle, string $msg = ''): void {
    if (!in_array($needle, $haystack, true)) {
        throw new \Exception(($msg ? $msg . ' — ' : '') . 'value not found in array');
    }
}

/** Fresh in-memory DB with all migrations applied (no app config needed). */
function fresh_db(): SQLite3 {
    require_once __DIR__ . '/../includes/db.php';
    $db = new SQLite3(':memory:');
    run_migrations($db);
    // Shared with helpers whose interface takes no SQLite3 parameter.
    $GLOBALS['__ncc_test_db'] = $db;
    return $db;
}

/**
 * Run the root n8n helper unprivileged against the working-tree catalog.
 * Used only by tests: validate/catalog_hash/--selftest never require root.
 */
function n8n_helper_run(?array $payload, array $env = [], array $args = []): array {
    $helper = realpath(__DIR__ . '/../deploy/n8n/ncc-n8n-config');
    if ($helper === false) {
        return ['ok' => false, 'error' => 'helper not found'];
    }
    $cmd = array_merge(['python3', $helper], $args);
    $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = @proc_open($cmd, $spec, $pipes, null, array_merge(getenv(), $env));
    if (!is_resource($proc)) {
        return ['ok' => false, 'error' => 'could not start helper'];
    }
    if ($payload !== null) {
        fwrite($pipes[0], json_encode($payload));
    }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $decoded = json_decode(trim((string)$out), true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'unexpected helper output: ' . trim((string)$out . ' ' . (string)$err)];
    }
    return $decoded;
}
