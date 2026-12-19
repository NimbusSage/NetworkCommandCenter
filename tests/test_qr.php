<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/totp.php';
require_once __DIR__ . '/../includes/qr.php';

test('QR SVG for a fixed otpauth URI matches the golden fixture', function () {
    $uri = 'otpauth://totp/NCC:alice?secret=JBSWY3DPEHPK3PXP&issuer=NCC';
    $expected = file_get_contents(__DIR__ . '/fixtures/qr_otpauth.svg');
    assert_true(is_string($expected) && $expected !== '', 'golden fixture missing');
    assert_eq($expected, qr_svg($uri, 4, 4));
});

test('QR SVG has a 4-module quiet zone and contains no encoded text', function () {
    $uri = totp_otpauth_uri(totp_generate_secret(), 'alice', 'NCC');
    $margin = 4;
    $scale = 4;
    $svg = qr_svg($uri, $scale, $margin);

    assert_true(strpos($svg, $uri) === false, 'SVG must not contain the encoded URI');
    assert_true(strpos($svg, 'secret=') === false, 'SVG must not contain the secret');
    assert_true(strpos($svg, '<title') === false, 'SVG must not carry a title with the payload');

    preg_match('/viewBox="0 0 (\d+) (\d+)"/', $svg, $m);
    assert_true(isset($m[1], $m[2]), 'viewBox missing');
    $view = (int)$m[1];
    assert_eq($view, (int)$m[2], 'QR must be square');
    preg_match('/<svg[^>]*width="(\d+)"/', $svg, $w);
    assert_eq($view * $scale, (int)$w[1], 'width must follow scale');

    preg_match_all('/<rect x="(\d+)" y="(\d+)" width="(\d+)" height="1"\/>/', $svg, $rects, PREG_SET_ORDER);
    assert_true(count($rects) > 0, 'expected dark modules');
    foreach ($rects as $r) {
        $x = (int)$r[1];
        $y = (int)$r[2];
        $w = (int)$r[3];
        assert_true($x >= $margin && $y >= $margin, 'dark module inside the quiet zone');
        assert_true($x + $w <= $view - $margin, 'dark module overflows the matrix');
    }
});

test('QR SVG is deterministic and handles a long otpauth URI', function () {
    $uri = totp_otpauth_uri(totp_generate_secret(), str_repeat('long.username.', 5), 'Network Command Center');
    $a = qr_svg($uri);
    $b = qr_svg($uri);
    assert_eq($a, $b);
    assert_true(strlen($a) > 1000);
});

test('QR SVG rejects empty input', function () {
    $threw = false;
    try {
        qr_svg('');
    } catch (InvalidArgumentException $e) {
        $threw = true;
    }
    assert_true($threw, 'empty input must throw');
});
