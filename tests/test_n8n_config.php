<?php
require_once __DIR__ . '/../includes/n8n_helpers.php';
require_once __DIR__ . '/../includes/permissions.php';

test('n8n settings validation accepts safe values and normalizes them', function () {
    $out = n8n_parse_settings_input([
        'GENERIC_TIMEZONE' => 'America/Chicago',
        'N8N_LOG_LEVEL' => 'WARN',
        'EXECUTIONS_DATA_PRUNE' => '0',
        'EXECUTIONS_DATA_MAX_AGE' => '72',
        'EXECUTIONS_DATA_SAVE_ON_SUCCESS' => 'ALL',
        'EXECUTIONS_DATA_SAVE_ON_ERROR' => 'none',
        'N8N_PAYLOAD_SIZE_MAX' => '32',
        'N8N_ENCRYPTION_KEY' => 'must-be-ignored',
    ]);
    assert_eq('America/Chicago', $out['GENERIC_TIMEZONE']);
    assert_eq('warn', $out['N8N_LOG_LEVEL']);
    assert_eq('false', $out['EXECUTIONS_DATA_PRUNE']);
    assert_eq('72', $out['EXECUTIONS_DATA_MAX_AGE']);
    assert_eq('all', $out['EXECUTIONS_DATA_SAVE_ON_SUCCESS']);
    assert_eq('none', $out['EXECUTIONS_DATA_SAVE_ON_ERROR']);
    assert_eq('32', $out['N8N_PAYLOAD_SIZE_MAX']);
    assert_true(!array_key_exists('N8N_ENCRYPTION_KEY', $out), 'unknown keys must be dropped');
});

test('n8n settings validation rejects out-of-range and malformed values', function () {
    $bad = [
        ['GENERIC_TIMEZONE' => 'Not/AZone'],
        ['N8N_LOG_LEVEL' => 'verbose'],
        ['EXECUTIONS_DATA_MAX_AGE' => '0'],
        ['EXECUTIONS_DATA_MAX_AGE' => '99999'],
        ['N8N_PAYLOAD_SIZE_MAX' => '65'],
        ['EXECUTIONS_DATA_SAVE_ON_SUCCESS' => 'some'],
    ];
    foreach ($bad as $input) {
        $threw = false;
        try { n8n_parse_settings_input($input); } catch (InvalidArgumentException $e) { $threw = true; }
        assert_true($threw, 'expected rejection for ' . json_encode($input));
    }
});

test('n8n SMTP validation maps encryption to default port and keeps blanks', function () {
    $out = n8n_parse_smtp_input([
        'host' => 'mail.example.com',
        'port' => '',
        'encryption' => 'starttls',
        'username' => 'n8n@example.com',
        'password' => '',
        'from_email' => 'NOC@Example.com',
        'from_name' => 'NOC',
    ]);
    assert_eq('mail.example.com', $out['host']);
    assert_eq(587, $out['port']);
    assert_eq('starttls', $out['encryption']);
    assert_eq('noc@example.com', $out['from_email']);
    assert_eq('', $out['password']);

    $ssl = n8n_parse_smtp_input(['host' => '192.0.2.10', 'encryption' => 'ssl', 'from_email' => 'a@b.co']);
    assert_eq(465, $ssl['port']);
    $none = n8n_parse_smtp_input(['host' => 'mail', 'encryption' => 'none', 'from_email' => 'a@b.co']);
    assert_eq(25, $none['port']);
});

test('n8n SMTP validation rejects bad host, port, email and control characters', function () {
    $base = ['host' => 'mail.example.com', 'port' => 587, 'encryption' => 'starttls', 'from_email' => 'a@b.co'];
    $bad = [
        array_merge($base, ['host' => 'bad host']),
        array_merge($base, ['host' => 'mail.example.com/evil']),
        array_merge($base, ['port' => 70000]),
        array_merge($base, ['port' => 'abc']),
        array_merge($base, ['encryption' => 'tls']),
        array_merge($base, ['from_email' => 'not-an-email']),
        array_merge($base, ['password' => "line1\nline2"]),
        array_merge($base, ['from_name' => "bad\x01name"]),
    ];
    foreach ($bad as $input) {
        $threw = false;
        try { n8n_parse_smtp_input($input); } catch (InvalidArgumentException $e) { $threw = true; }
        assert_true($threw, 'expected rejection for ' . json_encode($input));
    }
});

