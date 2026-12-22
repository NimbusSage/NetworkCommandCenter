# Network Command Center (NCC)

A lightweight, self-hosted web application for running networking tasks from a clean browser-based interface. Built for easy single-server deployment with **Caddy** (automatic HTTPS), **PHP 8.1+** and **SQLite** — no separate database server. Optional native services add **n8n automations** and a **real-time collaborative MikroTik script editor**.

## Features

- **Dark-themed UI** with sidebar navigation and responsive layout
- **Hardened authentication** — local accounts, bcrypt passwords, optional TOTP two-factor auth with recovery codes, server-side revocable sessions, login throttling and CSRF protection
- **Roles and permissions** — Admin, Tech and Viewer roles plus an editable per-feature permission matrix
- **First-run setup** — create your admin account on first visit, then enrol TOTP, no CLI required
- **Automations tab** — embeds a native n8n workspace served privately on the NCC host (separate private editor port; public webhooks on the n8n domain)
- **Script hosting** — git-backed `/scripts/<name>.rsc` endpoint with an IP allowlist, enable/disable switch, ETag caching and fetch log
- **Collaborative script editor** — live multi-user editing (Yjs), syntax highlighting, commit history and one-click restore
- **Caddy web server** — automatic Let's Encrypt HTTPS, HTTP/2, compression, SSE streaming and WebSocket proxying
- **Security headers and audit log** — CSP, X-Frame-Options, nosniff, referrer policy and a security audit trail
- **Extensible navigation** — add new tools by dropping in a PHP file and adding one line to `includes/nav_items.php`
- **Encrypted credential storage** — SSH, SMTP, UISP and TOTP secrets are AES-256-GCM encrypted at rest; legacy CBC values are migrated automatically on upgrade
- **SQLite backend** — no MySQL/MariaDB setup needed; everything in a single file
- **Automatic schema migrations** — new features add tables/columns automatically on first page load after update

### Included Tools

| Tool | Category | Description |
|------|----------|-------------|
| **BGP Peer Collector** | BGP Tools | SSH into MikroTik BGP Route Reflectors and collect all established BGP peer IPs |
| **BGP Peer Identification** | BGP Tools | Parallel SSH identification of collected peers — resolves hostnames and device identities |
| **Command Pusher** | Network Tools | Scan subnets, discover live hosts, push SSH commands in bulk with per-device results |
| **Alert Scheduler** | Communication & Alerts | Schedule and dispatch alerts via Google Chat webhooks and email (SMTP), with recurrence and templates |
| **Scripting Portal** | Automation | Host `.rsc` scripts for MikroTik fetch, track versions in git, and edit together live |
| **Automations** | Automation | Embedded n8n workspace for workflows and integrations |
| **Oxidized Configs** | Network Tools | Browse, compare and download device configuration backups from one or more Oxidized servers (secure server-side connection, optional Basic auth) |
| **Admin** | Administration | Users, roles, permission matrix, 2FA reset, sessions, settings and audit logs |

---

## Requirements

- Linux server (tested on **Debian 12**, should work on Ubuntu, RHEL, Arch)
- **Caddy** *(auto-installed by the install script if missing; Nginx is replaced on new installs)*
- PHP **8.1+** with extensions: `sqlite3`, `mbstring`, `openssl`, `json`
- PHP-FPM
- **Node.js 24+** (24 LTS recommended) for the collaborative editor service and n8n *(auto-installed if missing)*
- **git** for the script repository history *(auto-installed if missing)*
- rsync *(auto-installed by the install script if missing)*
- Composer *(auto-installed by the install script if missing)*

**PHP dependencies** (installed automatically via Composer):

| Package | Purpose |
|---------|---------|
| `phpseclib/phpseclib` | Pure-PHP SSH2 client — no `ext-ssh2` required |
| `phpmailer/phpmailer` | SMTP email delivery for Alert Scheduler |

---

## Quick Install

```bash
git clone https://github.com/NimbusSage/NetworkCommandCenter.git /tmp/ncc
cd /tmp/ncc
sudo ./install.sh
```

The install script will:
1. Verify/install prerequisites (Caddy, PHP 8.1+, extensions, rsync, Composer, Node.js 24+, git)
2. Copy files to `/var/www/ncc` (configurable via `NCC_INSTALL_DIR`)
3. Generate a random AES-256 encryption key in `config/app.php`
4. Install PHP dependencies via Composer
5. Set file ownership and permissions for the web user
6. Create the script git repository (`/var/lib/ncc/scripts`) and collab state folder (`/var/lib/ncc/collab-state`)
7. Install and start the collaborative editor service (`ncc-collab`, loopback only)
8. Render and validate `/etc/caddy/Caddyfile`, then reload Caddy (automatic HTTPS when a domain is set)
9. Optionally install n8n natively under a dedicated `n8n` user with a hardened systemd unit (`ncc-n8n`)
10. Optionally install the Alert Scheduler and UISP cron jobs

