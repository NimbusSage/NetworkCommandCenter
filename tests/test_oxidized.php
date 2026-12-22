<?php
require_once __DIR__ . '/../includes/oxidized_helpers.php';
require_once __DIR__ . '/../includes/permissions.php';

test('oxidized_validate_base_url accepts ordinary http(s) base URLs', function () {
    assert_eq('http://oxidized.example.com:8888', oxidized_validate_base_url('  http://oxidized.example.com:8888/  '));
    assert_eq('https://oxidized.example.com/oxidized', oxidized_validate_base_url('https://oxidized.example.com/oxidized/'));
    assert_eq('http://10.0.0.5:8888', oxidized_validate_base_url('http://10.0.0.5:8888'));
    assert_eq('https://[2001:db8::1]:8888', oxidized_validate_base_url('https://[2001:db8::1]:8888'));
});

test('oxidized_validate_base_url rejects unsafe or malformed URLs', function () {
    $bad = [
        '',
        'ftp://oxidized.example.com',
        'file:///etc/passwd',
        'javascript:alert(1)',
        'https://user:pass@oxidized.example.com',
        'https://oxidized.example.com/?x=1',
        'https://oxidized.example.com/#frag',
        "https://oxidized.example.com/\nfoo",
        'https://oxidized.example.com/../admin',
        'http://169.254.169.254/latest/meta-data',
        'http://[fe80::1]/',
        'http://metadata.google.internal/computeMetadata/v1',
        'http://224.0.0.1/',
        'http://0.0.0.0/',
        'http://oxidized.example.com:99999/',
    ];
    foreach ($bad as $url) {
        $threw = false;
        try {
            oxidized_validate_base_url($url);
        } catch (InvalidArgumentException $e) {
            $threw = true;
        }
        assert_true($threw, 'expected rejection for: ' . $url);
    }
});

test('oxidized_curl_secure_options disables redirects and restricts protocols', function () {
    $opts = oxidized_curl_secure_options();
    assert_true($opts[CURLOPT_FOLLOWLOCATION] === false);
    assert_eq(CURLPROTO_HTTP | CURLPROTO_HTTPS, $opts[CURLOPT_PROTOCOLS]);
    assert_eq(CURLPROTO_HTTP | CURLPROTO_HTTPS, $opts[CURLOPT_REDIR_PROTOCOLS]);
});

test('oxidized_basic_auth_options returns empty when no credentials are saved', function () {
    assert_eq([], oxidized_basic_auth_options([]));
    assert_eq([], oxidized_basic_auth_options(['auth_username' => 'noc', 'auth_password_encrypted' => '']));
    assert_eq([], oxidized_basic_auth_options(['auth_username' => '', 'auth_password_encrypted' => 'v2:x']));
});

test('oxidized_validate_auth_username rejects colons and control characters', function () {
    assert_eq('noc.user', oxidized_validate_auth_username(' noc.user '));
    assert_eq('', oxidized_validate_auth_username('   '));
    foreach (['bad:user', "bad\nuser", "bad\x00user"] as $name) {
        $threw = false;
        try {
            oxidized_validate_auth_username($name);
        } catch (InvalidArgumentException $e) {
            $threw = true;
        }
        assert_true($threw, 'expected rejection for username: ' . json_encode($name));
    }
});

test('oxidized_trim_node keeps only whitelisted fields and normalises status/time', function () {
    $n = oxidized_trim_node([
        'name' => '10.0.0.1',
        'full_name' => 'UBNT/10.0.0.1',
        'group' => 'UBNT',
        'model' => 'AiOS',
        'ip' => '10.0.0.1',
        'status' => 'success',
        'time' => '2026-12-22 01:00:00 +0000',
        'vars' => ['password' => 'secret'],
        'secret_extra' => 'x',
    ]);
    assert_eq(
        ['name', 'full_name', 'group', 'model', 'status', 'time'],
        array_keys($n),
        'only whitelisted keys'
    );
    assert_eq('UBNT', $n['group']);
    assert_eq('success', $n['status']);
    assert_eq(strtotime('2026-12-22 01:00:00 +0000'), $n['time']);

    $nested = oxidized_trim_node([
        'name' => 'core-1',
        'group' => 'Mikrotik',
        'last' => ['status' => 'no_connection', 'end' => '2026-12-21 23:00:00 +0000'],
    ]);
    assert_eq('Mikrotik/core-1', $nested['full_name']);
    assert_eq('no_connection', $nested['status']);
    assert_eq(strtotime('2026-12-21 23:00:00 +0000'), $nested['time']);

    $never = oxidized_trim_node(['name' => 'sw-1']);
    assert_eq('never', $never['status']);
    assert_eq(0, $never['time']);
    assert_eq('default', oxidized_trim_node(['name' => 'x', 'full_name' => 'default/x'])['group']);
    assert_eq(null, oxidized_trim_node(['group' => 'UBNT']));
});

