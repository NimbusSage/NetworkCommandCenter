<?php
require_once __DIR__ . '/../includes/n8n_history.php';

test('history diff masks secrets and reports only changes', function () {
    $before = ['N8N_LOG_LEVEL' => 'info', 'N8N_SMTP_PASS' => 'old-secret'];
    $after  = ['N8N_LOG_LEVEL' => 'debug', 'N8N_SMTP_PASS' => 'new-secret'];
    $diff = n8n_history_diff($before, $after);
    $byKey = array_column($diff, null, 'key');
    assert_eq('info', $byKey['N8N_LOG_LEVEL']['old']);
    assert_eq('debug', $byKey['N8N_LOG_LEVEL']['new']);
    assert_eq('***', $byKey['N8N_SMTP_PASS']['old']);
    assert_eq('***', $byKey['N8N_SMTP_PASS']['new']);
    assert_eq(2, count($diff));
});

test('history records and lists newest first', function () {
    $db = fresh_db();
    n8n_history_record('apply', ['A' => '1'], ['A' => '2'], 'ok');
    n8n_history_record('apply', ['A' => '2'], ['A' => '3'], 'ok');
    $rows = n8n_history_list(10, $db);
    assert_eq(2, count($rows));
    assert_eq('3', json_decode($rows[0]['after_json'], true)['A']);
});

test('history never stores secret values', function () {
    $db = fresh_db();
    n8n_history_record('save_advanced', ['N8N_SMTP_PASS' => 'hunter2'], ['N8N_SMTP_PASS' => 'newpass'], 'ok', 'rotated', 0, [], $db);
    $rows = n8n_history_list(5, $db);
    assert_true(!str_contains(json_encode($rows), 'hunter2'), 'old secret leaked into history');
    assert_true(!str_contains(json_encode($rows), 'newpass'), 'new secret leaked into history');
    assert_eq('***', json_decode($rows[0]['after_json'], true)['N8N_SMTP_PASS']);
});

test('revert payload re-validates against the catalog', function () {
    $row = ['before_json' => json_encode(['N8N_LOG_LEVEL' => 'warn'])];
    assert_eq(['N8N_LOG_LEVEL' => 'warn'], n8n_history_revert_payload($row, []));
    $threw = false;
    try { n8n_history_revert_payload(['before_json' => '{"N8N_ENCRYPTION_KEY":"x"}'], []); }
    catch (InvalidArgumentException $e) { $threw = true; }
    assert_true($threw, 'revert must not reintroduce a locked key');
});

test('masked helper changes keep secret change entries without values', function () {
    $db = fresh_db();
    $id = n8n_history_record_apply('save_advanced', [
        'changed' => [
            ['key' => 'N8N_SMTP_PASS', 'old' => '***', 'new' => '***', 'secret' => true],
            ['key' => 'N8N_LOG_LEVEL', 'old' => 'info', 'new' => 'debug', 'secret' => false],
        ],
    ]);
    assert_true($id > 0);
    $row = n8n_history_get($id, $db);
    $before = json_decode($row['before_json'], true);
    assert_eq('***', $before['N8N_SMTP_PASS']);
    assert_eq('info', $before['N8N_LOG_LEVEL']);
    assert_true(!str_contains(json_encode($row), 'old-secret'));
});