### Install Options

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

### Custom Install Path

```bash
sudo NCC_INSTALL_DIR=/opt/ncc ./install.sh
```

---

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

---

## Updating

NCC is designed so that updates never touch your user data. Your config, database, script repository and Caddy/n8n setup are always preserved.

### Quick Update (recommended)

```bash
cd /path/to/cloned/repo
git pull
sudo ./update.sh
```

Or if your install directory is itself a git repo:

```bash
cd /var/www/ncc
sudo ./update.sh    # runs git pull automatically
```

The update script will:
1. Back up config and database to `backups/<timestamp>/`
2. Sync new code (skipping `config/app.php`, `database/*.sqlite`, `backups/`, `node_modules/`)
3. Ensure the script repository and collab state folders exist
4. Update the collaborative editor service (npm dependencies + systemd restart)
5. Run `composer install` to update/install PHP dependencies
6. Apply any new database migrations automatically (existing data is never lost)
7. Fix file permissions and reload PHP-FPM
8. Validate and reload Caddy (legacy Nginx installs keep the existing SSE patch path)
9. Optionally update n8n when installed — backup, npm install, health check, automatic rollback (`NCC_UPDATE_N8N=1`; skipped by default)
10. Update the Alert Scheduler and UISP cron job paths if already installed

### What's Preserved on Every Update

| Path | Contains | Touched by update? |
|------|----------|--------------------|
| `config/app.php` | Encryption key, app settings | **Never** |
| `database/ncc.sqlite` | All user data, credentials, alerts, logs | **Never** |
| `backups/` | Automatic pre-update backups | **Never** |
| `/etc/caddy/Caddyfile` | Web server setup, HTTPS, domains | **Never** (validated and reloaded only) |
| `/var/lib/ncc/scripts` | Hosted scripts and their git history | **Never** |
| `/var/lib/ncc/collab-state` | Live editor shared state | **Never** |
| `/etc/ncc/collab.env`, `/etc/n8n/n8n.env` | Service secrets | **Never** (collab env created if missing; n8n env kept) |
| Legacy Nginx config | Existing Nginx installs only | **Never** (SSE blocks patched additively) |

### Manual Update

```bash
cd /var/www/ncc
git pull
composer install --no-dev --optimize-autoloader
sudo chown -R www-data:www-data /var/www/ncc
sudo chmod -R 770 /var/www/ncc/database
sudo systemctl reload php*-fpm
# Migrations run automatically on next page load
```

### Database Migrations

NCC uses automatic versioned migrations. When new features add tables or columns, the migration runs on first page load after an update — no manual SQL needed.

- Tracks schema version in a `schema_version` table
- Applies only new migrations (never re-runs old ones)
- Wraps each migration in a transaction (rolls back on failure)
- Safe to run repeatedly (`CREATE TABLE IF NOT EXISTS`, `ADD COLUMN`, etc.)

---

## First Login

1. Open the site in your browser
2. On first visit you'll see the **account setup** screen
3. Create the admin username and a password (minimum 10 characters)
4. Enrol two-factor authentication: scan the QR code (or enter the setup key) in your authenticator app, then enter the 6-digit code. The QR is generated locally by the server, so it also works on offline deployments
5. Save the recovery codes shown on the Security page — they are the only way back in if you lose the authenticator
6. Existing accounts without TOTP are sent through enrolment at their next sign-in (`require_2fa` defaults to `true`)

Sign in is two-step: password, then TOTP code or one recovery code. Admin → Users can reset a user's 2FA, disable an account or revoke sessions.

---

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

---

## Security and Hardening

NCC applies these controls by default:

