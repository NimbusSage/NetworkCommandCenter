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
