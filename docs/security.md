# Security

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

## Roles and Permissions

| Role | Default access |
|---|---|
| **Admin** | Everything. |
| **Tech** | The dashboard, the BGP tools, Command Pusher, Alert Scheduler, the UISP tools, Oxidized Configs, viewing and editing scripts, and Automations. |
| **Viewer** | The dashboard, viewing scripts, and Automations. |

There are 15 permission keys: `tools.dashboard`, `tools.bgp`, `tools.push`, `tools.alerts`, `tools.uisp`, `tools.oxidized`, `scripts.view`, `scripts.edit`, `scripts.publish`, `automations.view`, `automations.manage`, `logs.view`, `users.manage`, `settings.manage`, `integrations.n8n.advanced`. Admins change the Tech and Viewer columns in **Admin → Roles**.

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
