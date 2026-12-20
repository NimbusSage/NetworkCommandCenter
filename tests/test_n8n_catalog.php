<?php
require_once __DIR__ . '/../includes/n8n_catalog.php';

test('catalog loads with unique keys and required fields', function () {
    $cat = n8n_catalog();
    assert_true(count($cat) >= 40, 'expected at least 40 settings, got ' . count($cat));
    foreach ($cat as $key => $e) {
        foreach (['group', 'label', 'help', 'type', 'tier'] as $f) {
            assert_true(array_key_exists($f, $e), "$key missing $f");
        }
        assert_true(in_array($e['type'], ['bool', 'enum', 'int', 'text', 'json', 'node_list'], true), "$key bad type");
        assert_true(n8n_catalog_tier_rank($e['tier']) >= 0, "$key bad tier");
    }
});

test('catalog marks locked keys and never validates them', function () {
    $cat = n8n_catalog();
    foreach (['N8N_ENCRYPTION_KEY', 'N8N_HOST', 'N8N_USER_FOLDER'] as $k) {
        assert_true(isset($cat[$k]), "$k missing");
        assert_eq('locked', $cat[$k]['tier'], "$k must be locked");
    }
    $threw = false;
    try {
        n8n_validate_settings(['N8N_ENCRYPTION_KEY' => 'x']);
    } catch (InvalidArgumentException $e) {
        $threw = true;
    }
    assert_true($threw, 'locked key must be rejected');
});

test('catalog hash is stable and hex', function () {
    assert_eq(n8n_catalog_hash(), n8n_catalog_hash());
    assert_true((bool)preg_match('/^[0-9a-f]{64}$/', n8n_catalog_hash()));
});

test('n8n_validate_value normalizes every type', function () {
    $cat = n8n_catalog();
    assert_eq('true', n8n_validate_value($cat['EXECUTIONS_DATA_PRUNE'], '1'));
    assert_eq('false', n8n_validate_value($cat['EXECUTIONS_DATA_PRUNE'], 'false'));
    assert_eq('warn', n8n_validate_value($cat['N8N_LOG_LEVEL'], 'WARN'));
    assert_eq('42', n8n_validate_value($cat['N8N_PAYLOAD_SIZE_MAX'], '42'));
    assert_eq(
        '["n8n-nodes-base.executeCommand"]',
        n8n_validate_value($cat['NODES_EXCLUDE'], ['n8n-nodes-base.executeCommand'])
    );
    assert_eq('/var/lib/n8n/storage', n8n_validate_value($cat['N8N_STORAGE_PATH'], '/var/lib/n8n/storage'));
    foreach ([
        ['EXECUTIONS_DATA_PRUNE', 'maybe'],
        ['N8N_LOG_LEVEL', 'verbose'],
        ['N8N_PAYLOAD_SIZE_MAX', '0'],
        ['N8N_PAYLOAD_SIZE_MAX', '999'],
        ['NODES_EXCLUDE', ['not a node type']],
        ['N8N_STORAGE_PATH', '/etc/n8n'],
    ] as [$k, $v]) {
        $threw = false;
        try {
            n8n_validate_value($cat[$k], $v);
        } catch (InvalidArgumentException $e) {
            $threw = true;
        }
        assert_true($threw, "expected rejection of $k=" . json_encode($v));
    }
});

test('n8n_validate_settings rejects unknown and under-tier keys', function () {
    $threw = false;
    try {
        n8n_validate_settings(['N8N_NOT_A_KEY' => 'x']);
    } catch (InvalidArgumentException $e) {
        $threw = true;
    }
    assert_true($threw, 'unknown key must be rejected');

    $threw = false;
    try {
        n8n_validate_settings(['N8N_BLOCK_ENV_ACCESS_IN_NODE' => 'false']);
    } catch (InvalidArgumentException $e) {
        $threw = true;
    }
    assert_true($threw, 'dangerous key must be rejected at safe tier');

    assert_eq(
        ['N8N_BLOCK_ENV_ACCESS_IN_NODE' => 'false'],
        n8n_validate_settings(['N8N_BLOCK_ENV_ACCESS_IN_NODE' => 'false'], 'dangerous')
    );
});
