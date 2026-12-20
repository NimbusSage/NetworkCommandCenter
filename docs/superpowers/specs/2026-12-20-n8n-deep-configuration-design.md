# Deep n8n configuration from Integrations

Date: 2026-12-20
Repo: NetworkCommandCenter
Status: approved for implementation planning

## Intent

The embedded n8n service is the least configurable part of NCC. The Integrations → n8n tab exposes seven settings; roughly twenty security flags in `deploy/n8n/n8n.env.template` are hardcoded and unreachable. Community nodes are off entirely. The result is that the operator has to SSH in and hand-edit `/etc/n8n/n8n.env` for anything real, which defeats the point of the tab and is also where mistakes get made.

The goal is a configuration surface that is deep enough to run n8n properly, clean enough that a change is obvious and reversible, and no less secure than the current double-allowlist design.

## Why now

- The operator keeps hitting disabled-by-default settings.
- Community nodes are a genuine capability gap, and the safe way to add them requires a real approval model rather than re-enabling the n8n UI installer.
- There is currently no backup, no change history, no revert and no log view. Once env editing and packages exist, those become the difference between a thirty-second undo and a rebuild.

## Goals

1. Configure a curated catalog of ~45 n8n settings from the UI, with typed controls, validation and docs links.
2. Allow a gated tier of custom env keys for anything the catalog misses.
3. Approve, pin, install and remove community node packages from the UI, with integrity checks and no root npm execution.
4. Make every change reviewable, auditable and revertible.
5. Add the operational safety net: backup/restore, update/rollback, log tail.
6. Keep the existing security posture: one narrow sudo rule, root-side re-validation, no secrets to the browser.

## Non-goals

- `$env` access inside workflow nodes. `N8N_BLOCK_ENV_ACCESS_IN_NODE` stays `true`. The encryption key and SMTP password therefore never become readable from a workflow expression.
- Queue mode (`EXECUTIONS_MODE=queue`), Redis, external task runners. All need services NCC does not manage.
- n8n user, project, SSO or credential management. That stays in the n8n editor.
- Multi-instance or remote n8n. This is the local service only.

## Anti-goals (these would mean the feature failed)

- An arbitrary env file editor with only a client-side denylist.
- Any path where a secret value is returned to the browser or written to a log or audit row.
- A root-run `npm install`.
- A settings change that can leave n8n down with no automatic recovery.
- A second source of truth for n8n config that can drift from `/etc/n8n/n8n.env`.

## Constraints

- PHP 8.1+, SQLite, Bootstrap 5, vanilla JS. Match the existing style in `public/integrations.php` and `includes/n8n_helpers.php`.
- The web user cannot read or write `/etc/n8n/n8n.env`. All writes go through a root helper over one sudo rule.
- `EnvironmentFile` is loaded by systemd as root into the process environment. Splitting env files does not hide anything from the n8n process; only `_FILE` variables keep values out of `process.env`.
- README and SECURITY.md are public prose. Any wording change goes through `python3 ~/.config/opencode/public-writer/pw.py BRIEF.md`, must pass copycheck, and gets a row in `public-text-register.md`. Do not draft public text in the main session.
- n8n is pinned at `2.50.15` (`deploy/n8n/install-n8n.sh:24`). Features used here are documented as available at or before that version.

## Architecture

### Single source of truth: the catalog

New file `deploy/n8n/n8n-settings.json`, installed to `/usr/local/lib/ncc/n8n-settings.json` (root:root 0644).

- PHP reads the repo copy for rendering and first-pass validation.
- The root helper reads the installed copy for authoritative validation.
- A test asserts both copies produce the same SHA-256, so drift is a test failure rather than a silent security hole.

Entry schema:

```json
{
  "key": "N8N_LOG_LEVEL",
  "group": "runtime",
  "label": "Log level",
  "help": "How much n8n writes to the journal.",
  "type": "enum",
  "values": ["error", "warn", "info", "debug"],
  "default": "info",
  "min": null,
  "max": null,
  "tier": "safe",
  "restart": true,
  "secret": false,
  "docs": "https://docs.n8n.io/...",
  "since": "1.0.0",
  "locked_reason": null
}
```

Types: `bool`, `enum`, `int`, `text`, `json`, `secret`, `node_list`.

Tiers:

