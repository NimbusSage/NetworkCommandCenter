# Tools

## BGP Peer Collector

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

## Command Pusher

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

## Alert Scheduler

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
