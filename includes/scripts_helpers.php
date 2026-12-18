<?php
/**
 * Script hosting helpers: validation, git-backed storage, history, allowlist
 * and collaborative-editor tokens.
 *
 * Script files live outside the web docroot in a git repository owned by the
 * web user. PHP never loops over files to discover scripts: every script is
 * created through the API, registered in the `scripts` table, and validated.
 */

function scripts_repo_path(): string
{
    $env = getenv('NCC_SCRIPTS_REPO');
    if ($env !== false && $env !== '') {
        return rtrim($env, '/');
    }
    try {
        $cfg = get_config();
        $p = (string)($cfg['scripts_repo_path'] ?? '/var/lib/ncc/scripts');
    } catch (Throwable $e) {
        $p = '/var/lib/ncc/scripts';
    }
    return rtrim($p, '/');
}

function scripts_state_dir(): string
{
    $env = getenv('NCC_COLLAB_STATE_DIR');
    if ($env !== false && $env !== '') {
        return rtrim($env, '/');
    }
    try {
        $cfg = get_config();
        $p = (string)($cfg['collab_state_dir'] ?? '/var/lib/ncc/collab-state');
    } catch (Throwable $e) {
        $p = '/var/lib/ncc/collab-state';
    }
    return rtrim($p, '/');
}

function scripts_max_bytes(): int
{
    try {
        $cfg = get_config();
        return max(1024, (int)($cfg['script_max_bytes'] ?? 262144));
    } catch (Throwable $e) {
        return 262144;
    }
}

/** Script names are simple ASCII .rsc basenames. No paths, no hidden files. */
function script_name_valid(string $name): bool
{
    return (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,62}\.rsc$/', $name);
}

/** Remove a UTF-8 BOM and normalise line endings. */
function scripts_normalize_content(string $content): string
{
    if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
        $content = substr($content, 3);
    }
    return str_replace(["\r\n", "\r"], "\n", $content);
}

/** Return an error message if the content is unsafe or invalid, else null. */
function script_content_problem(string $content): ?string
{
    if (trim($content) === '') {
        return 'The script is empty.';
    }
    if (strlen($content) > scripts_max_bytes()) {
        return 'The script is larger than ' . scripts_max_bytes() . ' bytes.';
    }
    if (!mb_check_encoding($content, 'UTF-8')) {
        return 'The script must be UTF-8 text.';
    }
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $content)) {
        return 'The script contains control characters that are not allowed.';
    }
    return null;
}

// ── Git storage ──────────────────────────────────────────────────────────────

/**
 * Run git in the script repository without a shell.
 * Returns ['code' => int, 'out' => string, 'err' => string].
 */
function scripts_git_run(array $args, string $author = 'NCC', ?string $repo = null): array
{
    $repo = $repo ?? scripts_repo_path();
    $git = getenv('NCC_GIT_BIN') ?: 'git';
    $cmd = array_merge([$git, '-c', 'core.hooksPath=/dev/null', '-c', 'safe.directory=*', '-c', 'commit.gpgsign=false'], $args);
    $env = [
        'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
        'HOME' => sys_get_temp_dir(),
        'LC_ALL' => 'C',
        'LANG' => 'C',
        'GIT_CONFIG_NOSYSTEM' => '1',
        'GIT_CONFIG_GLOBAL' => '/dev/null',
        'GIT_TERMINAL_PROMPT' => '0',
        'GIT_OPTIONAL_LOCKS' => '0',
        'GIT_AUTHOR_NAME' => $author,
        'GIT_AUTHOR_EMAIL' => 'ncc@localhost',
        'GIT_COMMITTER_NAME' => 'NCC Script Host',
        'GIT_COMMITTER_EMAIL' => 'ncc@localhost',
    ];
    $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = @proc_open($cmd, $spec, $pipes, $repo, $env);
    if (!is_resource($proc)) {
        return ['code' => 127, 'out' => '', 'err' => 'git could not start'];
    }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return ['code' => $code, 'out' => (string)$out, 'err' => trim((string)$err)];
}

/** Create the repository if it does not exist yet. */
function scripts_git_ensure_repo(?string $repo = null): void
{
    $repo = $repo ?? scripts_repo_path();
    if (!is_dir($repo)) {
        if (!@mkdir($repo, 0750, true) && !is_dir($repo)) {
            throw new RuntimeException('Cannot create script repository directory.');
        }
    }
    if (!is_dir($repo . '/.git')) {
        $r = scripts_git_run(['init', '-q', '-b', 'main'], 'NCC', $repo);
        if ($r['code'] !== 0) {
            // Older git without -b
            $r = scripts_git_run(['init', '-q'], 'NCC', $repo);
            if ($r['code'] !== 0) {
                throw new RuntimeException('git init failed: ' . $r['err']);
            }
        }
    }
}

