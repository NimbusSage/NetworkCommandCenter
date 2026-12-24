# Installation

## Install Options

Interactive installs ask for the NCC domain, whether to install n8n, the n8n domain, a Let's Encrypt contact email and the script-fetch allowlist. For unattended installs, set environment variables:

| Variable | Meaning |
|----------|---------|
| `NCC_INSTALL_DIR` | Install path (default `/var/www/ncc`) |
| `NCC_DOMAIN` | NCC hostname or private IPv4 address, for example `ncc.example.com` or `10.0.0.20` (blank = plain HTTP on port 80) |
| `NCC_ALIAS_HOSTS` | Optional comma-separated extra hostnames/IPs served alongside NCC (for example the private IP, so IP login and hostname login both work) |
| `NCC_TLS` | `internal` for Caddy's local CA (default for IP addresses), `none` for plain HTTP, or empty for automatic Let's Encrypt on a public hostname |
| `NCC_TLS_CERT` / `NCC_TLS_KEY` | Optional certificate and private key paths for a custom internal certificate |
| `N8N_DOMAIN` | Public n8n domain for webhooks/forms, for example `n8n.example.com` |
| `NCC_WITH_N8N` | `1` to install n8n, `0` to skip |
| `N8N_EDITOR_PORT` | Private port for the n8n editor on the NCC host (default `9443`; never forward it publicly) |
| `NCC_ACME_EMAIL` | Optional Let's Encrypt contact email |
| `NCC_SCRIPTS_ALLOWLIST` | Comma-separated source IPs/CIDRs allowed to fetch `/scripts/*.rsc` |
| `NCC_NONINTERACTIVE` | `1` to skip all prompts |
| `N8N_VERSION` | n8n npm version to install (default `2.50.15`) |
| `NCC_N8N_AUTO_UPDATE` | `1` to enable the weekly n8n auto-update timer (off by default) |

```bash
sudo NCC_DOMAIN=ncc.example.com NCC_WITH_N8N=1 N8N_DOMAIN=n8n.example.com \
     NCC_ACME_EMAIL=ops@example.com NCC_SCRIPTS_ALLOWLIST=203.0.113.10,198.51.100.0/24 \
     ./install.sh
```

## Custom Install Path

```bash
sudo NCC_INSTALL_DIR=/opt/ncc ./install.sh
```

## Manual Install

```bash
# 1. Copy files to your web root
cp -r . /var/www/ncc
cd /var/www/ncc

# 2. Install PHP dependencies
composer install --no-dev --optimize-autoloader

# 3. Create config from template
cp config/app.example.php config/app.php

# 4. Generate an encryption key and put it in config/app.php
openssl rand -hex 32
# Edit config/app.php → set 'encryption_key' to the generated value

# 5. Set permissions
chown -R www-data:www-data /var/www/ncc
chmod -R 750 /var/www/ncc
chmod -R 770 /var/www/ncc/database
chmod 640 /var/www/ncc/config/app.php

# 6. Create the script repository and settings folders
sudo -u www-data git init -b main /var/lib/ncc/scripts
sudo install -d -m 750 -o www-data -g www-data /var/lib/ncc/collab-state

# 7. Configure Caddy (see Caddy Configuration section below)

# 8. (Optional) Install the Alert Scheduler cron job
echo '* * * * * www-data php /var/www/ncc/public/api/alert_dispatch.php' > /etc/cron.d/ncc-alerts
chmod 644 /etc/cron.d/ncc-alerts
```

## Caddy Configuration

New installs use **Caddy**. The installer renders `/etc/caddy/Caddyfile` from `deploy/caddy/Caddyfile.template` using `deploy/caddy/render.php`, validates it with `caddy validate`, then starts Caddy. Named public hostnames get automatic Let's Encrypt HTTPS. A private IPv4 address gets HTTPS from Caddy's internal CA by default, or you can supply your own certificate and key with `NCC_TLS_CERT` and `NCC_TLS_KEY`. When both a hostname and an IPv4 alias are configured, the hostname is the canonical origin and the IP only redirects to it over plain HTTP, because no public CA can issue a certificate for a private IP.

The generated Caddyfile provides:

