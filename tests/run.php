<?php
require_once __DIR__ . '/lib.php';
foreach (glob(__DIR__ . '/test_*.php') as $file) {
    require $file;
}
$run = $GLOBALS['__tests_run'];
$failed = $GLOBALS['__tests_failed'];
fwrite(STDOUT, "\n{$run} run, {$failed} failed\n");
if ($failed > 0) { fwrite(STDOUT, "FAILURES\n"); exit(1); }
fwrite(STDOUT, "ALL PASS\n");
exit(0);