test('oxidized_node_identity and fetch path encode names safely', function () {
    assert_eq(['group' => 'UBNT', 'node' => '10.0.0.1'], oxidized_node_identity('UBNT/10.0.0.1'));
    assert_eq(['group' => '', 'node' => '10.0.0.1'], oxidized_node_identity('10.0.0.1'));
    assert_eq(['group' => 'core/access', 'node' => 'sw 1'], oxidized_node_identity('core/access/sw 1'));
    assert_eq('/node/fetch/UBNT/10.0.0.1.json', oxidized_fetch_path('UBNT/10.0.0.1'));
    assert_eq('/node/fetch/10.0.0.1.json', oxidized_fetch_path('10.0.0.1'));
    assert_eq('/node/fetch/sw%201%3F.json', oxidized_fetch_path('sw 1?'));
    assert_eq('/node/fetch/core/access/sw%231.json', oxidized_fetch_path('core/access/sw#1'));
});

test('oxidized_node_identity rejects traversal and control characters', function () {
    foreach (['', '..', 'UBNT/..', '../x', 'UBNT/', "UBNT/10.0.0.1\nx", "UBNT/10.0.0.1\x7F", 'UBNT/./x'] as $bad) {
        $threw = false;
        try {
            oxidized_node_identity($bad);
        } catch (InvalidArgumentException $e) {
            $threw = true;
        }
        assert_true($threw, 'expected rejection for node: ' . json_encode($bad));
    }
});

test('oxidized_join_lines does not double line breaks from Oxidized JSON lines', function () {
    assert_eq("line1\n\nline3\n", oxidized_join_lines(["line1\n", "\n", "line3\n"]));
    assert_eq("line1\nline2\n", oxidized_join_lines(["line1\n", "line2\n"]));
    assert_eq("a\nb", oxidized_join_lines(['a', 'b']));
    assert_eq('', oxidized_join_lines([]));
    assert_eq("ok\n", oxidized_join_lines(["ok\n", null, 5]));
});

test('oxidized_parse_time handles epoch, numeric strings and dates', function () {
    assert_eq(1700000000, oxidized_parse_time(1700000000));
    assert_eq(1700000000, oxidized_parse_time('1700000000'));
    assert_eq(strtotime('2026-12-22 02:39:59 +0000'), oxidized_parse_time('2026-12-22 02:39:59 +0000'));
    assert_eq(0, oxidized_parse_time(null));
    assert_eq(0, oxidized_parse_time('not a date'));
});

test('oxidized_utf8 returns valid UTF-8 for binary data', function () {
    $bad = "line1\n\xFF\xFE broken\n";
    $out = oxidized_utf8($bad);
    assert_true(mb_check_encoding($out, 'UTF-8'), 'output must be valid UTF-8');
    assert_true(strpos($out, 'line1') !== false);
    assert_eq('plain text', oxidized_utf8('plain text'));
});

test('oxidized permission defaults: tech allowed, viewer denied, admin all', function () {
    $db = fresh_db();
    assert_true(role_can($db, 'admin', 'tools.oxidized'));
    assert_true(role_can($db, 'tech', 'tools.oxidized'));
    assert_true(!role_can($db, 'viewer', 'tools.oxidized'));
});

test('Oxidized Configs appears in nav only with tools.oxidized', function () {
    global $nav_config;
    require_once __DIR__ . '/../includes/nav_items.php';
    $titles = function ($groups) {
        $out = [];
        foreach ($groups as $g) foreach ($g['items'] as $it) $out[] = $it['title'];
        return $out;
    };
    $with = $titles(filter_nav_for_permissions($nav_config, fn($p) => in_array($p, ['tools.oxidized'], true), 'tech'));
    assert_contains($with, 'Oxidized Configs');
    $without = $titles(filter_nav_for_permissions($nav_config, fn($p) => in_array($p, ['tools.dashboard'], true), 'viewer'));
    assert_true(!in_array('Oxidized Configs', $without, true));
});