| Tier | Meaning | Gate |
|---|---|---|
| `safe` | Validated, restart-only impact | `settings.manage` |
| `advanced` | Can degrade security or operability | `integrations.n8n.advanced` + 2FA sudo mode |
| `dangerous` | Can break login, credential decryption or node isolation | same, plus typed confirmation of the key name |
| `locked` | Never writable from NCC | read-only row with `locked_reason` |

Groups: `runtime`, `executions`, `security`, `nodes`, `packages`, `observability`.

### Catalog contents

**Runtime (`safe` unless noted)**

`GENERIC_TIMEZONE`, `N8N_LOG_LEVEL`, `N8N_PAYLOAD_SIZE_MAX` (1–256 MiB), `N8N_FORMDATA_FILE_SIZE_MAX`, `N8N_GRACEFUL_SHUTDOWN_TIMEOUT`, `N8N_PROXY_HOPS`, `N8N_PUSH_BACKEND` (`websocket`/`sse` — the practical fix for iframe streaming problems), `N8N_CONCURRENCY_PRODUCTION_LIMIT`, `EXECUTIONS_TIMEOUT`, `EXECUTIONS_TIMEOUT_MAX`, `N8N_ENFORCE_GLOBAL_USER_AGENT`, `N8N_WORKFLOW_AUTODEACTIVATION_ENABLED`, `N8N_WORKFLOW_AUTODEACTIVATION_MAX_LAST_EXECUTIONS`, `N8N_DIAGNOSTICS_ENABLED`, `N8N_VERSION_NOTIFICATIONS_ENABLED`, `N8N_PERSONALIZATION_ENABLED`, `N8N_HIRING_BANNER_ENABLED`, `N8N_TEMPLATES_ENABLED`.

Note in help text: `N8N_DIAGNOSTICS_ENABLED=false` also disables Ask AI in the Code node.

**Executions & data**

`EXECUTIONS_DATA_PRUNE`, `EXECUTIONS_DATA_MAX_AGE` (1–8760), `EXECUTIONS_DATA_PRUNE_MAX_COUNT`, `EXECUTIONS_DATA_SAVE_ON_SUCCESS`, `EXECUTIONS_DATA_SAVE_ON_ERROR`, `EXECUTIONS_DATA_SAVE_ON_PROGRESS`, `EXECUTIONS_DATA_SAVE_MANUAL_EXECUTIONS`, `EXECUTIONS_DATA_MAX_DISPLAY_SIZE`, and the paired `advanced` settings `N8N_EXECUTION_DATA_STORAGE_MODE` (`database`/`filesystem`) + `N8N_STORAGE_PATH` (default `/var/lib/n8n/storage`, must be under `/var/lib/n8n`).

**Security**

`N8N_BLOCK_ENV_ACCESS_IN_NODE` (`dangerous`), `N8N_BLOCK_FILE_ACCESS_TO_N8N_FILES` (`advanced`), `N8N_RESTRICT_FILE_ACCESS_TO` (`advanced`, semicolon-separated absolute paths), `N8N_ENFORCE_SETTINGS_FILE_PERMISSIONS`, `N8N_SECURE_COOKIE` (`dangerous`), `N8N_SAMESITE_COOKIE` (`dangerous`), `N8N_GIT_NODE_DISABLE_BARE_REPOS`, `N8N_GIT_NODE_ENABLE_HOOKS` (`dangerous`), `N8N_PUBLIC_API_DISABLED`, `N8N_PUBLIC_API_SWAGGERUI_DISABLED`, `N8N_MFA_ENFORCED_ENABLED` (`advanced`, requires the paired `N8N_SECURITY_POLICY_MANAGED_BY_ENV=true`; the UI sets both together).

**Nodes**

`NODES_EXCLUDE` as a checkbox grid of known-risky node types, not a free-text field. n8n's default excludes only `n8n-nodes-base.executeCommand` and `n8n-nodes-base.localFileTrigger`; Read/Write Files, SSH, FTP, Git and Execute Workflow are all loadable today. The documented behaviour is that setting `NODES_EXCLUDE` **replaces** the default list, so the writer must always re-emit the two defaults. Present a "restore defaults" action.

**Packages**

`N8N_COMMUNITY_PACKAGES_ENABLED`, `N8N_VERIFIED_PACKAGES_ENABLED`, `N8N_UNVERIFIED_PACKAGES_ENABLED` (`dangerous`, global — n8n has no per-package control, so do not imply otherwise), `N8N_COMMUNITY_PACKAGES_PREVENT_LOADING`, `N8N_REINSTALL_MISSING_PACKAGES`.

