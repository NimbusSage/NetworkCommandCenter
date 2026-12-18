<?php
require_once __DIR__ . '/../includes/auth.php';

test('auth_client_ip ignores spoofed XFF entries and trusts only the proxy hop', function () {
    $old = $_SERVER;
    try {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.9';
        assert_eq('203.0.113.9', auth_client_ip());

        // Client prepends fake IPs; the right-most non-proxy address is real.
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4, 203.0.113.9';
        assert_eq('203.0.113.9', auth_client_ip());

        // Trusted proxy hops on the right are skipped.
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.9, 127.0.0.1';
        assert_eq('203.0.113.9', auth_client_ip());

        // Garbage entries are ignored.
        $_SERVER['HTTP_X_FORWARDED_FOR'] = 'not-an-ip, 203.0.113.9, bogus';
        assert_eq('203.0.113.9', auth_client_ip());

        // Direct untrusted peer: XFF must be ignored entirely.
        $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
        assert_eq('198.51.100.7', auth_client_ip());

        // No header.
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);
        assert_eq('198.51.100.7', auth_client_ip());
    } finally {
        $_SERVER = $old;
    }
});

test('session cookie deletion keeps SameSite and HttpOnly attributes', function () {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    $opts = auth_session_cookie_delete_options();
    assert_eq('Strict', $opts['samesite']);
    assert_true($opts['httponly']);
    assert_true($opts['secure']);
    assert_eq('/', $opts['path']);
    assert_true($opts['expires'] < time());
});

test('api_exception_response exposes validation errors but hides internals', function () {
    [$code, $msg] = api_exception_response(new InvalidArgumentException('Label is required.'));
    assert_eq(400, $code);
    assert_eq('Label is required.', $msg);

    [$code2, $msg2] = api_exception_response(new RuntimeException('SQLSTATE: secret DB detail'));
    assert_eq(500, $code2);
    assert_eq('Request failed.', $msg2);
    assert_true(strpos($msg2, 'secret') === false);
});
