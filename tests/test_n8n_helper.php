<?php
require_once __DIR__ . '/../includes/n8n_catalog.php';

test('helper catalog hash matches PHP catalog hash', function () {
    $env = ['NCC_N8N_CATALOG' => realpath(__DIR__ . '/../deploy/n8n/n8n-settings.json')];
    $out = n8n_helper_run(['action' => 'catalog_hash'], $env);
    assert_true($out['ok'] ?? false, 'helper failed: ' . json_encode($out));
    assert_eq(n8n_catalog_hash(), $out['sha256']);
});

test('helper validate normalizes and rejects like PHP', function () {
    $env = ['NCC_N8N_CATALOG' => realpath(__DIR__ . '/../deploy/n8n/n8n-settings.json')];
    $ok = n8n_helper_run(['action' => 'validate', 'settings' => ['N8N_LOG_LEVEL' => 'DEBUG']], $env);
    assert_true($ok['ok'] ?? false, 'helper validate failed: ' . json_encode($ok));
    assert_eq('debug', $ok['normalized']['N8N_LOG_LEVEL']);

    $bad = n8n_helper_run(['action' => 'validate', 'settings' => ['N8N_ENCRYPTION_KEY' => 'x']], $env);
    assert_eq(false, $bad['ok']);

    $bad2 = n8n_helper_run(['action' => 'validate', 'settings' => ['NODE_OPTIONS' => '--require /tmp/x']], $env);
    assert_eq(false, $bad2['ok']);
});

test('helper selftest passes', function () {
    $env = ['NCC_N8N_CATALOG' => realpath(__DIR__ . '/../deploy/n8n/n8n-settings.json')];
    $out = n8n_helper_run(null, $env, ['--selftest']);
    assert_true($out['ok'] ?? false, 'selftest failed: ' . json_encode($out));
    assert_true(count($out['checks']) >= 4, 'expected at least 4 checks');
});

test('helper selftest covers environ parsing and masking', function () {
    $env = ['NCC_N8N_CATALOG' => realpath(__DIR__ . '/../deploy/n8n/n8n-settings.json')];
    $out = n8n_helper_run(null, $env, ['--selftest']);
    $names = array_column($out['checks'] ?? [], 'name');
    assert_contains($names, 'parse_environ');
    assert_contains($names, 'mask_changes');
    assert_contains($names, 'verify_effective_mismatch');
});

test('backup ids and update versions are validated', function () {
    assert_true(n8n_backup_id_valid('20261220T101500Z-a1b2c3'));
    foreach (['../etc/passwd', '2026/12/20', '', 'a' . str_repeat('b', 80)] as $bad) {
        assert_true(!n8n_backup_id_valid($bad), "expected id rejection: $bad");
    }
    assert_true(n8n_update_version_valid('2.50.15'));
    foreach (['latest', '^2.50.0', '2.50.15;id', ''] as $bad) {
        assert_true(!n8n_update_version_valid($bad), "expected version rejection: $bad");
    }
});

test('log lines sanitizer strips ansi escapes and control characters', function () {
    $out = n8n_log_lines_sanitize(["\x1b[31merror\x1b[0m line", "bad\x00byte", 'x' . str_repeat('y', 2100)]);
    assert_eq('error line', $out[0]);
    assert_eq('badbyte', $out[1]);
    assert_eq(2000, strlen($out[2]));
});