- **Authentication** — bcrypt password hashes, password policy (min 10 by default), two-step login with TOTP (RFC 6238, SHA-1, 30s, ±1 step), per-step replay protection, hashed single-use recovery codes; authenticator replacement from My Account requires the current password plus a current code or recovery code, rotates recovery codes and revokes other sessions
- **Sessions** — server-side `user_sessions` table with revocation, idle timeout (`session_idle_timeout`, default 2h), absolute lifetime, `HttpOnly`/`SameSite=Lax`/`Secure` cookies when HTTPS, session ID regeneration on login, logout requires POST + CSRF
- **Brute-force protection** — failed logins are stored in `login_attempts` and throttled per username (`login_max_attempts`) and per IP (`login_max_attempts_ip`) for `login_lock_seconds`; failures do not reveal whether a user exists
- **2FA reset** — admin action on the Users tab; recovery-code and TOTP secrets are encrypted at rest with the app encryption key
- **Authorization** — every page and API checks a permission (`require_permission`, `require_permission_api`); Admin has implicit all permissions; Tech/Viewer use the editable `role_permissions` matrix; self-lockout of the last admin is blocked
- **CSRF and headers** — CSRF tokens on state-changing requests, `Content-Security-Policy` (the TOTP setup page additionally restricts scripts to same-origin, so no third-party code runs alongside the secret), `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `Cache-Control: no-store` on dynamic pages
- **Reverse proxy trust** — `trusted_proxies` (loopback by default) controls when `X-Forwarded-For`/`X-Forwarded-Proto` are trusted; direct client headers are ignored otherwise
- **Script host** — exact `.rsc` filenames only, disabled-by-default allowlist (empty = deny all), enable/disable per script, path-safe repo reads, constant-time-free no-shell git operations, audit and fetch logs
- **Collaborative editor** — HMAC-signed short-lived tokens bound to user/script/permission, origin check, loopback-only process running as the web user with systemd hardening; only PHP writes commits to git
- **n8n** — dedicated `n8n` user, hardened systemd unit, loopback-only port, secrets in `/etc/n8n/n8n.env` (mode 640), env/file access blocked in nodes, community packages disabled, secure cookies, private-only editor port with CSP `frame-ancestors` limited to the NCC origin, public hostname limited to machine endpoints; server settings from Integrations go through a root helper and one fixed sudo rule, with an allowlist, atomic writes, health check and rollback
- **Audit log** — sign-in events, user/role changes, script changes, settings changes and device/write operations recorded in `audit_log` (Admin → Logs)
- **Secrets** — `config/app.php`, `database/ncc.sqlite`, service env files and `backups/` are never committed; install/update scripts generate keys locally and never print them

---

## Roles and Permissions

| Role | Default access |
|------|----------------|
| **Admin** | All permissions (implicit). Manages users, roles and settings |
| **Tech** | Dashboard, BGP tools, Command Pusher, Alert Scheduler, UISP, scripts view/edit, automations view |
| **Viewer** | Dashboard, scripts view, automations view |

The 13 permission keys are `tools.dashboard`, `tools.bgp`, `tools.push`, `tools.alerts`, `tools.uisp`, `scripts.view`, `scripts.edit`, `scripts.publish`, `automations.view`, `automations.manage`, `logs.view`, `users.manage`, `settings.manage`. Admins can edit the Tech/Viewer matrix in **Admin → Roles**. Access is enforced on the server for every page and API endpoint, not only hidden in the UI.

---

## Script Hosting and Collaborative Editor

Scripts live in a git repository outside the web root (`/var/lib/ncc/scripts` by default) and are managed in **Scripting Portal**:

- create, upload, edit, download, enable/disable, restore and delete `.rsc` scripts (max `script_max_bytes`, default 256 KiB)
- every save is a git commit; the History view lists commits and can restore any version as a new commit
- the fetch URL is `https://<ncc-domain>/scripts/<name>.rsc`; fetch requests are logged with source IP and status
- **Script fetch access** settings hold the source IP/CIDR allowlist (`scripts_allowed_sources`, empty = deny all) and optional public base URL (`scripts_public_base_url`, default derived from the request)
- the **editor** has RouterOS (`.rsc`) syntax colouring, keyword and property completion, search/replace, line wrap and font-size controls
- **live collaboration**: multiple users with `scripts.edit` connect over a Yjs WebSocket (`/collab/ws/<name>`), see each other's edits and coloured cursors, show avatars with a typing indicator, and can click an avatar to jump to another user's cursor
- **team chat**: each script has a small chat panel that only the people currently editing can see
- saving broadcasts to every open editor (with the author and commit hash); the Scripting Portal list shows who is editing each script right now
- the **editor** submits saves through PHP; the collab service only relays edits and never writes to git

Start the collab service with `sudo systemctl status ncc-collab`; logs: `journalctl -u ncc-collab -n 50`.

---

## Automations (n8n)

n8n runs natively under systemd (`ncc-n8n`) on `127.0.0.1:5678`. Its **editor** is published by Caddy only on the private NCC host at a separate port (default `9443`, `https://<NCC_DOMAIN>:9443/`), reachable only from private IP ranges. Its **public hostname** (`N8N_DOMAIN`) publishes only machine endpoints: `/webhook/*`, `/webhook-waiting/*`, `/form/*`, `/form-waiting/*`, the OAuth callback and `/assets/*`. The editor, login, setup and management APIs are not reachable from the public internet. The installer creates `/etc/n8n/n8n.env` (mode 640, generated `N8N_ENCRYPTION_KEY`), `/var/lib/n8n` and `/var/lib/n8n/.n8n` (SQLite database).

