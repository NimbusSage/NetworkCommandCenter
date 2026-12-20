<?php
require_once __DIR__ . '/../includes/n8n_catalog.php';
require_once __DIR__ . '/../includes/n8n_ui.php';

test('setting row escapes values and disables locked entries', function () {
    $cat = n8n_catalog();
    $html = n8n_render_setting_row($cat['N8N_LOG_LEVEL'], 'warn', true);
    assert_true(str_contains($html, 'data-n8n-key="N8N_LOG_LEVEL"'));
    assert_true(str_contains($html, 'selected'));
    $locked = n8n_render_setting_row($cat['N8N_ENCRYPTION_KEY'], '', true);
    assert_true(str_contains($locked, 'disabled'));
    assert_true(!str_contains($locked, 'type="text"'));
});

test('setting row escapes hostile current values', function () {
    $cat = n8n_catalog();
    $html = n8n_render_setting_row($cat['N8N_METRICS_PREFIX'], '"><script>x</script>', true);
    assert_true(!str_contains($html, '<script>'));
    assert_true(str_contains($html, '&lt;script&gt;'));
});

test('setting group renders its rows and respects tier gating', function () {
    $html = n8n_render_group('security', ['N8N_SECURE_COOKIE' => 'true'], false);
    assert_true(str_contains($html, 'data-n8n-key="N8N_SECURE_COOKIE"'));
    assert_true(str_contains($html, 'data-n8n-key="N8N_BLOCK_FILE_ACCESS_TO_N8N_FILES"'));
    $safeOnly = substr($html, strpos($html, 'data-n8n-key="N8N_BLOCK_FILE_ACCESS_TO_N8N_FILES"') - 200, 400);
    assert_true(str_contains($safeOnly, 'disabled'), 'advanced rows must be disabled without the advanced permission');
});

test('node grid keeps n8n defaults checked', function () {
    $on = n8n_node_grid_checked('');
    assert_true($on['n8n-nodes-base.executeCommand']);
    assert_true($on['n8n-nodes-base.localFileTrigger']);
    $custom = n8n_node_grid_checked('["n8n-nodes-base.readWriteFile"]');
    assert_true($custom['n8n-nodes-base.readWriteFile']);
    assert_true(!$custom['n8n-nodes-base.executeCommand'], 'custom list replaces defaults');
});