/** Write content atomically inside the repo and commit it. */
function scripts_git_commit_file(string $name, string $content, string $author, string $message, ?string $repo = null): array
{
    if (!script_name_valid($name)) {
        throw new InvalidArgumentException('Invalid script name.');
    }
    $repo = $repo ?? scripts_repo_path();
    scripts_git_ensure_repo($repo);
    $path = $repo . '/' . $name;
    $tmp = $repo . '/.ncc-tmp-' . bin2hex(random_bytes(6));
    if (file_put_contents($tmp, $content, LOCK_EX) === false) {
        throw new RuntimeException('Could not write the script file.');
    }
    @chmod($tmp, 0640);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        throw new RuntimeException('Could not move the script file into place.');
    }
    $r = scripts_git_run(['add', '--', $name], $author, $repo);
    if ($r['code'] !== 0) {
        throw new RuntimeException('git add failed: ' . $r['err']);
    }
    $check = scripts_git_run(['diff', '--cached', '--quiet', '--', $name], $author, $repo);
    if ($check['code'] === 0) {
        // No change from the current version.
        return ['changed' => false, 'hash' => '', 'short' => ''];
    }
    $msg = trim(preg_replace('/[\r\n]+/', ' ', $message) ?? 'Update script');
    if ($msg === '') $msg = 'Update ' . $name;
    $r = scripts_git_run(['commit', '-q', '-m', $msg, '--', $name], $author, $repo);
    if ($r['code'] !== 0) {
        throw new RuntimeException('git commit failed: ' . $r['err']);
    }
    $full = scripts_git_run(['rev-parse', 'HEAD'], $author, $repo);
    $short = scripts_git_run(['rev-parse', '--short', 'HEAD'], $author, $repo);
    return [
        'changed' => true,
        'hash' => trim($full['out']),
        'short' => trim($short['out']),
    ];
}

/** Commit history for one script, newest first. */
function scripts_history(string $name, int $limit = 50, ?string $repo = null): array
{
    if (!script_name_valid($name)) return [];
    $limit = max(1, min(200, $limit));
    $r = scripts_git_run(
        ['log', '-n', (string)$limit, '--format=%H%x1f%an%x1f%aI%x1f%s%x1e', '--', $name],
        'NCC', $repo
    );
    if ($r['code'] !== 0 || trim($r['out']) === '') return [];
    $rows = [];
    foreach (explode("\x1e", $r['out']) as $rec) {
        $rec = ltrim($rec, "\n");
        if ($rec === '') continue;
        $p = explode("\x1f", $rec);
        if (count($p) < 4) continue;
        $rows[] = [
            'hash' => $p[0],
            'short' => substr($p[0], 0, 7),
            'author' => $p[1],
            'date' => $p[2],
            'subject' => $p[3],
        ];
    }
    return $rows;
}

/** Read the content of a script at a specific commit. Returns null if absent. */
function scripts_show_version(string $name, string $hash, ?string $repo = null): ?string
{
    if (!script_name_valid($name) || !preg_match('/^[0-9a-f]{7,40}$/', $hash)) return null;
    $r = scripts_git_run(['show', $hash . ':' . $name], 'NCC', $repo);
    if ($r['code'] !== 0) return null;
    return $r['out'];
}

/** Read current committed content from disk. Returns null if absent. */
function scripts_read_current(string $name, ?string $repo = null): ?string
{
    if (!script_name_valid($name)) return null;
    $repo = $repo ?? scripts_repo_path();
    $path = $repo . '/' . $name;
    if (!is_file($path) || !is_readable($path)) return null;
    $c = file_get_contents($path);
    return $c === false ? null : $c;
}

/** Remove a script from the working tree and history HEAD. */
function scripts_git_delete_file(string $name, string $author, string $message, ?string $repo = null): void
{
    if (!script_name_valid($name)) {
        throw new InvalidArgumentException('Invalid script name.');
    }
    $repo = $repo ?? scripts_repo_path();
    scripts_git_ensure_repo($repo);
    if (!is_file($repo . '/' . $name)) {
        return;
    }
    $r = scripts_git_run(['rm', '-q', '--', $name], $author, $repo);
    if ($r['code'] !== 0) {
        throw new RuntimeException('git rm failed: ' . $r['err']);
    }
    $r = scripts_git_run(['commit', '-q', '-m', $message, '--', $name], $author, $repo);
    if ($r['code'] !== 0 && stripos($r['err'], 'nothing to commit') === false) {
        throw new RuntimeException('git commit failed: ' . $r['err']);
    }
}