`N8N_COMMUNITY_PACKAGES` and `N8N_COMMUNITY_PACKAGES_MANAGED_BY_ENV` are generated by NCC from the approved list and are not hand-editable.

**Observability**

`N8N_METRICS`, `N8N_METRICS_PREFIX`, and a small selection of `N8N_METRICS_INCLUDE_*`.

**Locked (displayed read-only)**

`N8N_HOST`, `N8N_PROTOCOL`, `N8N_PORT`, `N8N_LISTEN_ADDRESS`, `N8N_EDITOR_BASE_URL`, `N8N_WEBHOOK_URL`, `N8N_USER_FOLDER`, `N8N_ENCRYPTION_KEY`, `N8N_PATH`, `N8N_SSL_KEY`, `N8N_SSL_CERT`, `TZ`, `N8N_CUSTOM_EXTENSIONS`, `N8N_CONTENT_SECURITY_POLICY`, `EXECUTIONS_MODE`.

Each locked row shows why (breaks Caddy routing, destroys credentials, needs a separate service) and which file to edit by hand.

### Custom keys (`advanced`)

- Key must match `^[A-Z][A-Z0-9_]{1,63}$` and start with `N8N_`, `GENERIC_` or `EXECUTIONS_`, or be one of `TZ`, `HTTP_PROXY`, `HTTPS_PROXY`, `ALL_PROXY`, `NO_PROXY`. Adding a prefix is a deliberate one-line catalog change.
- Denylist enforced in the root helper: every `locked` key, plus `NODE_OPTIONS`, `PATH`, `HOME`, `LD_PRELOAD`, `LD_LIBRARY_PATH`, `PYTHONPATH`, `BASH_ENV`, `ENV`, `SHELL`, `IFS`, `NPM_CONFIG_*`, `N8N_CONFIG_FILES`, `NODES_EXCLUDE`, `NODES_INCLUDE`, and any key ending in `_FILE`.
- Value: max 4096 chars, no control characters or newlines.
- Optional `secret` flag: write-only, masked in diffs, history and logs.
- Keys present in the env file but not in the catalog are shown as "unmanaged", read-only, and never rewritten or removed.

### Root helper

Keep the path `/usr/local/bin/ncc-n8n-config` and the existing sudo rule so there is no migration. Keep the JSON-on-stdin contract and keep `status`, `apply`, `test_email` backward compatible.

Hardening and additions:

- `flock` on `/run/lock/ncc-n8n-config.lock`; minimum 10s between restarts.
- Atomic write via the existing `write_atomic`; restart; health check; rollback. Unchanged semantics.
- **Effective-env verification**: after restart, read `/proc/<MainPID>/environ` and assert each changed key holds exactly the expected value. This catches systemd quoting bugs on values like `NODES_EXCLUDE='["n8n-nodes-base.executeCommand"]'` that a file-level check cannot see. `status` reports effective values, not file values.
- Health window: 45s normally, 300s when the package list changed (n8n runs npm at startup).
- Redacted snapshot before each apply to `/var/lib/ncc/n8n-history/<ts>.json` (dir 0700 root), last 50 kept.
- New actions: `validate` (no writes, for tests), `restart`, `logs`, `update`, `rollback`, `timer`, `packages_installed`, `backup_create`, `backup_list`, `backup_restore`, `backup_export`, `export_cleanup`.
- Updates run via `systemd-run --unit=ncc-n8n-update-<ts> --collect` rather than a long PHP request. Version validated against `^[0-9A-Za-z][0-9A-Za-z._-]{0,63}$`, matching `deploy/n8n/update-n8n.sh:34`. PHP polls job state.
- Sudoers rule pinned to no arguments in `deploy/n8n/install-n8n.sh:139` and `update.sh:872`: `NOPASSWD: /usr/local/bin/ncc-n8n-config ""`.
- `--selftest` argv mode runs as non-root, performs no writes, and returns validation results so CI can exercise the helper without privileges.

Keep the helper as one file. `update.sh:859` installs exactly one path, and one file keeps install and upgrade trivial. Section it clearly rather than splitting into a package directory.

### Community packages

The declarative model does the work: with `N8N_COMMUNITY_PACKAGES_MANAGED_BY_ENV=true` and `N8N_COMMUNITY_PACKAGES` set, n8n reconciles at every startup — installs missing packages, corrects versions, uninstalls anything not listed — and its own Community Nodes page becomes read-only. NCC never runs npm as root. `N8N_COMMUNITY_PACKAGES_ENABLED=true` is required for the list to be honoured.