- **Automations tab** — NCC embeds the private n8n editor in an iframe on this page. Admin/`automations.manage` can set the private editor URL (`https://<ncc-host>:9443`) and toggle embedding in Automations → Settings. The installer seeds that URL. The tab also shows a local health badge from `http://127.0.0.1:5678/healthz`. The public n8n hostname is never linked from the NCC UI.
- **Integrations → n8n tab** — Admin, or any role with `settings.manage`, can read service status and endpoints, configure the n8n server's own SMTP email, send a test email, and edit a catalog of n8n runtime settings grouped into Runtime, Executions & data, Security, Nodes, Community packages and Observability. Locked values such as `N8N_ENCRYPTION_KEY`, `N8N_HOST` and the editor and webhook URLs stay fixed. The catalog is installed at `/usr/local/lib/ncc/n8n-settings.json`. Writes go through one root-owned helper (`/usr/local/bin/ncc-n8n-config`) with a narrow sudo rule that allows no arguments; the helper validates every value, edits `/etc/n8n/n8n.env` atomically, restarts n8n, checks the effective environment and rolls back on failure. The SMTP password is written only to `n8n.env` (mode 640) and is never returned to the browser.
- **Advanced settings and 2FA** — Changing advanced or dangerous settings, adding custom environment keys, managing packages, backups and updates, and viewing history require the `integrations.n8n.advanced` permission. Dangerous actions and advanced writes also require a fresh 6-digit TOTP code, which opens a 5-minute step-up window stored in the session. Custom keys must start with `N8N_`, `GENERIC_` or `EXECUTIONS_` (or be `TZ`, `NODE_OPTIONS`, `NODE_FUNCTION_ALLOW_BUILTIN` or an approved proxy key); locked catalog keys and other runtime-control names are rejected. `NODE_OPTIONS` overrides the default memory limit in the systemd unit and runs Node flags as the n8n user. `NODE_FUNCTION_ALLOW_BUILTIN` sets which Node built-in modules (for example `net`) workflow code can import. Values marked secret are write-only, and `N8N_BLOCK_ENV_ACCESS_IN_NODE` keeps server environment variables unreadable from workflow nodes.
- **Community packages** — Packages are approved one at a time at an exact name and version. NCC inspects metadata from the npm registry, checks the package tarball and pins its sha512 checksum in an approved list, which n8n enforces from `N8N_COMMUNITY_PACKAGES` with the managed-by-env flag enabled. The review card shows version, author, maintainers, license, publish date, unpacked size, file count, deprecation and install scripts. If the registry is unreachable, a package can be approved only with a manually entered sha512 checksum and is marked not verified. n8n installs and loads approved packages as the `n8n` user; NCC never runs npm as root. Approved packages run arbitrary code inside the n8n process and can read every n8n credential and the encryption key, so pinning reduces risk but does not contain a malicious package. Before the managed list is first enabled, NCC refuses if unapproved packages are already installed and offers to import and pin them.
- **Backups and maintenance** — The Maintenance panel can create root-only backups of `/var/lib/n8n/.n8n` together with `/etc/n8n/n8n.env` under `/var/backups/ncc-n8n/manual`; n8n is stopped during backup and restore, and the newest 10 manual backups are kept. A restore replaces both the data folder and `n8n.env`, including the encryption key, and puts the previous data back if n8n fails its health check. The panel can also start an update to an exact version through the existing update script, roll back to the recorded previous version, toggle the weekly `ncc-n8n-update.timer`, and tail up to 500 sanitized lines of the `ncc-n8n` journal. Logs can contain workflow data.
- **Change history** — Successful configuration changes are recorded with before/after values, up to 200 entries. Secret values are stored as `***` and cannot be recovered or reverted from history; secret changes must be re-entered manually. Catalog settings can be reverted from the Activity panel.
- **Server email vs workflow email** — the Integrations SMTP settings make the n8n server itself send email (password reset, invites, workflow failure alerts). Workflow **Email** nodes use an n8n **Credential** of type SMTP stored in n8n's own database; add one in the editor and enter the same host, port, user and password once. n8n does not share server env SMTP with workflow credentials. Because both are outbound SMTP, embedding the editor does not change how email is sent.
- **Google OAuth and private DNS** — n8n builds OAuth redirect URLs from `N8N_EDITOR_BASE_URL`, for example `https://<ncc-host>:9443/rest/oauth2-credential/callback`. Google rejects IP literals in redirect URIs. To use Google nodes, create a private DNS record (for example `ncc.example.internal` → the NCC host IP), set it as the NCC host **and** the private editor host (`https://ncc.example.internal` and `https://ncc.example.internal:9443`), then add `https://ncc.example.internal:9443/rest/oauth2-credential/callback` to the Google Cloud OAuth client (type **Web application**). Use the same host name for NCC and the editor so the n8n session cookie stays first-party inside the Automations iframe. To keep private-IP login working, add the IP to `NCC_ALIAS_HOSTS`; Caddy then serves NCC and the editor on both hosts. In Google Cloud, set the OAuth consent screen to **Internal** for your Workspace so only your organization's accounts can authorize. n8n local accounts remain separate; invite users by email only.
- **First visit** — open the NCC Automations tab from the private network, create the n8n owner account with a strong unique password, and enable 2FA there if your n8n version supports it. n8n accounts are separate from NCC accounts.
- **Brute-force protection** — n8n sits behind Caddy and its own login rate limit; keep HTTPS on both the NCC host and the n8n hostname. Do not expose port 5678, the private editor port (`9443`), or the collab port (`8787`) to the internet.
- **Updating** — n8n is pinned to a known version (default `2.50.15`) and automatic updates are **off by default**. The installer creates but does not enable `ncc-n8n-update.timer`; enable it with `sudo NCC_N8N_AUTO_UPDATE=1 ./install.sh` or `sudo systemctl enable --now ncc-n8n-update.timer`. `update.sh` skips n8n unless you pass `NCC_UPDATE_N8N=1`. Each update locks out overlaps, backs up `/var/lib/n8n/.n8n` and `/etc/n8n/n8n.env` to `/var/backups/ncc-n8n/<timestamp>/`, installs the pinned or requested version, health-checks it and automatically restores the previous version and data if it fails. Check status with `systemctl list-timers ncc-n8n-update.timer`, or run `sudo bash /var/www/ncc/deploy/n8n/update-n8n.sh [version]` manually.
- **Workflows are not bundled** — import your chosen workflows by hand in the n8n UI: **Workflows → Add workflow → Import from File** (JSON), then configure credentials and environment variables inside n8n. Never commit workflow exports that contain tokens, webhook URLs or credentials; keep credentials in n8n's credential store.
- **Manual install** — `sudo N8N_DOMAIN=n8n.example.com NCC_ORIGIN=https://ncc.example.com:9443 bash deploy/n8n/install-n8n.sh`; update with `sudo bash deploy/n8n/update-n8n.sh`.

