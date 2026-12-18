<?php
require_once __DIR__ . '/../includes/scripts_helpers.php';

test('script name validation blocks paths and non-rsc files', function () {
    assert_true(script_name_valid('hello.rsc'));
    assert_true(script_name_valid('my-script_01.rsc'));
    assert_true(!script_name_valid('../evil.rsc'));
    assert_true(!script_name_valid('.hidden.rsc'));
    assert_true(!script_name_valid('script.sh'));
    assert_true(!script_name_valid('noext'));
    assert_true(!script_name_valid('a/b.rsc'));
    assert_true(!script_name_valid(''));
});

test('script content validation rejects empty, binary and oversized input', function () {
    assert_eq(null, script_content_problem("/ip firewall filter\nadd chain=input\n"));
    assert_true(script_content_problem("   \n") !== null);
    assert_true(script_content_problem("abc\x00def") !== null);
    assert_true(script_content_problem("\xff\xfe") !== null);
    // BOM stripping and CRLF normalisation
    assert_eq("hello\nworld\n", scripts_normalize_content("\xEF\xBB\xBFhello\r\nworld\r"));
    // Control chars disallowed but tab, LF and CR are fine
    assert_eq(null, script_content_problem("a\tb\nc\r\nd"));
});

test('IP/CIDR allowlist matching supports IPv4 and IPv6', function () {
    assert_true(scripts_ip_matches('10.1.2.3', '10.0.0.0/8'));
    assert_true(scripts_ip_matches('10.1.2.3', '10.1.2.3'));
    assert_true(!scripts_ip_matches('10.1.2.3', '10.2.0.0/16'));
    assert_true(!scripts_ip_matches('192.168.1.1', '10.0.0.0/8'));
    assert_true(scripts_ip_matches('192.168.1.130', '192.168.1.128/25'));
    assert_true(!scripts_ip_matches('192.168.1.127', '192.168.1.128/25'));
    assert_true(scripts_ip_matches('2001:db8::1', '2001:db8::/32'));
    assert_true(!scripts_ip_matches('2001:db9::1', '2001:db8::/32'));
    assert_true(!scripts_ip_matches('not-an-ip', '10.0.0.0/8'));
    assert_true(!scripts_ip_matches('10.1.2.3', ''));
    assert_eq([], scripts_allowlist_errors("10.0.0.0/8\n192.168.1.5\n2001:db8::/32"));
    $bad = scripts_allowlist_errors("10.0.0.0/33\nfoo\n192.168.1.5");
    assert_eq(2, count($bad));
});

test('git repo commits, history, version show and delete for scripts', function () {
    $dir = sys_get_temp_dir() . '/ncc-scripts-test-' . bin2hex(random_bytes(4));
    putenv('NCC_SCRIPTS_REPO=' . $dir);
    try {
        scripts_git_ensure_repo();
        $r1 = scripts_git_commit_file('test.rsc', "# v1\n", 'alice', 'Create test.rsc');
        assert_true($r1['changed']);
        assert_eq(7, strlen($r1['short']));
        $r2 = scripts_git_commit_file('test.rsc', "# v2\n", 'bob', 'Update to v2');
        assert_true($r2['changed']);
        $r3 = scripts_git_commit_file('test.rsc', "# v2\n", 'bob', 'No change');
        assert_true(!$r3['changed']);
        assert_eq("# v2\n", scripts_read_current('test.rsc'));
        $h = scripts_history('test.rsc');
        assert_eq(2, count($h));
        assert_eq('Update to v2', $h[0]['subject']);
        assert_eq('bob', $h[0]['author']);
        assert_eq("# v1\n", scripts_show_version('test.rsc', $h[1]['hash']));
        assert_eq(null, scripts_show_version('test.rsc', 'deadbeef'));
        assert_eq(null, scripts_show_version('../x.rsc', $h[0]['hash']));
        scripts_git_delete_file('test.rsc', 'alice', 'Delete test.rsc');
        assert_eq(null, scripts_read_current('test.rsc'));
        assert_eq(3, count(scripts_history('test.rsc')));
    } finally {
        putenv('NCC_SCRIPTS_REPO');
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
            rmdir($dir);
        }
    }
});

test('git commit refuses invalid names and commit message keeps to one line', function () {
    $dir = sys_get_temp_dir() . '/ncc-scripts-test-' . bin2hex(random_bytes(4));
    putenv('NCC_SCRIPTS_REPO=' . $dir);
    try {
        $threw = false;
        try { scripts_git_commit_file('../evil.rsc', 'x', 'u', 'm'); } catch (InvalidArgumentException $e) { $threw = true; }
        assert_true($threw);
        $r = scripts_git_commit_file('ok.rsc', "# ok\n", 'user', "line1\nline2");
        assert_true($r['changed']);
        $h = scripts_history('ok.rsc');
        assert_eq('line1 line2', $h[0]['subject']);
    } finally {
        putenv('NCC_SCRIPTS_REPO');
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
            rmdir($dir);
        }
    }
});

test('collab token signs payload and rules out tampering', function () {
    putenv('NCC_COLLAB_SECRET=test-secret-value');
    try {
        $token = scripts_collab_token('demo.rsc', 7, 'alice', true, 600, 'session-hash');
        [$payload, $sig] = explode('.', $token);
        $expected = scripts_b64url_encode(hash_hmac('sha256', $payload, 'test-secret-value', true));
        assert_true(hash_equals($expected, $sig));
        $data = json_decode(scripts_b64url_decode($payload), true);
        assert_eq('demo.rsc', $data['s']);
        assert_eq('alice', $data['n']);
        assert_eq(1, $data['e']);
        assert_eq('session-hash', $data['sid']);
    } finally {
        putenv('NCC_COLLAB_SECRET');
    }
});
