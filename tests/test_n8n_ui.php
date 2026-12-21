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

test('integrations page loads n8n render helpers before n8n partials', function () {
    $src = file_get_contents(__DIR__ . '/../public/integrations.php');
    $uiInclude = strpos($src, "includes/n8n_ui.php");
    $firstPartial = strpos($src, "partials/n8n/runtime.php");
    assert_true($uiInclude !== false, 'integrations.php must include includes/n8n_ui.php');
    assert_true($firstPartial !== false, 'runtime partial must be present');
    assert_true($uiInclude < $firstPartial, 'n8n UI helpers must be included before partials render');
});

test('packages partial renders catalog package settings', function () {
    $n8n_values = ['N8N_COMMUNITY_PACKAGES_ENABLED' => 'false'];
    $n8n_can_advanced = true;
    ob_start();
    require __DIR__ . '/../public/partials/n8n/packages.php';
    $html = (string)ob_get_clean();
    foreach (['N8N_COMMUNITY_PACKAGES_ENABLED', 'N8N_VERIFIED_PACKAGES_ENABLED', 'N8N_UNVERIFIED_PACKAGES_ENABLED', 'N8N_COMMUNITY_PACKAGES_PREVENT_LOADING', 'N8N_REINSTALL_MISSING_PACKAGES'] as $key) {
        assert_true(str_contains($html, 'data-n8n-key="' . $key . '"'), "missing package setting $key");
    }
    assert_true(str_contains($html, "N8NADMIN.save('packages')"));
});