/** Changed files count / status for a script (small helper for UI). */
function scripts_file_size(string $name, ?string $repo = null): int
{
    $repo = $repo ?? scripts_repo_path();
    $path = $repo . '/' . $name;
    return is_file($path) ? (int)filesize($path) : 0;
}

// ── Fetch allowlist ──────────────────────────────────────────────────────────

/** True if an IP matches an IP or CIDR entry (IPv4 or IPv6). */
function scripts_ip_matches(string $ip, string $cidr): bool
{
    $ipBin = @inet_pton($ip);
    if ($ipBin === false) return false;
    $cidr = trim($cidr);
    if ($cidr === '') return false;
    if (strpos($cidr, '/') === false) {
        $netBin = @inet_pton($cidr);
        return $netBin !== false && $netBin === $ipBin;
    }
    [$net, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
    $netBin = @inet_pton((string)$net);
    if ($netBin === false || strlen($netBin) !== strlen($ipBin)) return false;
    if (!is_numeric($bits)) return false;
    $bits = (int)$bits;
    $max = strlen($ipBin) * 8;
    if ($bits < 0 || $bits > $max) return false;
    $fullBytes = intdiv($bits, 8);
    $remBits = $bits % 8;
    if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($netBin, 0, $fullBytes)) {
        return false;
    }
    if ($remBits > 0) {
        $mask = (0xFF << (8 - $remBits)) & 0xFF;
        if ((ord($ipBin[$fullBytes]) & $mask) !== (ord($netBin[$fullBytes]) & $mask)) {
            return false;
        }
    }
    return true;
}

/** Split the allowlist setting into clean entries. */
function scripts_parse_allowlist(string $raw): array
{
    $entries = [];
    foreach (preg_split('/[\s,]+/', $raw) ?: [] as $entry) {
        $entry = trim($entry);
        if ($entry !== '') $entries[] = $entry;
    }
    return array_values(array_unique($entries));
}

/** Validate allowlist entries; returns list of bad entries. */
function scripts_allowlist_errors(string $raw): array
{
    $bad = [];
    foreach (scripts_parse_allowlist($raw) as $entry) {
        if (strpos($entry, '/') === false) {
            if (!filter_var($entry, FILTER_VALIDATE_IP)) $bad[] = $entry;
            continue;
        }
        [$net, $bits] = array_pad(explode('/', $entry, 2), 2, null);
        if (!filter_var($net, FILTER_VALIDATE_IP) || !is_numeric($bits)) { $bad[] = $entry; continue; }
        $max = strpos((string)$net, ':') !== false ? 128 : 32;
        if ((int)$bits < 0 || (int)$bits > $max) $bad[] = $entry;
    }
    return $bad;
}

function scripts_source_allowed(string $ip): bool
{
    $raw = setting_get('scripts_allowed_sources', '');
    foreach (scripts_parse_allowlist($raw) as $entry) {
        if (scripts_ip_matches($ip, $entry)) return true;
    }
    return false;
}

// ── Fetch log ────────────────────────────────────────────────────────────────

function scripts_log_fetch(string $name, string $ip, int $status, string $ua = ''): void
{
    try {
        $db = get_db();
        $stmt = $db->prepare(
            'INSERT INTO script_fetch_log (script_name, ip, status, user_agent) VALUES (:n, :i, :s, :u)'
        );
        $stmt->bindValue(':n', $name, SQLITE3_TEXT);
        $stmt->bindValue(':i', $ip, SQLITE3_TEXT);
        $stmt->bindValue(':s', $status, SQLITE3_INTEGER);
        $stmt->bindValue(':u', substr($ua, 0, 255), SQLITE3_TEXT);
        $stmt->execute();
        if (random_int(1, 50) === 1) {
            $db->exec("DELETE FROM script_fetch_log WHERE created_at < '" . gmdate('Y-m-d H:i:s', time() - 30 * 86400) . "'");
        }
    } catch (Throwable $e) {
        // Logging must never block a script fetch.
    }
}

// ── Collaborative editor tokens ──────────────────────────────────────────────

