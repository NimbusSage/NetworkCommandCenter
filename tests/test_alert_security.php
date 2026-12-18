<?php
require_once __DIR__ . '/../includes/alert_helpers.php';

test('alert_webhook_url_problem accepts https webhook URLs', function () {
    $ok = [
        'https://chat.googleapis.com/v1/spaces/AAA/messages?key=k&token=t',
        'https://hooks.example.com/alert',
    ];
    foreach ($ok as $url) {
        assert_eq(null, alert_webhook_url_problem($url), 'expected valid: ' . $url);
    }
});

test('alert_webhook_url_problem rejects unsafe webhook URLs', function () {
    $bad = [
        '',
        'http://chat.googleapis.com/v1/spaces/AAA/messages',
        'file:///etc/passwd',
        'gopher://example.com/',
        'https://user:pass@hooks.example.com/alert',
        'https://hooks.example.com/alert#frag',
        "https://hooks.example.com/alert\nX",
        'https://localhost/alert',
        'https://127.0.0.1/alert',
        'https://10.0.0.5/alert',
        'https://192.168.1.10/alert',
        'https://169.254.169.254/latest/meta-data',
        'https://100.64.0.1/alert',
        'https://metadata.google.internal/computeMetadata/v1',
        'https://-bad.example.com/alert',
        'https://a..b/alert',
        'https://hooks.example.com:99999/alert',
    ];
    foreach ($bad as $url) {
        assert_true(alert_webhook_url_problem($url) !== null, 'expected rejection: ' . $url);
    }
});

test('markdown_to_gchat_html escapes link URLs and raw HTML', function () {
    $html = markdown_to_gchat_html('[click](https://example.com/"><script>alert(1)</script>)');
    assert_true(strpos($html, '<script>') === false, 'raw script tag must not survive');
    $html2 = markdown_to_gchat_html('<img src=x onerror=alert(1)>');
    assert_true(strpos($html2, '<img') === false, 'raw img tag must be escaped');
    $html3 = markdown_to_gchat_html('[docs](https://example.com/a?b=1&c=2)');
    assert_true(strpos($html3, 'href="https://example.com/a?b=1&amp;c=2"') !== false, 'href should be attribute-escaped');
});
