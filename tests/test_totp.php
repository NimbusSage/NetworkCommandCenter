<?php
require_once __DIR__ . '/../includes/totp.php';

test('TOTP matches RFC 6238 SHA-1 test vector', function () {
    // Secret "12345678901234567890" (ASCII) base32-encoded.
    $secret = totp_base32_encode('12345678901234567890');
    assert_eq('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
    // At T=59 (step 1), RFC 6238 gives 94287082 for 8 digits; 6-digit is 287082.
    assert_eq('287082', totp_code($secret, intdiv(59, 30)));
    assert_eq('287082', totp_code($secret, 1));
    $res = totp_verify($secret, '287082', 0, 1, 59);
    assert_true($res['ok']);
    assert_eq(1, $res['step']);
});

test('TOTP verification rejects reused step and wrong codes', function () {
    $secret = totp_generate_secret();
    $code = totp_code($secret, 100);
    $ok = totp_verify($secret, $code, 0, 1, 100 * 30 + 5);
    assert_true($ok['ok']);
    $replay = totp_verify($secret, $code, $ok['step'], 1, 100 * 30 + 5);
    assert_true(!$replay['ok'], 'same code must not be accepted twice');
    $bad = totp_verify($secret, '000000', 0, 1, 100 * 30 + 5);
    // 000000 is extremely unlikely to equal the real code; accept either outcome only if equal.
    $real = totp_code($secret, 100);
    if ($real !== '000000') assert_true(!$bad['ok']);
});

test('base32 decode rejects invalid characters', function () {
    assert_eq('', totp_base32_decode('NOTBASE32!'));
    $secret = totp_generate_secret();
    assert_eq(20, strlen(totp_base32_decode($secret)));
});

test('otpauth URI contains issuer, account and secret', function () {
    $secret = totp_generate_secret();
    $uri = totp_otpauth_uri($secret, 'alice', 'NCC');
    assert_true(strpos($uri, 'otpauth://totp/') === 0);
    assert_true(strpos($uri, 'secret=' . $secret) !== false);
    assert_true(strpos($uri, 'issuer=NCC') !== false);
});

test('recovery codes work once and hashes are stored, not plaintext', function () {
    $rec = totp_generate_recovery_codes(8);
    assert_eq(8, count($rec['plain']));
    assert_eq(8, count($rec['hashes']));
    assert_true(!in_array($rec['plain'][0], $rec['hashes'], true));
    [$ok, $remaining] = totp_consume_recovery(strtolower($rec['plain'][0]), $rec['hashes']);
    assert_true($ok);
    assert_eq(7, count($remaining));
    [$ok2, $remaining2] = totp_consume_recovery($rec['plain'][0], $remaining);
    assert_true(!$ok2, 'a recovery code must not work twice');
    assert_eq(7, count($remaining2));
});