---

## Oxidized Configs

NCC can show device configuration backups from one or more Oxidized servers without exposing Oxidized itself. The browser only calls NCC (`/api/oxidized.php`); the NCC server talks to the Oxidized web API (`oxidized-web`). Oxidized stays on the private network and needs no public login.

- **Setup** — In Oxidized, enable the web extension on a private interface, for example:
  ```yaml
  extensions:
    oxidized-web:
      listen: 0.0.0.0:8888
  ```
  Allow only the NCC host to reach that port in the firewall. In NCC open **Oxidized Configs → Servers** (or **Integrations → Oxidized → Manage Oxidized servers**) and add the base URL, for example `http://oxidized.example.com:8888`. Add a username and password only if a reverse proxy puts Basic auth in front of Oxidized. Credentials are stored AES-256-GCM encrypted and never returned to the browser.
- **Browse and compare** — Search, filter by group or status, view the current configuration, pick an older version from the version list, compare a version with the previous one (unified diff) and copy or download a configuration.
- **Permissions** — `tools.oxidized` (Tech by default; Admin always) allows browsing. `settings.manage` allows adding, editing, testing and deleting servers. Viewers have no access unless granted in Admin → Roles. Configurations can contain device credentials, so grant this permission with care.
- **Caching** — The trimmed node list is cached server-side for `oxidized_cache_nodes_ttl` seconds (default 300) in `/var/cache/ncc`; **Refresh** bypasses the cache. Configurations, versions and diffs are fetched live.
- **Endpoints used** — `/nodes.json`, `/node/fetch/<group>/<node>.json`, `/node/version.json`, `/node/version/view`, `/node/version/diffs`, `/node/show/<node>.json` (connection probe).

---

## Project Structure

