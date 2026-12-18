<?php
require_once __DIR__ . '/../includes/uisp_helpers.php';

test('uisp_validate_api_url accepts ordinary http(s) base URLs', function () {
    assert_eq('https://uisp.example.com/nms/api/v2.1', uisp_validate_api_url('https://uisp.example.com/nms/api/v2.1/'));
    assert_eq('http://10.0.0.5:8080', uisp_validate_api_url('  http://10.0.0.5:8080  '));
    assert_eq('https://[2001:db8::1]/nms/api/v2.1', uisp_validate_api_url('https://[2001:db8::1]/nms/api/v2.1'));
});

test('uisp_validate_api_url rejects unsafe or malformed URLs', function () {
    $bad = [
        '',
        'ftp://uisp.example.com',
        'file:///etc/passwd',
        'javascript:alert(1)',
        'https://user:pass@uisp.example.com',
        'https://uisp.example.com/?x=1',
        'https://uisp.example.com/#frag',
        "https://uisp.example.com/\nfoo",
        'https://uisp.example.com/../admin',
        'http://169.254.169.254/latest/meta-data',
        'http://[fe80::1]/',
        'http://metadata.google.internal/computeMetadata/v1',
        'http://224.0.0.1/',
        'http://0.0.0.0/',
        'http://uisp.example.com:99999/',
    ];
    foreach ($bad as $url) {
        $threw = false;
        try {
            uisp_validate_api_url($url);
        } catch (InvalidArgumentException $e) {
            $threw = true;
        }
        assert_true($threw, 'expected rejection for: ' . $url);
    }
});

test('uisp_curl_secure_options disables redirects and restricts protocols', function () {
    $opts = uisp_curl_secure_options();
    assert_true($opts[CURLOPT_FOLLOWLOCATION] === false);
    assert_eq(CURLPROTO_HTTP | CURLPROTO_HTTPS, $opts[CURLOPT_PROTOCOLS]);
    assert_eq(CURLPROTO_HTTP | CURLPROTO_HTTPS, $opts[CURLOPT_REDIR_PROTOCOLS]);
});