test('custom keys enforce prefix, denylist and value rules', function () {
    assert_eq('N8N_FOO_BAR', n8n_validate_custom_key('N8N_FOO_BAR'));
    assert_eq('TZ', n8n_validate_custom_key('TZ'));
    assert_eq('NODE_OPTIONS', n8n_validate_custom_key('NODE_OPTIONS'));
    assert_eq('NODE_FUNCTION_ALLOW_BUILTIN', n8n_validate_custom_key('NODE_FUNCTION_ALLOW_BUILTIN'));
    foreach (['PATH', 'LD_PRELOAD', 'N8N_ENCRYPTION_KEY', 'NODES_EXCLUDE',
              'N8N_FOO_FILE', 'FOO_BAR', 'n8n_lower', 'N8N_BAD-DASH'] as $bad) {
        $threw = false;
        try { n8n_validate_custom_key($bad); } catch (InvalidArgumentException $e) { $threw = true; }
        assert_true($threw, "expected rejection of $bad");
    }
    assert_eq('a b', n8n_validate_custom_value('a b', false));
    foreach (["line1\nline2", "\x00", str_repeat('x', 4097)] as $bad) {
        $threw = false;
        try { n8n_validate_custom_value($bad, false); } catch (InvalidArgumentException $e) { $threw = true; }
        assert_true($threw, 'expected value rejection');
    }
});

test('sudo mode expires after five minutes', function () {
    $_SESSION = [];
    $t = 1_000_000;
    assert_eq(['ok' => false, 'error' => 'Enter a 6-digit code.'], n8n_sudo_grant(0, $t));
    assert_true(!n8n_sudo_active($t));
    $_SESSION['n8n_sudo_until'] = $t + 300;
    assert_true(n8n_sudo_active($t + 299));
    assert_true(!n8n_sudo_active($t + 301));
});

test('advanced permission exists and is admin-only by default', function () {
    assert_true(array_key_exists('integrations.n8n.advanced', ncc_permissions()));
    $db = fresh_db();
    assert_true(permission_granted($db, 'admin', 'integrations.n8n.advanced'));
    assert_true(!permission_granted($db, 'tech', 'integrations.n8n.advanced'));
});

test('n8n embed URL uses the current NCC host so the session cookie stays same-site', function () {
    $configured = 'https://ncc.example.com:9443';
    assert_eq($configured, n8n_embed_url_for_request($configured, 'ncc.example.com'));
    assert_eq('https://10.0.0.5:9443', n8n_embed_url_for_request($configured, '10.0.0.5'));
    assert_eq('https://10.0.0.5:9443/editor', n8n_embed_url_for_request($configured . '/editor', '10.0.0.5:8443'));
    assert_eq($configured, n8n_embed_url_for_request($configured, 'bad host'));
    assert_eq($configured, n8n_embed_url_for_request($configured, '-bad.example'));
    assert_eq($configured, n8n_embed_url_for_request($configured, 'a..b'));
    assert_eq($configured, n8n_embed_url_for_request($configured, 'foo_bar'));
    assert_eq('https://[::1]:9443', n8n_embed_url_for_request($configured, '[::1]:9443'));
    assert_eq('', n8n_embed_url_for_request('', '10.0.0.5'));
    assert_eq('', n8n_embed_url_for_request('javascript://ncc.example.com:9443', '10.0.0.5'));
    assert_eq('', n8n_embed_url_for_request('https://user:pass@ncc.example.com:9443', '10.0.0.5'));
    assert_eq('', n8n_embed_url_for_request('https://ncc.example.com:9443/?x=1', '10.0.0.5'));
});
