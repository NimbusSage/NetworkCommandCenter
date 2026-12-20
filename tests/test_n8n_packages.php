<?php
require_once __DIR__ . '/../includes/n8n_packages.php';

function n8n_test_tarball(array $package_json): string
{
    $base = sys_get_temp_dir() . '/n8npkg-' . bin2hex(random_bytes(5));
    $dir = $base . '-src';
    mkdir($dir . '/package', 0700, true);
    file_put_contents($dir . '/package/package.json', json_encode($package_json));
    $tgz = $base . '.tgz';
    $phar = new PharData($tgz);
    $phar->addFile($dir . '/package/package.json', 'package/package.json');
    unlink($dir . '/package/package.json');
    rmdir($dir . '/package');
    rmdir($dir);
    return $tgz;
}

test('package name and version rules', function () {
    assert_eq(null, n8n_package_name_problem('n8n-nodes-foo'));
    assert_eq(null, n8n_package_name_problem('@acme/n8n-nodes-bar'));
    foreach (['foo', 'n8n-nodes-', '@acme/bar', 'n8n-nodes-a b', '../x', 'n8n-nodes-x;rm'] as $bad) {
        assert_true(n8n_package_name_problem($bad) !== null, "expected name rejection: $bad");
    }
    assert_eq(null, n8n_package_version_problem('1.2.3'));
    assert_eq(null, n8n_package_version_problem('1.2.3-beta.1'));
    foreach (['latest', '^1.2.3', '~1.2.3', 'file:../x', '1.2'] as $bad) {
        assert_true(n8n_package_version_problem($bad) !== null, "expected version rejection: $bad");
    }
});

test('tarball metadata and install scripts are read without executing', function () {
    $path = n8n_test_tarball([
        'name' => 'n8n-nodes-fixture',
        'version' => '1.2.3',
        'scripts' => ['postinstall' => 'node evil.js', 'test' => 'true'],
    ]);
    $meta = n8n_package_tarball_meta($path);
    assert_eq('n8n-nodes-fixture', $meta['name']);
    assert_eq(['postinstall'], $meta['install_scripts']);
    @unlink($path);
});

test('inspect uses the injected fetcher and pins the integrity', function () {
    $tgz = n8n_test_tarball([
        'name' => 'n8n-nodes-fixture',
        'version' => '1.2.3',
        'description' => 'fixture',
    ]);
    $integrity = 'sha512-' . base64_encode(hash('sha512', file_get_contents($tgz), true));
    $fetch = function (string $url, int $max) use ($tgz, $integrity) {
        if (str_ends_with($url, '.tgz')) {
            return file_get_contents($tgz);
        }
        return json_encode([
            'name' => 'n8n-nodes-fixture',
            'dist-tags' => ['latest' => '1.2.3'],
            'time' => ['1.2.3' => '2026-01-01T00:00:00.000Z'],
            'versions' => ['1.2.3' => [
                'name' => 'n8n-nodes-fixture', 'version' => '1.2.3',
                'description' => 'fixture', 'license' => 'MIT',
                'author' => ['name' => 'A'], 'maintainers' => [['name' => 'M']],
                'dist' => [
                    'tarball' => 'https://registry.npmjs.org/x/-/x-1.2.3.tgz',
                    'integrity' => $integrity, 'unpackedSize' => 10, 'fileCount' => 1,
                ],
            ]],
        ]);
    };
    $out = n8n_package_inspect('n8n-nodes-fixture', '1.2.3', $fetch);
    assert_eq($integrity, $out['integrity']);
    assert_eq('MIT', $out['license']);
    assert_eq('A', $out['author']);
    assert_eq(['M'], $out['maintainers']);
    assert_eq([], $out['install_scripts']);
    assert_eq(false, $out['verified']);
    @unlink($tgz);
});

test('inspect rejects a checksum mismatch or non-npm tarball URL', function () {
    $tgz = n8n_test_tarball(['name' => 'n8n-nodes-fixture', 'version' => '1.2.3']);
    $wrong = 'sha512-' . base64_encode(hash('sha512', 'not-the-tarball', true));
    $fetch = function (string $url, int $max) use ($tgz, $wrong) {
        if (str_ends_with($url, '.tgz')) return file_get_contents($tgz);
        return json_encode(['versions' => ['1.2.3' => [
            'name' => 'n8n-nodes-fixture', 'version' => '1.2.3',
            'dist' => ['tarball' => 'https://registry.npmjs.org/x.tgz', 'integrity' => $wrong],
        ]]]);
    };
    $threw = false;
    try { n8n_package_inspect('n8n-nodes-fixture', '1.2.3', $fetch); }
    catch (RuntimeException $e) { $threw = true; }
    assert_true($threw, 'checksum mismatch must throw');

    $badUrlFetch = function (string $url, int $max) {
        return json_encode(['versions' => ['1.2.3' => [
            'name' => 'n8n-nodes-fixture', 'version' => '1.2.3',
            'dist' => ['tarball' => 'https://evil.example/x.tgz', 'integrity' => 'sha512-abc'],
        ]]]);
    };
    $threw = false;
    try { n8n_package_inspect('n8n-nodes-fixture', '1.2.3', $badUrlFetch); }
    catch (RuntimeException $e) { $threw = true; }
    assert_true($threw, 'non-npm tarball host must be rejected');
    @unlink($tgz);
});