- automatic HTTPS and HTTP→HTTPS redirects for named domains
- security headers (HSTS only when TLS is publicly trusted, CSP, nosniff, frame options, referrer policy, Permissions-Policy)
- gzip/zstd compression
- unbuffered SSE streaming for `/api/bgp_identify.php` and `/api/push_scan.php`
- `/scripts/*` rewritten to `/script_fetch.php` (PHP enforces the IP allowlist, enabled flag and fetch log; no files are served directly)
- `/collab/*` via the private site reverse-proxied to the local WebSocket service on `127.0.0.1:8787`
- private-network-only access to the NCC login, UI and APIs; only `/scripts/*` is reachable from outside, and PHP still enforces its source-IP allowlist
- the private n8n editor on `https://<NCC_DOMAIN>:<N8N_EDITOR_PORT>` (default `9443`) reverse-proxied to `127.0.0.1:5678`, reachable only from private IP ranges and frameable only by the NCC origin. The NCC Automations tab embeds this URL.
- the public n8n subdomain reverse-proxied to `127.0.0.1:5678` with an allowlist: only production webhooks, waiting webhooks, forms, MCP triggers, the OAuth callback, static assets and `/healthz`. The editor, login, setup and every other `/rest/*` path return 404 to public clients.

Render the config manually:

```bash
sudo NCC_DOMAIN=ncc.example.com N8N_DOMAIN=n8n.example.com N8N_EDITOR_PORT=9443 \
     ACME_EMAIL=ops@example.com \
     INSTALL_DIR=/var/www/ncc FPM_SOCK=unix:/run/php/php8.2-fpm.sock \
     php deploy/caddy/render.php
sudo caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
sudo systemctl reload caddy
```

If no domain is set, the config listens on `http://:80` for IP access (plain HTTP, no certificate).

### Certificates for a Private Host (DNS-01)

When the NCC hostname resolves to a private IP (for example `ncc.example.com -> 10.0.0.20`), Let's Encrypt cannot reach the server for the HTTP challenge. DNS-01 solves this: the ACME client writes a TXT record through RFC 2136 dynamic updates, authenticated with TSIG, and Let's Encrypt reads it from your authoritative nameservers. The steps below use Technitium DNS Server; any DNS server with RFC 2136 and TSIG support works the same way.

The zone must be publicly served, since ACME queries it over the internet, even if the NCC host itself is only reachable over the VPN.

**1. Technitium: TSIG key and zone policy**

1. Settings → TSIG → Add. Name the key `ncc-acme`, choose `HMAC-SHA256`, save, and copy the generated shared secret (shown once).
2. Zones → your zone (for example `example.com`) → Options → Dynamic Updates (RFC 2136): set **Allow**.
3. In the same dialog add a Security Policy entry: TSIG key `ncc-acme`, domain `_acme-challenge.ncc.example.com`, allowed record types `TXT`. With that policy the key can change nothing else in the zone.

**2. Verify the update path**

Create `/root/ncc-acme.key` (mode `0600`):

```
key "ncc-acme" {
    algorithm hmac-sha256;
    secret "BASE64_SECRET_FROM_TECHNITIUM";
};
```

Then, from the NCC host:

```bash
nsupdate -k /root/ncc-acme.key <<'EOF'
server <TECHNITIUM_IP>
zone example.com
update add _acme-challenge.ncc.example.com. 60 TXT "test-challenge"
send
EOF
dig +short TXT _acme-challenge.ncc.example.com @ns1.example.com
```

Delete the test record afterwards with the same block using `update delete`. If the TXT record is missing on some authoritative nameserver, wait for the zone transfer or raise the propagation delay below.

**3. Issue and renew with certbot**

```bash
sudo apt install certbot python3-certbot-dns-rfc2136   # package names vary by distro
sudo install -m 0755 deploy/certs/ncc-cert-deploy.sh /usr/local/sbin/ncc-cert-deploy.sh
```

Create `/etc/letsencrypt/ncc-rfc2136.ini`, mode `0600`, owned by root:

```
dns_rfc2136_server = <TECHNITIUM_IP>
dns_rfc2136_port = 53
dns_rfc2136_name = ncc-acme.
dns_rfc2136_secret = BASE64_SECRET_FROM_TECHNITIUM
dns_rfc2136_algorithm = HMAC-SHA256
```

```bash
sudo certbot certonly \
  --dns-rfc2136 \
  --dns-rfc2136-credentials /etc/letsencrypt/ncc-rfc2136.ini \
  --dns-rfc2136-propagation-seconds 60 \
  -d ncc.example.com \
  --deploy-hook /usr/local/sbin/ncc-cert-deploy.sh
```