```
NetworkCommandCenter/
├── config/
│   ├── app.example.php          # Config template (tracked in git)
│   └── app.php                  # Active config (generated, NOT in git)
├── database/
│   └── ncc.sqlite               # SQLite database (auto-created, NOT in git)
├── backups/                     # Pre-update backups (auto-created, NOT in git)
├── includes/
│   ├── bootstrap.php            # App initialization, config loader, security headers
│   ├── auth.php                 # Authentication, sessions, throttling, 2FA flow
│   ├── totp.php                 # TOTP (RFC 6238) and recovery codes
│   ├── permissions.php          # Role permission matrix and gates
│   ├── settings.php             # app_settings key/value store
│   ├── scripts_helpers.php      # Script repo, git history, allowlist and tokens
│   ├── crypto.php               # AES-256-GCM encrypt/decrypt + legacy CBC migration helpers
│   ├── db.php                   # SQLite singleton + versioned migration runner
│   ├── alert_helpers.php        # Alert dispatch, markdown→HTML, SMTP/webhook send
│   ├── n8n_helpers.php          # Integrations n8n tab: validation + root helper call
│   ├── header.php               # Page header + sidebar nav
│   ├── footer.php               # Page footer
│   └── nav_items.php            # Navigation config (edit to add tools)
├── public/                      # Document root (Caddy points here)
│   ├── index.php                # Dashboard
│   ├── login.php                # Two-step login / first-run setup
│   ├── mfa.php                  # TOTP / recovery code verification
│   ├── totp_setup.php           # First-sign-in TOTP enrolment
│   ├── security.php             # Own account: password, 2FA, recovery codes, sessions
│   ├── admin.php                # Admin: users, roles, logs, settings
│   ├── scripts.php              # Script library, history, fetch access
│   ├── script_editor.php        # Collaborative editor page
│   ├── script_fetch.php         # /scripts/<name>.rsc handler
│   ├── automations.php          # Embedded n8n workspace
│   ├── logout.php               # Session logout (POST + CSRF)
│   ├── getBGPpeers.php          # BGP Peer Collector + Identification UI
│   ├── pushCommand.php          # Command Pusher UI
│   ├── alertScheduler.php       # Alert Scheduler UI
│   ├── api/
│   │   ├── bgp.php              # BGP Collector API (CRUD + collect)
│   │   ├── bgp_identify.php     # BGP Identification SSE streaming endpoint
│   │   ├── bgp_identify_worker.php  # CLI subprocess — SSH + identify one peer
│   │   ├── push.php             # Command Pusher API (CRUD + profiles)
│   │   ├── push_scan.php        # Command Pusher SSE streaming endpoint
│   │   ├── push_worker.php      # CLI subprocess — discover + SSH one host
│   │   ├── alerts.php           # Alert Scheduler API (webhooks, SMTP, templates, alerts)
│   │   ├── n8n.php              # Integrations -> n8n server settings API
│   │   └── alert_dispatch.php   # CLI-only cron dispatcher (runs every minute)
│   ├── css/
│   │   └── style.css            # Application styles
│   └── js/
│       └── app.js               # Core JavaScript utilities
├── collab/                      # Yjs WebSocket collaborative editor service (Node)
├── editor/                      # Editor front-end source (esbuild bundle in public/js)
├── deploy/
│   ├── caddy/                   # Caddyfile template + render.php
│   ├── n8n/                     # n8n env template, systemd unit, install/update scripts
│   └── collab/                  # ncc-collab systemd unit
├── tests/                       # Dependency-free PHP test suite (`php tests/run.php`)
├── vendor/                      # Composer dependencies (NOT in git)
├── nginx.conf.example           # Legacy Nginx site config template
├── install.sh                   # First-time install script (Caddy + collab + optional n8n)
├── update.sh                    # Safe update script
├── composer.json                # PHP dependencies
└── README.md
```

---

## Tool Reference

### BGP Peer Collector

SSHs into MikroTik RouterOS devices configured as BGP Route Reflectors and retrieves all established BGP peer IP addresses.

**Setup:**
1. Add BGP routers (name, management IP, SSH username)
2. Add SSH passwords — tried in order top-to-bottom until one succeeds
3. Configure peer identity filters (match strings that identify peer types, e.g. `backhaul`, `pppoe`)
4. Enable/disable individual routers with the toggle

**Workflow:**
1. **Collect** — SSH into each enabled router and run a RouterOS script to retrieve established BGP peer IPs; results are deduplicated and displayed
2. **Identify** — Run parallel SSH sessions against the collected IPs to resolve device identities (hostname, RouterOS version, hardware); configurable concurrency (1–50, server cap in `config/app.php`)
3. **Filter** — Filter the results by peer type, or show only failed identifications
4. **History** — The last 10 collect runs are saved in browser localStorage for quick reference

**Parallel identification** uses a worker pool (`bgp_identify_worker.php`) spawned via `proc_open` with SSE streaming — progress appears in real time as workers complete.

---

### Command Pusher

Scans subnets for live hosts, then SSHs into discovered devices to execute commands and collect output — all in parallel with real-time streaming results.

**Setup:**
1. **Subnets** — Add CIDR ranges to scan (e.g. `10.0.0.0/24`); can be enabled/disabled individually
2. **Credentials** — Add SSH username/password combos; select which ones to try per scan
3. **Profiles** — Define named command sets; built-in profiles for MikroTik RouterOS and generic Linux

**Discovery modes:**
| Mode | Behaviour |
|------|-----------|
| Ping + TCP (default) | ICMP ping, fall back to TCP port probe if ping fails |
| Ping only | ICMP ping only |
| TCP only | TCP port probe only (useful when ICMP is filtered) |

**Scan presets:**

| Preset | Concurrency | Timeout | Best for |
|--------|-------------|---------|---------|
| Quick | 75 workers | 2s | Fast sweep of small subnets |
| Balanced | 25 workers | 5s | General use |
| Deep | 10 workers | 10s | Thorough scan, slow networks |

**Results table** shows per-host: alive status, discovery method, open ports, SSH connectivity, SSH auth success/failure, and one column per command output. 26 columns are available with per-column visibility toggles (persisted in localStorage).

**Ad-hoc commands** can be entered directly without creating a profile, using the format `key::command` per line (or just `command` for auto-naming).

Workers stream results back via SSE, so the table populates in real time as each host is processed.

---

### Alert Scheduler

