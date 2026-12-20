<?php
/**
 * npm package inspection helpers for n8n community nodes.
 *
 * Nothing here executes package code: tarballs are read with PharData only.
 */

const NCC_NPM_REGISTRY = 'https://registry.npmjs.org/';

class NccRegistryUnavailable extends RuntimeException {}

function n8n_package_name_problem(string $name): ?string
{
    if (!preg_match('/^(?:@[a-z0-9][a-z0-9._-]{0,63}\/)?n8n-nodes-[a-z0-9][a-z0-9._-]{0,63}$/', $name)) {
        return 'Package name must be n8n-nodes-* or @scope/n8n-nodes-*.';
    }
    return null;
}

function n8n_package_version_problem(string $version): ?string
{
    if (strlen($version) > 64) {
        return 'Version is too long.';
    }
    if (!preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version)) {
        return 'Version must be an exact semver (no tags, ranges, URLs or git refs).';
    }
    return null;
}

/** Default HTTPS-only fetcher. Returns null on error or when the cap is exceeded. */
function n8n_package_fetch_default(string $url, int $maxBytes): ?string
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init($url);
    $body = '';
    $tooBig = false;
    curl_setopt_array($ch, [
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_USERAGENT => 'NetworkCommandCenter/1.0 (n8n package inspector)',
        CURLOPT_HTTPHEADER => ['Accept: application/json, application/octet-stream'],
        CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, &$tooBig, $maxBytes) {
            if (strlen($body) + strlen($chunk) > $maxBytes) {
                $tooBig = true;
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    $ok = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if (PHP_VERSION_ID < 80000) {
        curl_close($ch);
    }
    if ($ok === false || $tooBig || $code !== 200) {
        return null;
    }
    return $body;
}

/**
 * Read package.json out of a .tgz without executing anything.
 * Returns ['name', 'version', 'install_scripts'].
 */
function n8n_package_tarball_meta(string $tgzPath): array
{
    if (!is_file($tgzPath)) {
        throw new RuntimeException('Package tarball is missing.');
    }
    $json = null;
    try {
        $phar = new PharData($tgzPath);
        if (isset($phar['package/package.json'])) {
            $json = $phar['package/package.json']->getContent();
        }
    } catch (Throwable $e) {
        throw new RuntimeException('Could not read the package tarball.');
    }
    if (!is_string($json) || $json === '') {
        throw new RuntimeException('The package tarball has no package/package.json.');
    }
    $pkg = json_decode($json, true);
    if (!is_array($pkg)) {
        throw new RuntimeException('The package package.json is not valid JSON.');
    }
    $scripts = [];
    if (isset($pkg['scripts']) && is_array($pkg['scripts'])) {
        foreach (['preinstall', 'install', 'postinstall'] as $hook) {
            if (array_key_exists($hook, $pkg['scripts'])) {
                $scripts[] = $hook;
            }
        }
    }
    return [
        'name' => is_string($pkg['name'] ?? null) ? $pkg['name'] : '',
        'version' => is_string($pkg['version'] ?? null) ? $pkg['version'] : '',
        'install_scripts' => $scripts,
    ];
}

function n8n_package_npm_host_ok(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https') {
        return false;
    }
    $host = strtolower((string)($parts['host'] ?? ''));
    if ($host === 'registry.npmjs.org' || str_ends_with($host, '.npmjs.org')) {
        return true;
    }
    return false;
}

function n8n_package_person($value): string
{
    if (is_string($value)) {
        return $value;
    }
    if (is_array($value) && is_string($value['name'] ?? null)) {
        return $value['name'];
    }
    return '';
}

/**
 * Fetch registry metadata and the tarball, verify sha512 and inspect scripts.
 * Returns metadata with 'verified' => false (registry checks are advisory here;
 * the approval row stores the pinned checksum).
 */
function n8n_package_inspect(string $name, string $version, ?callable $fetch = null): array
{
    $nameProblem = n8n_package_name_problem($name);
    if ($nameProblem !== null) {
        throw new InvalidArgumentException($nameProblem);
    }
    $versionProblem = n8n_package_version_problem($version);
    if ($versionProblem !== null) {
        throw new InvalidArgumentException($versionProblem);
    }
    $fetch = $fetch ?? 'n8n_package_fetch_default';
    $metaUrl = NCC_NPM_REGISTRY . rawurlencode($name) . '/' . rawurlencode($version);
    $raw = $fetch($metaUrl, 2 * 1024 * 1024);
    if (!is_string($raw) || $raw === '') {
        throw new NccRegistryUnavailable('Could not reach the npm registry.');
    }
    $doc = json_decode($raw, true);
    if (!is_array($doc)) {
        throw new RuntimeException('The npm registry response was not valid JSON.');
    }
    $versions = $doc['versions'] ?? null;
    $v = is_array($versions) && isset($versions[$version]) && is_array($versions[$version])
        ? $versions[$version]
        : null;
    if ($v === null) {
        throw new RuntimeException('That version does not exist on npm.');
    }
    if (($v['name'] ?? $name) !== $name || (string)($v['version'] ?? $version) !== $version) {
        throw new RuntimeException('The npm registry returned a different package or version.');
    }
    $dist = is_array($v['dist'] ?? null) ? $v['dist'] : [];
    $tarball = (string)($dist['tarball'] ?? '');
    $integrity = (string)($dist['integrity'] ?? '');
    if ($tarball === '' || !n8n_package_npm_host_ok($tarball)) {
        throw new RuntimeException('The package tarball is not hosted on npmjs.org.');
    }
    if (!preg_match('/^sha512-[A-Za-z0-9+\/=]{40,}$/', $integrity)) {
        throw new RuntimeException('The package has no valid sha512 integrity string.');
    }
    $tgz = $fetch($tarball, 16 * 1024 * 1024);
    if (!is_string($tgz) || $tgz === '') {
        throw new NccRegistryUnavailable('Could not download the package tarball.');
    }
    $actual = 'sha512-' . base64_encode(hash('sha512', $tgz, true));
    if (!hash_equals($integrity, $actual)) {
        throw new RuntimeException('The package tarball checksum does not match the registry.');
    }
    $tmp = tempnam(sys_get_temp_dir(), 'nccn8npkg');
    if ($tmp === false) {
        throw new RuntimeException('Could not create a temporary file.');
    }
    $tgzPath = $tmp . '.tgz';
    @rename($tmp, $tgzPath);
    try {
        if (file_put_contents($tgzPath, $tgz) === false) {
            throw new RuntimeException('Could not write the temporary tarball.');
        }
        $tmeta = n8n_package_tarball_meta($tgzPath);
    } finally {
        @unlink($tgzPath);
    }
    if ($tmeta['name'] !== $name || $tmeta['version'] !== $version) {
        throw new RuntimeException('The tarball does not contain the requested package version.');
    }

    $maintainers = [];
    if (isset($v['maintainers']) && is_array($v['maintainers'])) {
        foreach ($v['maintainers'] as $m) {
            $label = n8n_package_person($m);
            if ($label !== '') {
                $maintainers[] = $label;
            }
        }
    }
    $license = $v['license'] ?? '';
    if (is_array($license)) {
        $license = (string)($license['type'] ?? '');
    }
    $deprecated = $v['deprecated'] ?? false;
    $published = '';
    if (isset($doc['time']) && is_array($doc['time']) && is_string($doc['time'][$version] ?? null)) {
        $published = $doc['time'][$version];
    }
    return [
        'name' => $name,
        'version' => $version,
        'integrity' => $integrity,
        'description' => is_string($v['description'] ?? null) ? $v['description'] : '',
        'author' => n8n_package_person($v['author'] ?? ''),
        'maintainers' => $maintainers,
        'license' => is_string($license) ? $license : '',
        'published_at' => $published,
        'unpacked_size' => (int)($dist['unpackedSize'] ?? 0),
        'file_count' => (int)($dist['fileCount'] ?? 0),
        'deprecated' => $deprecated === false || $deprecated === null ? '' : (is_string($deprecated) ? $deprecated : 'deprecated'),
        'install_scripts' => $tmeta['install_scripts'],
        'verified' => false,
    ];
}

/** Build the N8N_COMMUNITY_PACKAGES env value from approved rows. */
function n8n_packages_env_json(array $packages): string
{
    $out = [];
    foreach ($packages as $pkg) {
        $out[] = [
            'name' => (string)($pkg['name'] ?? ''),
            'version' => (string)($pkg['version'] ?? ''),
            'checksum' => (string)($pkg['checksum'] ?? $pkg['integrity'] ?? ''),
        ];
    }
    return json_encode($out, JSON_UNESCAPED_SLASHES) ?: '[]';
}

/**
 * Names installed on disk but not in the approved list. Enabling managed mode
 * with any blocker would make n8n uninstall them on the next restart.
 */
function n8n_packages_activation_blockers(array $installed, array $approved): array
{
    $approvedNames = [];
    foreach ($approved as $pkg) {
        $approvedNames[(string)($pkg['name'] ?? '')] = true;
    }
    $blockers = [];
    foreach ($installed as $pkg) {
        $name = (string)($pkg['name'] ?? '');
        if ($name !== '' && !isset($approvedNames[$name])) {
            $blockers[] = $name;
        }
    }
    return array_values(array_unique($blockers));
}


function n8n_packages_db(?SQLite3 $db = null): SQLite3
{
    if ($db !== null) {
        return $db;
    }
    if (!function_exists('get_db')) {
        require_once __DIR__ . '/db.php';
    }
    return get_db();
}

function n8n_packages_all(?SQLite3 $db = null): array
{
    $db = n8n_packages_db($db);
    $res = $db->query('SELECT id, name, version, integrity, allow_unverified, note, approved_by, approved_at, status, last_checked_at, last_error
        FROM n8n_packages ORDER BY name ASC, id ASC');
    $out = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $row['id'] = (int)$row['id'];
        $row['allow_unverified'] = (int)$row['allow_unverified'];
        $out[] = $row;
    }
    return $out;
}

function n8n_packages_add(array $row, ?SQLite3 $db = null): int
{
    $name = (string)($row['name'] ?? '');
    $version = (string)($row['version'] ?? '');
    $integrity = (string)($row['integrity'] ?? '');
    if (($p = n8n_package_name_problem($name)) !== null) {
        throw new InvalidArgumentException($p);
    }
    if (($p = n8n_package_version_problem($version)) !== null) {
        throw new InvalidArgumentException($p);
    }
    if ($integrity !== '' && !preg_match('/^sha512-[A-Za-z0-9+\/=]{40,}$/', $integrity)) {
        throw new InvalidArgumentException('Package checksum must be a sha512 integrity string.');
    }
    $db = n8n_packages_db($db);
    $stmt = $db->prepare(
        'INSERT INTO n8n_packages (name, version, integrity, allow_unverified, note, approved_by, approved_at, status, last_checked_at, last_error)
         VALUES (:name, :version, :integrity, :allow_unverified, :note, :approved_by, CURRENT_TIMESTAMP, :status, NULL, :last_error)
         ON CONFLICT(name) DO UPDATE SET
           version = excluded.version,
           integrity = excluded.integrity,
           allow_unverified = excluded.allow_unverified,
           note = excluded.note,
           approved_by = excluded.approved_by,
           approved_at = CURRENT_TIMESTAMP,
           status = excluded.status,
           last_checked_at = NULL,
           last_error = excluded.last_error'
    );
    $stmt->bindValue(':name', $name, SQLITE3_TEXT);
    $stmt->bindValue(':version', $version, SQLITE3_TEXT);
    $stmt->bindValue(':integrity', $integrity, SQLITE3_TEXT);
    $stmt->bindValue(':allow_unverified', !empty($row['allow_unverified']) ? 1 : 0, SQLITE3_INTEGER);
    $stmt->bindValue(':note', substr((string)($row['note'] ?? ''), 0, 2000), SQLITE3_TEXT);
    $stmt->bindValue(':approved_by', substr((string)($row['approved_by'] ?? ''), 0, 128), SQLITE3_TEXT);
    $stmt->bindValue(':status', substr((string)($row['status'] ?? 'approved'), 0, 32), SQLITE3_TEXT);
    $stmt->bindValue(':last_error', substr((string)($row['last_error'] ?? ''), 0, 500), SQLITE3_TEXT);
    $stmt->execute();
    $q = $db->prepare('SELECT id FROM n8n_packages WHERE name = :name');
    $q->bindValue(':name', $name, SQLITE3_TEXT);
    $r = $q->execute()->fetchArray(SQLITE3_ASSOC);
    return $r ? (int)$r['id'] : 0;
}

function n8n_packages_remove(int $id, ?SQLite3 $db = null): void
{
    $db = n8n_packages_db($db);
    $stmt = $db->prepare('DELETE FROM n8n_packages WHERE id = :id');
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    $stmt->execute();
}

/** Approved rows shaped for the N8N_COMMUNITY_PACKAGES environment value. */
function n8n_packages_desired(?SQLite3 $db = null): array
{
    $out = [];
    foreach (n8n_packages_all($db) as $row) {
        $out[] = [
            'name' => (string)$row['name'],
            'version' => (string)$row['version'],
            'checksum' => (string)$row['integrity'],
        ];
    }
    return $out;
}

/** Compare on-disk installed packages with the approved list. */
function n8n_packages_status(array $installed, array $approved): array
{
    $byName = [];
    foreach ($installed as $pkg) {
        $name = (string)($pkg['name'] ?? '');
        if ($name !== '') {
            $byName[$name] = (string)($pkg['version'] ?? '');
        }
    }
    $approvedNames = [];
    $out = [];
    foreach ($approved as $pkg) {
        $name = (string)($pkg['name'] ?? '');
        if ($name === '') {
            continue;
        }
        $approvedNames[$name] = true;
        $expected = (string)($pkg['version'] ?? '');
        $actual = $byName[$name] ?? '';
        $out[] = [
            'name' => $name,
            'expected' => $expected,
            'actual' => $actual,
            'ok' => $actual !== '' && $actual === $expected,
        ];
    }
    foreach ($byName as $name => $version) {
        if (!isset($approvedNames[$name])) {
            $out[] = [
                'name' => $name,
                'expected' => '',
                'actual' => $version,
                'ok' => true,
            ];
        }
    }
    return $out;
}

/** Persist the on-disk verification result for approved rows. */
function n8n_packages_record_status(array $status, ?SQLite3 $db = null): void
{
    $db = n8n_packages_db($db);
    $stmt = $db->prepare(
        "UPDATE n8n_packages
         SET status = :status, last_checked_at = CURRENT_TIMESTAMP, last_error = :last_error
         WHERE name = :name"
    );
    foreach ($status as $item) {
        $name = (string)($item['name'] ?? '');
        if ($name === '') {
            continue;
        }
        if (($item['expected'] ?? '') === '' && ($item['ok'] ?? false) === true) {
            continue; // unapproved extra package, not an approved row
        }
        $ok = !empty($item['ok']);
        $error = $ok ? '' : ('Installed version ' . (($item['actual'] ?? '') === '' ? 'missing' : (string)$item['actual'])
            . ', expected ' . (string)($item['expected'] ?? ''));
        $stmt->bindValue(':status', $ok ? 'ok' : 'failed', SQLITE3_TEXT);
        $stmt->bindValue(':last_error', $error, SQLITE3_TEXT);
        $stmt->bindValue(':name', $name, SQLITE3_TEXT);
        $stmt->execute();
        $stmt->reset();
    }
}

/** Split name@exact-version. Scoped names keep their leading @. */
function n8n_package_split_spec(string $spec): array
{
    $spec = trim($spec);
    $at = strrpos($spec, '@');
    if ($at === false || $at <= 0) {
        throw new InvalidArgumentException('Enter a package as name@version (for example n8n-nodes-foo@1.2.3).');
    }
    return [substr($spec, 0, $at), substr($spec, $at + 1)];
}

/** Merge packages into a desired list, replacing entries with the same name. */
function n8n_packages_merge(array $desired, array $add): array
{
    $byName = [];
    $order = [];
    foreach (array_merge($desired, $add) as $pkg) {
        $name = (string)($pkg['name'] ?? '');
        if ($name === '') {
            continue;
        }
        if (!isset($byName[$name])) {
            $order[] = $name;
        }
        $byName[$name] = [
            'name' => $name,
            'version' => (string)($pkg['version'] ?? ''),
            'checksum' => (string)($pkg['checksum'] ?? ''),
        ];
    }
    $out = [];
    foreach ($order as $name) {
        $out[] = $byName[$name];
    }
    return $out;
}

/** JSON note stored on the package row for the review UI. */
function n8n_package_note(array $info, bool $verified): string
{
    $scripts = [];
    foreach ((array)($info['install_scripts'] ?? []) as $script) {
        if (is_string($script) && $script !== '') {
            $scripts[] = $script;
        }
    }
    $note = json_encode([
        'description' => substr((string)($info['description'] ?? ''), 0, 400),
        'deprecated' => substr((string)($info['deprecated'] ?? ''), 0, 200),
        'install_scripts' => array_values(array_unique($scripts)),
        'verified' => $verified,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return $note === false ? '{}' : $note;
}
