<?php
/**
 * Render the NCC Caddyfile from deploy/caddy/Caddyfile.template.
 *
 * Env:
 *   NCC_DOMAIN       NCC hostname or IPv4 address (empty -> plain HTTP on :80)
 *   NCC_ALIAS_HOSTS  comma-separated extra hostnames/IPs served alongside NCC (optional)
 *   N8N_DOMAIN       public n8n hostname for webhooks/forms (empty -> no n8n site)
 *   N8N_EDITOR_PORT  private port for the n8n editor on the NCC host (default 9443)
 *   ACME_EMAIL       optional Let's Encrypt contact email
 *   NCC_TLS          internal | none | empty (IP addresses default to internal)
 *   NCC_TLS_CERT     optional certificate file for the NCC site
 *   NCC_TLS_KEY      optional private key file for the NCC site
 *   INSTALL_DIR      NCC install path (default /var/www/ncc)
 *   FPM_SOCK         PHP-FPM address, for example unix:/run/php/php8.2-fpm.sock
 *   COLLAB_PORT      collab WebSocket port (default 8787)
 *   OUTPUT           output path (default /etc/caddy/Caddyfile)
 */

$domainRe = '/^[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?)+$/';
$nccDomain = trim((string)getenv('NCC_DOMAIN'));
$nccIsIp = $nccDomain !== '' && filter_var($nccDomain, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
$nccAliasInput = trim((string)getenv('NCC_ALIAS_HOSTS'));
$nccAliases = [];
$n8nDomain = trim((string)getenv('N8N_DOMAIN'));
$n8nEditorPort = (int)(getenv('N8N_EDITOR_PORT') ?: 9443);
$acmeEmail = trim((string)getenv('ACME_EMAIL'));
$nccTlsMode = trim((string)getenv('NCC_TLS'));
$nccTlsCert = trim((string)getenv('NCC_TLS_CERT'));
$nccTlsKey = trim((string)getenv('NCC_TLS_KEY'));
$installDir = rtrim(trim((string)getenv('INSTALL_DIR')) ?: '/var/www/ncc', '/');
$fpmSock = trim((string)getenv('FPM_SOCK')) ?: 'unix:/run/php/php-fpm.sock';
$collabPort = (int)(getenv('COLLAB_PORT') ?: 8787);
$output = trim((string)getenv('OUTPUT')) ?: '/etc/caddy/Caddyfile';
$templatePath = __DIR__ . '/Caddyfile.template';

if ($nccDomain !== '' && !$nccIsIp && !preg_match($domainRe, $nccDomain)) {
    fwrite(STDERR, "Invalid ncc domain: {$nccDomain}\n");
    exit(1);
}
if ($nccAliasInput !== '') {
    foreach (preg_split('/[\s,]+/', $nccAliasInput) as $alias) {
        if ($alias === '') {
            continue;
        }
        $aliasIsIp = filter_var($alias, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        if (!$aliasIsIp && !preg_match($domainRe, $alias)) {
            fwrite(STDERR, "Invalid NCC alias host: {$alias}\n");
            exit(1);
        }
        if ($alias === $nccDomain || in_array($alias, $nccAliases, true)) {
            continue;
        }
        $nccAliases[] = $alias;
    }
}
if ($n8nDomain !== '' && ($n8nDomain === $nccDomain || !preg_match($domainRe, $n8nDomain))) {
    fwrite(STDERR, "Invalid n8n domain: {$n8nDomain}\n");
    exit(1);
}
if ($n8nDomain !== '' && ($n8nDomain === $nccDomain || in_array($n8nDomain, $nccAliases, true))) {
    fwrite(STDERR, "The n8n domain must differ from the NCC domain.\n");
    exit(1);
}
if ($acmeEmail !== '' && !filter_var($acmeEmail, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Invalid ACME email address: {$acmeEmail}\n");
    exit(1);
}
if ($collabPort < 1 || $collabPort > 65535) {
    fwrite(STDERR, "Invalid collab port: {$collabPort}\n");
    exit(1);
}
if ($n8nEditorPort < 1 || $n8nEditorPort > 65535 || in_array($n8nEditorPort, [80, 443], true)) {
    fwrite(STDERR, "Invalid n8n editor port: {$n8nEditorPort} (choose a free port other than 80/443)\n");
    exit(1);
}
if (($nccTlsCert === '') !== ($nccTlsKey === '')) {
    fwrite(STDERR, "Set both NCC_TLS_CERT and NCC_TLS_KEY, or neither.\n");
    exit(1);
}
if ($nccTlsMode !== '' && !in_array($nccTlsMode, ['internal', 'none'], true)) {
    fwrite(STDERR, "NCC_TLS must be internal, none or empty.\n");
    exit(1);
}

$global = '';
if ($acmeEmail !== '' && (($nccDomain !== '' && !$nccIsIp) || $n8nDomain !== '')) {
    $global = "{\n    email {$acmeEmail}\n}";
}
// An IP address cannot get a public ACME certificate. When a hostname is
// configured it is the canonical origin and any IPv4 aliases only redirect to
// it; a hostname is never downgraded to Caddy's internal CA just because an IP
// is also listed. IP-only installs keep the internal CA (or plain HTTP).
$nccNoTls = $nccTlsMode === 'none';
$nccScheme = $nccNoTls ? 'http' : 'https';
$nccHosts = $nccDomain === '' ? [] : array_merge([$nccDomain], $nccAliases);
$nccHostnames = [];
$nccIps = [];
foreach ($nccHosts as $h) {
    if (filter_var($h, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        $nccIps[] = $h;
    } else {
        $nccHostnames[] = $h;
    }
}
$nccCanonicalHost = $nccHostnames[0] ?? null;
$nccServeHosts = $nccHostnames ?: $nccIps;
if ($nccDomain === '') {
    $nccSite = 'http://:80';
} elseif ($nccNoTls) {
    $nccSite = implode(', ', array_map(static fn($h) => "http://{$h}", $nccServeHosts));
} else {
    $nccSite = implode(', ', $nccServeHosts);
}
$nccTls = '';
if ($nccDomain !== '' && !$nccNoTls) {
    if ($nccTlsCert !== '' && $nccTlsKey !== '') {
        $nccTls = "    tls {$nccTlsCert} {$nccTlsKey}\n";
    } elseif ($nccTlsMode === 'internal' || $nccHostnames === []) {
        $nccTls = "    tls internal\n";
    }
}
// HSTS on a certificate the browser does not trust locks the user out with no
// way to add an exception, so only send it when TLS is real (ACME or custom).
$nccHsts = ($nccHostnames !== [] && !$nccNoTls && $nccTls !== "    tls internal\n")
    ? "        Strict-Transport-Security \"max-age=31536000; includeSubDomains\"\n"
    : '';
// Raw-IP convenience address: no certificate can be valid for a private IP,
// so redirect over plain HTTP to the canonical hostname.
$nccRedirectSite = '';
if ($nccCanonicalHost !== null && $nccIps !== []) {
    $ipAddrs = implode(', ', array_map(static fn($ip) => "http://{$ip}", $nccIps));
    $target = ($nccNoTls ? 'http' : 'https') . "://{$nccCanonicalHost}{uri}";
    $nccRedirectSite = <<<CADDY
# ── Raw-IP convenience redirect (no certificate is valid for a private IP) ────
{$ipAddrs} {
    redir {$target}
}
CADDY;
}
$nccOrigins = array_map(static fn($h) => "{$nccScheme}://{$h}", $nccServeHosts);
$nccOrigin = $nccOrigins[0] ?? '';
$nccFrameAncestors = implode(' ', $nccOrigins);
if (strpos($fpmSock, 'unix:') === 0) {
    // Caddy unix socket upstreams use the form unix//absolute/path.
    $fpm = 'unix//' . ltrim(substr($fpmSock, 5), '/');
} else {
    $fpm = $fpmSock;
}

// Private n8n editor: same host as NCC, separate port, private networks only.
// The editor is embedded in the NCC Automations tab; it is never served on the
// public n8n hostname.
$n8nEditorSite = '';
if ($n8nDomain !== '') {
    if ($nccDomain === '') {
        $editorAddr = "http://:{$n8nEditorPort}";
        $editorTls = '';
        $editorFrame = '';
    } else {
        $editorAddr = implode(', ', array_map(
            static fn($h) => "{$nccScheme}://{$h}:{$n8nEditorPort}",
            $nccServeHosts
        ));
        $editorTls = $nccNoTls ? '' : $nccTls;
        $editorFrame = "        Content-Security-Policy \"frame-ancestors {$nccFrameAncestors}\"\n";
    }
    $n8nEditorSite = <<<CADDY
# ── n8n editor (private networks only, embedded in NCC) ──────────────────────
{$editorAddr} {
{$editorTls}    encode zstd gzip

    header {
{$nccHsts}        X-Content-Type-Options "nosniff"
        -X-Frame-Options
        Referrer-Policy "strict-origin-when-cross-origin"
        Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=()"
        -Server
{$editorFrame}    }

    @private remote_ip private_ranges
    route {
        handle @private {
            reverse_proxy 127.0.0.1:5678 {
                flush_interval -1
            }
        }
        handle {
            respond "Not found" 404
        }
    }
}
CADDY;
}

// Public n8n hostname: machine endpoints only (webhooks, forms, OAuth callback).
$n8nSite = '';
if ($n8nDomain !== '') {
    $n8nSite = <<<CADDY
# ── n8n public endpoints ─────────────────────────────────────────────────────
{$n8nDomain} {
    encode zstd gzip

    header {
        Strict-Transport-Security "max-age=31536000; includeSubDomains"
        X-Content-Type-Options "nosniff"
        -X-Frame-Options
        X-Frame-Options "DENY"
        Content-Security-Policy "frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'"
        Referrer-Policy "strict-origin-when-cross-origin"
        Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=()"
        -Server
    }

    # Only machine endpoints are reachable from the public internet. The n8n
    # editor, login, setup and API are never exposed on this hostname.
    @public_paths path /webhook/* /webhook-waiting/* /form/* /form-waiting/* /mcp/* /rest/oauth2-credential/callback /assets/* /healthz

    route {
        handle @public_paths {
            reverse_proxy 127.0.0.1:5678 {
                flush_interval -1
            }
        }
        handle {
            respond "Not found" 404
        }
    }
}
CADDY;
}

$template = file_get_contents($templatePath);
if ($template === false) {
    fwrite(STDERR, "Cannot read template: {$templatePath}\n");
    exit(1);
}
$out = str_replace(
    ['__GLOBAL_BLOCK__', '__NCC_SITE__', '__NCC_TLS__', '__NCC_HSTS__', '__NCC_REDIRECT_SITE__', '__N8N_EDITOR_SITE__', '__N8N_SITE__', '__FPM_SOCK__', '__COLLAB_PORT__', '__INSTALL_DIR__'],
    [$global, $nccSite, $nccTls, $nccHsts, $nccRedirectSite, $n8nEditorSite, $n8nSite, $fpm, (string)$collabPort, $installDir],
    $template
);
$out = preg_replace("/\n{3,}/", "\n\n", $out);

$dir = dirname($output);
if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
    fwrite(STDERR, "Cannot create {$dir}\n");
    exit(1);
}
$tmp = $output . '.tmp-' . getmypid();
if (file_put_contents($tmp, $out) === false) {
    fwrite(STDERR, "Cannot write {$tmp}\n");
    exit(1);
}
@chmod($tmp, 0644);
if (!@rename($tmp, $output)) {
    @unlink($tmp);
    fwrite(STDERR, "Cannot move file to {$output}\n");
    exit(1);
}
echo "Wrote {$output}\n";
