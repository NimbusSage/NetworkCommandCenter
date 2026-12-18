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
    return $db;
}