Schedule one-time or recurring alerts to be delivered via **Google Chat webhooks** or **email (SMTP)**. A cron job fires due alerts every minute.

**Setup:**

*Google Chat:*
1. Add webhook URLs (from Google Chat → Space → Manage webhooks)
2. Test each webhook with the built-in test button

*Email (SMTP):*
1. Add SMTP senders (host, port, credentials, from address, encryption)
2. Connection is **verified before saving** — bad credentials are rejected immediately
3. Send a test email to any address directly from the sender list

**Scheduling:**
1. Click **Schedule Alert** and choose the service (Google Chat or Email)
2. For Google Chat: select one or more webhooks to send to simultaneously
3. For Email: select an SMTP sender and enter recipient addresses (comma or newline separated)
4. Set the delivery time (browser local timezone — stored as UTC internally)
5. Choose recurrence: Once / Daily / Weekly / Monthly

**Recurrence behaviour:** After a successful send, the `scheduled_at` time advances by the recurrence interval. The alert stays `active` and fires again on the next cycle. Only one-time alerts move to `sent` status.

**Alert statuses:**

| Status | Meaning |
|--------|---------|
| `active` | Scheduled and waiting to fire |
| `sent` | Delivered successfully (one-time alerts only) |
| `failed` | Last delivery attempt failed — hover the row to see the error |
| `paused` | Manually paused; cron will not fire it |

**Message editor** supports rich formatting delivered natively in Google Chat and email:

| Syntax | Output |
|--------|--------|
| `**bold**` | **bold** |
| `_italic_` | *italic* |
| `++underline++` | underline |
| `~~strike~~` | ~~strike~~ |
| `` `inline code` `` | `inline code` |
| ` ```\nblock\n``` ` | preformatted block |
| `[text](url)` | hyperlink |
| `{red}text{/red}` | coloured text (red/green/blue/orange/yellow/gray) |

**Templates** — save frequently used title + message combos and load them into the compose form with one click.

**Cron setup** — the install script optionally installs the dispatcher cron job automatically. To install or check it manually:

```bash
# Install
echo '* * * * * www-data php /var/www/ncc/public/api/alert_dispatch.php' > /etc/cron.d/ncc-alerts
chmod 644 /etc/cron.d/ncc-alerts

# Verify
cat /etc/cron.d/ncc-alerts

# Manual dispatch (test without waiting for cron)
# Use the "Dispatch Now" button in the Cron Setup card on the Alert Scheduler page
```

---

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

---

## Security Notes