The deploy hook copies the certificate to `/etc/caddy/ncc-certs/` (root:caddy, key `0640`) and reloads Caddy. Renewal is handled by the packaged `certbot.timer`.

**4. Point Caddy at the certificate**

```bash
sudo NCC_DOMAIN=ncc.example.com NCC_ALIAS_HOSTS=10.0.0.20 \
     NCC_TLS_CERT=/etc/caddy/ncc-certs/fullchain.pem \
     NCC_TLS_KEY=/etc/caddy/ncc-certs/privkey.pem \
     INSTALL_DIR=/var/www/ncc FPM_SOCK=unix:/run/php/php8.2-fpm.sock \
     php deploy/caddy/render.php
sudo caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
sudo systemctl reload caddy
```

`http://10.0.0.20` now redirects to the hostname, which serves a publicly trusted certificate.

**5. Verify**

```bash
openssl s_client -connect ncc.example.com:443 -servername ncc.example.com </dev/null 2>/dev/null \
  | openssl x509 -noout -issuer -dates
curl -sI http://10.0.0.20 | head -3
sudo certbot renew --dry-run
```

If Firefox already cached HSTS for the hostname it keeps forcing HTTPS, which is intended, but you may need "Forget About This Site" once while the old internal certificate is still being served.

### Migrating an Existing Nginx Install to Caddy

Existing Nginx installs continue to work after `update.sh`. To migrate:

1. Stop and disable Nginx: `sudo systemctl disable --now nginx`
2. Install Caddy (`check_caddy` logic in `install.sh` or the official instructions for your distro)
3. Render the Caddyfile with your domains (see above). Confirm `NCC_DOMAIN` matches the old `server_name` so the certificate covers it.
4. Validate and start Caddy: `sudo systemctl enable --now caddy`
5. Verify the site, the Automations tab, `/collab/*` and `/scripts/*`; keep `/etc/nginx/` as a backup until satisfied.

### Legacy Nginx (existing installs)

`update.sh` still validates/reloads Nginx and patches missing gzip/SSE blocks when `/etc/caddy/Caddyfile` is not an NCC-managed file. The old `nginx.conf.example` and `--repair-nginx` option are kept for those installs only.

## SSL / HTTPS

Caddy handles certificates automatically when `NCC_DOMAIN` / `N8N_DOMAIN` are public DNS names and ports 80/443 are reachable from the internet. No certbot step is needed. For an internal IPv4 address, `render.php` adds `tls internal` and Caddy's local root certificate can be trusted on client devices; to use your own internal certificate, set `NCC_TLS_CERT` and `NCC_TLS_KEY`. `NCC_TLS=none` keeps plain HTTP for unusual setups but does not set `Secure` cookies.

## Configuration

Edit `config/app.php` to adjust:

| Setting | Default | Description |
|---------|---------|-------------|
| `encryption_key` | *(generated)* | 64-char hex key for AES-256 encryption of stored credentials |
| `session_lifetime` | `28800` | Session timeout in seconds (default: 8 hours) |
| `app_name` | `Network Command Center` | Application title displayed in the UI |
| `db_path` | `database/ncc.sqlite` | Path to the SQLite database file |
| `ssh_timeout` | `10` | SSH connection timeout in seconds |
| `max_auth_attempts` | `5` | Maximum SSH credential attempts per host |
| `max_identify_concurrency` | `50` | Server-side cap on parallel SSH workers for BGP identification |
| `trusted_proxies` | `['127.0.0.1', '::1']` | Proxies trusted for `X-Forwarded-For` / `X-Forwarded-Proto` |
| `password_min_length` | `10` | Minimum password length |
| `require_2fa` | `true` | Require TOTP enrolment for all users |
| `session_idle_timeout` | `7200` | Idle seconds before sign-out |
| `login_max_attempts` / `login_max_attempts_ip` | `5` / `12` | Failed sign-ins per username / IP before throttling |
| `login_lock_seconds` | `900` | Throttle window in seconds |
| `n8n_internal_url` | `http://127.0.0.1:5678` | Loopback URL used for the n8n health check |
| `scripts_repo_path` | `/var/lib/ncc/scripts` | Git repository for hosted scripts |
| `collab_state_dir` | `/var/lib/ncc/collab-state` | Yjs room state folder |
| `collab_port` | `8787` | Loopback port of the collab service |
| `script_max_bytes` | `262144` | Maximum script size |