function scripts_collab_secret(): string
{
    $env = getenv('NCC_COLLAB_SECRET');
    if ($env !== false && $env !== '') return $env;
    try {
        $cfg = get_config();
        if (!empty($cfg['collab_secret'])) return (string)$cfg['collab_secret'];
        $keyHex = (string)($cfg['encryption_key'] ?? '');
        if ($keyHex !== '' && ctype_xdigit($keyHex)) {
            return hash_hmac('sha256', 'ncc-collab', hex2bin($keyHex));
        }
    } catch (Throwable $e) {
    }
    return '';
}

function scripts_b64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function scripts_b64url_decode(string $data): string
{
    $pad = strlen($data) % 4;
    if ($pad) $data .= str_repeat('=', 4 - $pad);
    return base64_decode(strtr($data, '-_', '+/')) ?: '';
}

/** Short-lived signed token for the collaboration WebSocket. */
function scripts_collab_token(string $name, int $userId, string $username, bool $canEdit = true, int $ttl = 300, string $sessionHash = ''): string
{
    $secret = scripts_collab_secret();
    if ($secret === '') {
        throw new RuntimeException('Collaboration secret is not configured.');
    }
    $payload = scripts_b64url_encode(json_encode([
        'u' => $userId,
        'n' => $username,
        's' => $name,
        'e' => $canEdit ? 1 : 0,
        'sid' => $sessionHash,
        'iat' => time(),
        'exp' => time() + $ttl,
    ], JSON_UNESCAPED_SLASHES));
    $sig = scripts_b64url_encode(hash_hmac('sha256', $payload, $secret, true));
    return $payload . '.' . $sig;
}

/** Call a loopback endpoint on the collab service. Best effort; returns decoded JSON or null. */
function scripts_collab_request(string $path, array $payload, float $timeout = 1.0): ?array
{
    $secret = scripts_collab_secret();
    if ($secret === '') return null;
    $port = (int)(get_config()['collab_port'] ?? 8787);
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'timeout' => $timeout,
            'ignore_errors' => true,
            'header' => "Content-Type: application/json\r\nX-Collab-Secret: {$secret}\r\n",
            'content' => json_encode($payload),
        ],
    ]);
    $raw = @file_get_contents("http://127.0.0.1:{$port}{$path}", false, $ctx);
    if (!is_string($raw) || $raw === '') return null;
    $out = json_decode($raw, true);
    return is_array($out) ? $out : null;
}

/** Ask the collab service to drop a room (after restore/delete). Best effort. */
function scripts_collab_invalidate(string $name): void
{
    if (!script_name_valid($name)) return;
    scripts_collab_request('/internal/invalidate', ['script' => $name]);
}

/** Disconnect a user's live collaboration sockets after logout/session revocation. */
function scripts_collab_revoke_user(int $userId, string $exceptSid = '', string $onlySid = ''): void
{
    if ($userId <= 0) return;
    $payload = ['user' => $userId];
    if ($exceptSid !== '') $payload['except_sid'] = $exceptSid;
    if ($onlySid !== '') $payload['sid'] = $onlySid;
    scripts_collab_request('/internal/revoke', $payload, 0.3);
}

/** Broadcast a saved notice to everyone editing this script. Best effort. */
function scripts_collab_notify_saved(string $name, string $by, string $commit): void
{
    if (!script_name_valid($name)) return;
    scripts_collab_request('/internal/saved', ['script' => $name, 'by' => $by, 'commit' => $commit]);
}

/** Scripts with active editors: [name => [{name, color}, ...]]. Best effort. */
function scripts_collab_rooms(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $res = scripts_collab_request('/internal/rooms', []);
    $cache = [];
    if ($res && isset($res['rooms']) && is_array($res['rooms'])) {
        foreach ($res['rooms'] as $n => $users) {
            if (is_string($n) && script_name_valid($n) && is_array($users)) {
                $clean = [];
                foreach ($users as $u) {
                    if (is_array($u) && !empty($u['name'])) {
                        $clean[] = [
                            'name' => (string)$u['name'],
                            'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)($u['color'] ?? '')) ? $u['color'] : '',
                        ];
                    }
                }
                $cache[$n] = $clean;
            }
        }
    }
    return $cache;
}

/** Public URL for a script, derived from settings or the current request. */
function scripts_public_base_url(): string
{
    $configured = trim(setting_get('scripts_public_base_url', ''));
    if ($configured !== '') return rtrim($configured, '/');
    $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '' || !preg_match('/^(?:[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?|\[[0-9A-Fa-f:.]+\])(?::\d{1,5})?$/', $host)) {
        return '';
    }
    $scheme = auth_is_https() ? 'https' : 'http';
    return $scheme . '://' . $host;
}