Approval flow:

1. Admin enters `name@exact-version`. Regex enforces `n8n-nodes-*` or `@scope/n8n-nodes-*` and a strict semver. No dist-tags, ranges, URLs, `file:` or git refs.
2. PHP fetches `https://registry.npmjs.org/<pkg>/<version>` and the tarball (5s timeout), computes sha512, compares to `dist.integrity`, and reads `package/package.json` out of the tarball with `PharData` (no shell) to detect `preinstall`/`install`/`postinstall` scripts.
3. Review card: description, author, maintainers, license, publish date, unpacked size, file count, deprecation flag, install scripts, pinned checksum. If the registry is unreachable, allow manual checksum entry marked "not verified".
4. Approve → row in `n8n_packages`, regenerate `N8N_COMMUNITY_PACKAGES`, apply with the 300s health window, then verify `node_modules/<name>/package.json` version on disk. n8n can start while a package silently failed to install, so this check is mandatory and the UI must show a retry action on mismatch.
5. Remove → regenerate without it; n8n uninstalls on restart.
6. **First-activation guard**: before setting `MANAGED_BY_ENV=true`, list existing `node_modules` packages. If any are not in the approved list, refuse and offer "import all". n8n's documented first-start behaviour is to uninstall everything not listed, so enabling blind would delete packages.
7. Emergency: `N8N_COMMUNITY_PACKAGES_PREVENT_LOADING=true` stops loading packages without uninstalling them.

### Maintenance

**Backups** — `backup_create` stops n8n, tars `.n8n` and the env file to `/var/backups/ncc-n8n/manual/<ts>.tar.gz` (0600 root), restarts, health-checks. Retain 10 auto + 10 manual. `backup_restore` moves current state aside, extracts, `chown n8n:n8n`, starts, health-checks, restores the aside copy on failure. Env and DB are always restored together; restoring the DB alone breaks every credential, and the UI must say so. `backup_export` stages the archive in `/run/ncc-n8n-export/` (tmpfs, 0640 root:www-data, single use) for PHP to stream, then deletes it.

**Updates** — show installed and target version, run `update-n8n.sh` with its existing backup and auto-rollback, manual rollback to the previous version, toggle `ncc-n8n-update.timer`.

**Logs** — last 200 `journalctl -u ncc-n8n --no-pager -o short-iso` lines with a `since` cursor for polling. Label as potentially containing workflow data.

### History, revert, 2FA

Migration adds `n8n_config_history(id, ts, actor_id, actor_name, action, changed_keys, before_json, after_json, result, message, revert_of)`. Secrets stored as `"***"`. Revert re-validates old values through the catalog and writes a new row marked as a revert. Retain 200 rows.

New permission `integrations.n8n.advanced` in `includes/permissions.php` (label "Advanced n8n configuration"). Admin-only by default because the permission matrix only grants new keys when an admin adds them.

Sudo mode: a `verify_2fa` action sets `$_SESSION['n8n_sudo_until']` for 5 minutes after a valid TOTP (reuse `totp_verify` and its `last_step` replay guard), or a password re-entry for accounts without TOTP. Advanced and dangerous writes call `require_sudo_mode()`. Add the session key to `auth_clear_session()` in `includes/auth.php:185`.

### UI

Stays in Integrations → n8n with a left sub-nav. `public/integrations.php` is already 899 lines, so panel markup moves to `public/partials/n8n/*.php` and behaviour to `public/js/n8n-admin.js`.

Sections: **Overview** (service, version, uptime, memory, DB size, execution count, effective endpoints, restart, safe mode) · **Email** (existing SMTP flow, unchanged) · **Runtime** · **Security** · **Nodes** (checkbox grid) · **Packages** · **Environment** (custom keys and secrets) · **Maintenance** (updates, backups, logs) · **Activity** (history, diff, revert).

Interaction: PHP renders catalog rows with `data-*` metadata; JS handles search, a "modified only" filter and dirty tracking. One sticky save bar per section. A review modal lists every `old → new` with risk chips and a restart warning before anything is written. Dangerous changes require typing the key name. Secrets render as "Set · changed 2d ago by alice", never a value.

### API

