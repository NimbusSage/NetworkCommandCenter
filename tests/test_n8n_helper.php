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