- All SSH, SMTP, UISP, n8n-related and TOTP secrets stored by NCC are encrypted with authenticated AES-256-GCM before storage; the encryption key never leaves `config/app.php`. Values written by older versions using unauthenticated AES-256-CBC remain readable and are re-encrypted automatically on upgrade.
- Credentials are never sent to the browser — only masked placeholders are shown in the UI
- All API endpoints require an active session, the matching permission and a valid CSRF token where they change state
- Two-factor authentication (TOTP) is enforced by default, with hashed single-use recovery codes and admin reset
- Login throttling, server-side revocable sessions, idle timeout and security headers are enabled by default
- `config/app.php`, `database/ncc.sqlite`, `.env`, `/etc/ncc/collab.env` and `/etc/n8n/n8n.env` are in `.gitignore` / outside the repo and excluded from `update.sh` syncs
- `alert_dispatch.php` and `uisp_cron.php` are CLI-only and return HTTP 403 if accessed via web
- Script names are validated strictly and files are read from the git repo, never from a user-supplied path; the fetch allowlist defaults to deny all
- Hosted scripts are never committed to the NCC repository; the script repo lives in `/var/lib/ncc/scripts`
- Run with HTTPS (automatic on a public hostname, Caddy's internal CA or your own certificate on a private IP); do not expose n8n's port 5678, the private n8n editor port (9443) or the collab port 8787 to the internet

---

## SSL / HTTPS

Caddy handles certificates automatically when `NCC_DOMAIN` / `N8N_DOMAIN` are public DNS names and ports 80/443 are reachable from the internet. No certbot step is needed. For an internal IPv4 address, `render.php` adds `tls internal` and Caddy's local root certificate can be trusted on client devices; to use your own internal certificate, set `NCC_TLS_CERT` and `NCC_TLS_KEY`. `NCC_TLS=none` keeps plain HTTP for unusual setups but does not set `Secure` cookies.

---

## Adding New Tools

1. Create `public/myTool.php`:

```php
<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_auth();

$page_title = 'My Tool';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Your tool HTML here -->

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
```

2. Register it in `includes/nav_items.php`:

```php
[
    'category' => 'My Category',
    'items' => [
        [
            'title' => 'My Tool',
            'icon'  => 'fa-solid fa-wrench',
            'url'   => '/myTool.php',
        ],
    ],
],
```

The sidebar updates automatically. For tools with long-running operations, follow the SSE pattern used by `bgp_identify.php` / `push_scan.php`. On Caddy, add the endpoint to the `@sse` matcher in `deploy/caddy/Caddyfile.template` (the template already disables buffering for known SSE endpoints) and re-render `/etc/caddy/Caddyfile`. Legacy Nginx installs get the block from `update.sh` or `--repair-nginx`.

---

## Troubleshooting

### 500 errors on all pages after running `update.sh`

**Most likely cause:** File permissions were not reset after the code sync. This can happen if an earlier step in the update (e.g. `composer install`) exited with an error before the `chown` step ran.

**Fix:**

```bash
sudo chown -R www-data:www-data /var/www/ncc
sudo chmod -R 750 /var/www/ncc
sudo chmod -R 770 /var/www/ncc/database
sudo chmod 640 /var/www/ncc/config/app.php
sudo systemctl reload php8.2-fpm   # adjust PHP version as needed
```

Then check the PHP-FPM error log for the underlying cause:

```bash
sudo tail -50 /var/log/php8.2-fpm.log      # Debian/Ubuntu
sudo tail -50 /var/log/php-fpm/error.log   # RHEL/CentOS
sudo journalctl -u php8.2-fpm -n 50
```

---

### Restoring the database from a pre-update backup

Every `update.sh` run creates a timestamped backup **before** touching anything. If your data appears missing, restore it:

```bash
# List available backups (newest first)
ls -lt /var/www/ncc/backups/

# Restore the database from the most recent backup
sudo cp /var/www/ncc/backups/YYYYMMDD_HHMMSS/ncc.sqlite /var/www/ncc/database/ncc.sqlite
sudo chown www-data:www-data /var/www/ncc/database/ncc.sqlite
sudo chmod 660 /var/www/ncc/database/ncc.sqlite
```

The backup also contains `app.php` if your config was somehow lost:

```bash
sudo cp /var/www/ncc/backups/YYYYMMDD_HHMMSS/app.php /var/www/ncc/config/app.php
sudo chown www-data:www-data /var/www/ncc/config/app.php
sudo chmod 640 /var/www/ncc/config/app.php
```

---

### Database schema errors / migration failures

If pages load but data is missing or you see SQL errors in the logs, a migration may have failed. To re-trigger migrations manually:

```bash
php -r "
    require '/var/www/ncc/includes/bootstrap.php';
    get_db();
    echo 'Migrations complete' . PHP_EOL;
"
```

If that reports an error, the schema version may be stuck. Check the current version:

```bash
sqlite3 /var/www/ncc/database/ncc.sqlite "SELECT version FROM schema_version;"
```

The database can be inspected or repaired directly:

```bash
sqlite3 /var/www/ncc/database/ncc.sqlite ".tables"
sqlite3 /var/www/ncc/database/ncc.sqlite ".schema"
```

---

### Composer install fails (missing PHP packages)

If `composer install` fails during an update (e.g. no internet access on the server), run it manually once the issue is resolved:

```bash
rm -rf /var/www/ncc/vendor
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --optimize-autoloader -d /var/www/ncc
```

If the server has no outbound internet access, install dependencies on a machine that does, then copy the `vendor/` directory:

```bash
# On dev machine
composer install --no-dev --optimize-autoloader
rsync -a vendor/ user@your-server:/var/www/ncc/vendor/
```

---

### Caddy: scans don't stream, WebSocket or /scripts fails

Check the service and the config:

```bash
sudo caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
sudo systemctl reload caddy
sudo journalctl -u caddy -n 50 --no-pager
sudo systemctl status ncc-collab ncc-n8n
```

On a legacy Nginx install run `sudo bash /path/to/update.sh --repair-nginx` instead.

### n8n tab is blank or shows a frame error

Confirm n8n is running (`curl -fsS http://127.0.0.1:5678/healthz`), the private editor URL in Automations → Settings matches the editor origin (`https://<ncc-host>:9443`, set by the installer), and the editor Caddy site is reachable from your private network. Check `sudo caddy validate --config /etc/caddy/Caddyfile`, `curl -skI https://<ncc-host>:9443/`, and `journalctl -u ncc-n8n -n 80`. The public n8n hostname intentionally returns 404 for the editor and login.

### Collaborative editor won't connect

Check `sudo systemctl status ncc-collab` and `journalctl -u ncc-collab -n 50`. The service reads `/etc/ncc/collab.env` (secret derived from `config/app.php`), listens on `127.0.0.1:8787`, and needs `/var/lib/ncc/scripts` and `/var/lib/ncc/collab-state` owned by the web user.

### Script fetch returns 403

The source IP is not in `scripts_allowed_sources` (empty means deny all). Add the router/mikrotik IP or CIDR in Scripting Portal → Fetch access, and check the fetch log for the recorded source IP. The deployment server must be able to reach the NCC host on HTTPS at `/scripts/<name>.rsc`.

---

## License

MIT
