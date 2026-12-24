# Network Command Center (NCC)

Network Command Center (NCC) is a self-hosted web console for network operations work. It runs on one Linux server with Caddy for automatic HTTPS, PHP 8.1 or newer, and SQLite. There is no separate database server. Two services on the same server are part of it: a live script editor for MikroTik RouterOS, and n8n for automations (optional).

![The BGP Peer Collector showing three route reflectors on the left, a finished collection log on the right, and the list of collected peer addresses, with example data.](docs/images/bgp-peer-collector.png)

## Features

- **Local accounts and two-factor**: bcrypt password hashes, TOTP codes required for every user by default with recovery codes, sessions kept on the server and revocable, failed login limits, and CSRF protection.
- **Role-based access**: three roles (Admin, Tech, Viewer). An admin edits what Tech and Viewer may do, feature by feature, and the server checks every page and every API call.
- **Encrypted secrets**: saved SSH, SMTP, UISP and TOTP secrets are encrypted with AES-256-GCM.
- **Browser security headers**: includes a content security policy.
- **Audit log**: sign-ins, changes and device operations are logged.
- **Browser-based setup**: the first visit creates the admin account in the browser. No command line is needed.
- **Script hosting with git**: scripts are kept in git. MikroTik devices fetch them from `/scripts/<name>.rsc`, only from addresses on an allowlist, and every fetch is logged. Each script can be switched on or off.
- **Live collaborative editor**: several people can edit the same script at the same time, with syntax highlighting, a chat beside the editor, the commit history, and restoring an older version in one click.
- **Extensible**: a new tool is one PHP file and one entry in `includes/nav_items.php`.
- **Automatic database migrations**: schema changes apply on the first page load after an update, with no manual step.

## Tools

| Tool | Menu | What it does |
|---|---|---|
| **BGP Peer Collector** | Network Tools | Connects to MikroTik BGP route reflectors over SSH and collects the address of every established peer. |
| **BGP Peer Identification** | Network Tools | Signs in to the collected peers in parallel, up to 50 at a time, reads each router's name, and filters by name. |
| **Command Pusher** | Network Tools | Scans subnets, finds the hosts that answer, sends SSH commands to many devices, and shows the result for each one. |
| **Oxidized Configs** | Network Tools | Browses, compares and downloads the device configuration backups on one or more Oxidized servers. |
| **UISP Dashboard** | UISP | Finds devices by IP address, name or site and charts wireless signal, capacity, traffic and ping over time. |
| **Site Explorer** | UISP | Browses, creates, edits and deletes UISP sites. It only deletes a site that has no devices. |
| **Alert Scheduler** | Communication & Alerts | Sends alerts to Google Chat and email at set times, once or repeatedly, from templates. |
| **Scripting Portal** | Automations | Stores RouterOS scripts, keeps their versions, and opens the live editor. |
| **Automations** | Automations | Opens the n8n workspace inside NCC. |
| **Admin Panel** | Settings | Users, roles, permissions, two-factor resets, sessions, settings and logs. |

![A RouterOS script open in the live editor with two people editing, and the commit history beside it, with example data.](docs/images/script-editor.png)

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

## First Login

1. Open the site in your browser
2. On first visit you'll see the **account setup** screen
3. Create the admin username and a password (minimum 10 characters)
4. Enrol two-factor authentication: scan the QR code (or enter the setup key) in your authenticator app, then enter the 6-digit code. The QR is generated locally by the server, so it also works on offline deployments
5. Save the recovery codes shown on the Security page — they are the only way back in if you lose the authenticator
6. Existing accounts without TOTP are sent through enrolment at their next sign-in (`require_2fa` defaults to `true`)

Sign in is two-step: password, then TOTP code or one recovery code. Admin → Users can reset a user's 2FA, disable an account or revoke sessions.

## Documentation

- [docs/installation.md](docs/installation.md): install options, a manual install, Caddy, HTTPS and the settings file.
- [docs/updating.md](docs/updating.md): updates, what they keep, and database migrations.
- [docs/security.md](docs/security.md): the security controls, roles and permissions.
- [docs/tools.md](docs/tools.md): how each tool works, with script hosting, n8n and Oxidized.
- [docs/development.md](docs/development.md): the project structure and how to add a tool.
- [docs/troubleshooting.md](docs/troubleshooting.md): common problems and restoring a backup.

## License

Licensed under the [Apache License 2.0](LICENSE).