test('packages env json is compact and blockers list unapproved installs', function () {
    $json = n8n_packages_env_json([
        ['name' => 'n8n-nodes-a', 'version' => '1.0.0', 'checksum' => 'sha512-abc'],
    ]);
    assert_eq('[{"name":"n8n-nodes-a","version":"1.0.0","checksum":"sha512-abc"}]', $json);

    $installed = [['name' => 'n8n-nodes-old', 'version' => '1.0.0']];
    $approved = [['name' => 'n8n-nodes-new', 'version' => '2.0.0']];
    assert_eq(['n8n-nodes-old'], n8n_packages_activation_blockers($installed, $approved));
    assert_eq([], n8n_packages_activation_blockers($installed, $installed));
});

test('migration 16 creates package and history tables', function () {
    $db = fresh_db();
    foreach (['n8n_packages', 'n8n_config_history'] as $t) {
        $r = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='$t'")->fetchArray();
        assert_true($r !== false, "missing table $t");
    }
});

test('package status reports version mismatches', function () {
    $approved = [['name' => 'n8n-nodes-a', 'version' => '1.0.0']];
    $installed = [['name' => 'n8n-nodes-a', 'version' => '0.9.0'], ['name' => 'n8n-nodes-b', 'version' => '2.0.0']];
    $st = n8n_packages_status($installed, $approved);
    assert_eq('1.0.0', $st[0]['expected']);
    assert_eq('0.9.0', $st[0]['actual']);
    assert_eq(false, $st[0]['ok']);
    assert_eq(true, $st[1]['ok'], 'unapproved packages are not a status failure');
});

test('approved packages round-trip through the database', function () {
    $db = fresh_db();
    $id = n8n_packages_add([
        'name' => '@acme/n8n-nodes-bar', 'version' => '1.2.3',
        'integrity' => 'sha512-' . str_repeat('a', 86), 'approved_by' => 'alice',
        'note' => '{"install_scripts":[]}',
    ], $db);
    assert_true($id > 0, 'expected inserted id');
    $all = n8n_packages_all($db);
    assert_eq(1, count($all));
    assert_eq('alice', $all[0]['approved_by']);
    $desired = n8n_packages_desired($db);
    assert_eq('@acme/n8n-nodes-bar', $desired[0]['name']);
    assert_eq('1.2.3', $desired[0]['version']);

    n8n_packages_record_status([['name' => '@acme/n8n-nodes-bar', 'expected' => '1.2.3', 'actual' => '', 'ok' => false]], $db);
    $all = n8n_packages_all($db);
    assert_eq('failed', $all[0]['status']);
    assert_true(str_contains($all[0]['last_error'], 'missing'), 'expected missing error');

    n8n_packages_add(['name' => '@acme/n8n-nodes-bar', 'version' => '1.2.4', 'integrity' => '', 'approved_by' => 'bob'], $db);
    $all = n8n_packages_all($db);
    assert_eq(1, count($all), 'same name must replace the row');
    assert_eq('1.2.4', $all[0]['version']);

    n8n_packages_remove((int)$all[0]['id'], $db);
    assert_eq(0, count(n8n_packages_all($db)));
});

test('helper packages_installed lists scoped and plain node packages', function () {
    $dir = sys_get_temp_dir() . '/n8n-pkgs-test-' . bin2hex(random_bytes(4));
    mkdir($dir . '/@acme/n8n-nodes-scoped', 0700, true);
    mkdir($dir . '/n8n-nodes-plain', 0700, true);
    file_put_contents($dir . '/@acme/n8n-nodes-scoped/package.json', json_encode([
        'name' => '@acme/n8n-nodes-scoped', 'version' => '2.0.0',
    ]));
    file_put_contents($dir . '/n8n-nodes-plain/package.json', json_encode([
        'name' => 'n8n-nodes-plain', 'version' => '1.0.0',
    ]));
    $env = [
        'NCC_N8N_CATALOG' => realpath(__DIR__ . '/../deploy/n8n/n8n-settings.json'),
        'NCC_N8N_NODE_MODULES' => $dir,
    ];
    try {
        $out = n8n_helper_run(['action' => 'packages_installed'], $env);
        assert_true($out['ok'] ?? false, 'helper failed: ' . json_encode($out));
        assert_eq([
            ['name' => '@acme/n8n-nodes-scoped', 'version' => '2.0.0'],
            ['name' => 'n8n-nodes-plain', 'version' => '1.0.0'],
        ], $out['packages']);
    } finally {
        @unlink($dir . '/@acme/n8n-nodes-scoped/package.json');
        @rmdir($dir . '/@acme/n8n-nodes-scoped');
        @rmdir($dir . '/@acme');
        @unlink($dir . '/n8n-nodes-plain/package.json');
        @rmdir($dir . '/n8n-nodes-plain');
        @rmdir($dir);
    }
});

test('package note records install scripts and verification state', function () {
    $note = json_decode(n8n_package_note([
        'description' => 'demo', 'install_scripts' => ['postinstall'], 'deprecated' => '',
    ], false), true);
    assert_eq(['postinstall'], $note['install_scripts']);
    assert_eq(false, $note['verified']);
    [$name, $version] = n8n_package_split_spec('@acme/n8n-nodes-x@1.2.3');
    assert_eq('@acme/n8n-nodes-x', $name);
    assert_eq('1.2.3', $version);
});