Extend `public/api/n8n.php` with actions: `save_settings` (safe), `save_advanced`, `custom_keys`, `packages_list`, `packages_inspect`, `packages_approve`, `packages_remove`, `packages_import`, `backup_create`, `backup_list`, `backup_restore`, `backup_export`, `update`, `rollback`, `timer`, `logs`, `history`, `revert`, `restart`, `verify_2fa`.

Every write: POST, CSRF, permission check, then sudo mode where required. Audit through `ncc_audit` with a redacted diff.

## Data model

- `n8n_config_history` — as above.
- `n8n_packages(id, name, version, integrity, allow_unverified, note, approved_by, approved_at, status, last_checked_at, last_error)`.
- Backups are listed from the filesystem with a small JSON manifest written by the helper; no table.

Append the next sequential migration in `includes/db.php:59`. Never modify an existing migration.

## Install and upgrade

- `deploy/n8n/install-n8n.sh` — install the catalog to `/usr/local/lib/ncc/`, pin the sudoers rule to no arguments, add the new keys to `n8n.env.template` with comments, keep `N8N_COMMUNITY_PACKAGES_ENABLED=false` and `MANAGED_BY_ENV` unset until a package is approved.
- `update.sh:858` already reinstalls the helper and sudoers rule; extend it to install the catalog and refresh the rule, so upgrades need no manual step.

## Tests

- `tests/test_n8n_catalog.php` — schema completeness, no duplicate keys, every locked key present, valid types, catalog hash parity with the helper.
- `tests/test_n8n_config.php` — extend with per-type boundary tables, custom-key prefix and denylist cases, `_FILE` rejection, package name/version regexes, checksum format, secret masking in diffs and history.
- Helper `--selftest` exercised from a PHP test via `proc_open` without sudo.
- `NODES_EXCLUDE` writer test asserting the two defaults are always present.

## Threat model delta

| Capability | Can do | Bound |
|---|---|---|
| Custom env keys | Shape the n8n process environment | Prefix allowlist, root-side denylist (`NODE_OPTIONS`, `PATH`, `*_FILE`), charset limits, 2FA |
| Env secrets | Live in `process.env` for n8n | Unreadable from workflow nodes (`$env` blocked), never returned to the browser, masked in history |
| Community packages | Run arbitrary code in the n8n process as the `n8n` user, with full access to the n8n credential store and encryption key | Exact version, sha512 pin, explicit per-package approval, n8n's own installer (never root). This is inherent to community nodes; the UI must state it plainly. |
| Backup download | Contains the DB and encryption key | Advanced permission, 2FA, tmpfs single-use file, audit |
| Update | Runs a root script | Version regex, argv-only exec, no shell, existing backup and auto-rollback |

Residual risk to accept explicitly: an approved community package is equivalent to trusting that package's author with every n8n credential. Pinning and review reduce the chance of a bad package; they do not contain a malicious one.

## Build order

1. Catalog JSON, PHP loader, catalog tests. No behaviour change.
2. Helper refactor: catalog-driven validation, flock, effective-env verification, `validate` and `--selftest`. Existing actions keep working.
3. Settings UI: Runtime, Security, Nodes; diff preview; save flow.
4. Custom keys, secrets, `integrations.n8n.advanced`, 2FA sudo mode.
5. Packages: inspection, approval table, managed-by-env wiring, first-activation guard, on-disk verification.
6. Maintenance: backups, update/rollback/timer, logs.
7. History and revert, Activity panel.
8. Installer and updater changes; README and SECURITY.md through `pw.py`; full test pass.

## Acceptance criteria

- Every catalog setting round-trips: set from the UI, present in `/proc/<MainPID>/environ`, survives a restart, and reverts on a forced failure.
- No secret value appears in any API response, audit row, history row or log line.
- `NODES_EXCLUDE` always contains the two n8n defaults unless the admin explicitly removes them.
- Enabling the package list with an existing unlisted package installed is refused with an import option.
- A package that fails to install surfaces as a visible mismatch with a retry action, not a silent no-op.
- Revert restores the previous effective environment and records who reverted what.
- `tests/run.php` passes.

## Calls made during planning

- Sub-nav inside Integrations rather than a separate admin page.
- One root helper with more actions rather than a second helper and a second sudo rule.
- `$env` stays blocked, so no `_FILE` migration for the encryption key. If that ever changes, the key and SMTP password must move to `_FILE` first.
- Queue mode and external task runners excluded.
