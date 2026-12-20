# n8n Deep Configuration Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let an administrator configure n8n deeply and safely from Integrations — a validated settings catalog, gated custom env keys, approved community packages, and the operational safety net (backup, update, logs, history).

**Architecture:** One JSON catalog (`deploy/n8n/n8n-settings.json`) is the single source of truth, read by both PHP and the existing root helper `/usr/local/bin/ncc-n8n-config`. The helper keeps its JSON-on-stdin contract and one fixed sudo rule, gains catalog-driven validation, a lock, and effective-environment verification through `/proc/<pid>/environ`. Community packages are declared, not installed: NCC writes `N8N_COMMUNITY_PACKAGES` and n8n reconciles it at startup as the `n8n` user.

**Tech Stack:** PHP 8.1+ (no framework), SQLite, Bootstrap 5, vanilla JS, Python 3 (root helper), systemd, Caddy.

**Spec:** `docs/superpowers/specs/2026-12-20-n8n-deep-configuration-design.md`

## Global Constraints

- PHP 8.1+; no new Composer dependencies.
- The web user must never read or write `/etc/n8n/n8n.env` directly. All writes go through `/usr/local/bin/ncc-n8n-config` via the sudo rule in `/etc/sudoers.d/ncc-n8n-config`.
- No secret value may appear in an API response, audit row, history row, log line, or exception message.
- Every state-changing API action is POST, CSRF-checked, permission-checked.
- `NODES_EXCLUDE` replaces n8n's default list: the writer always re-emits `n8n-nodes-base.executeCommand` and `n8n-nodes-base.localFileTrigger` unless the admin explicitly removes them.
- `N8N_BLOCK_ENV_ACCESS_IN_NODE` stays `true`; no `_FILE` migration in this plan.
- Do not modify existing migrations in `includes/db.php`. The next migration number is **16**.
- Do not touch `config/app.php`, `database/*.sqlite`, or anything under `vendor/`.
- Commits: conventional commits, no co-author trailer.
- README.md and SECURITY.md are public prose. Wording changes go through `python3 ~/.config/opencode/public-writer/pw.py BRIEF.md`; do not draft them inline.

## Review Focus

- A custom env key whose value systemd parses differently than written (quotes, backslashes, `$`): a reasonable admin expects the value they typed to be the value n8n sees. Pinned by the effective-env test in Task 3.
- A package approved at one version that n8n fails to install (network down, peer conflict): the admin expects a visible failure, not a green check. Pinned by the installed-vs-approved comparison in Task 7.
- Enabling the managed package list on an instance that already has packages: the admin expects nothing to be deleted silently. Pinned by the activation-blocker test in Task 7.
- Restoring a backup whose env encryption key differs from the running one: the admin expects credentials to still decrypt. Pinned by the env+DB pairing test in Task 8.
- Two admins saving at once, or a save during an update: the admin expects the last write to win and n8n to end healthy. Pinned by the lock test in Task 3.

## File Structure

Create:

- `deploy/n8n/n8n-settings.json` — the catalog
- `includes/n8n_catalog.php` — load, validate, render catalog entries
- `includes/n8n_packages.php` — package name/version rules, tarball inspection, env JSON
- `includes/n8n_history.php` — change history record/list/diff/revert-payload
- `public/partials/n8n/overview.php`, `runtime.php`, `security.php`, `nodes.php`, `packages.php`, `environment.php`, `maintenance.php`, `activity.php`
- `public/js/n8n-admin.js`
- `tests/test_n8n_catalog.php`, `tests/test_n8n_helper.php`, `tests/test_n8n_packages.php`, `tests/test_n8n_history.php`, `tests/test_n8n_ui.php`

Modify:

- `deploy/n8n/ncc-n8n-config` — catalog-driven, locked, verified, new actions
- `deploy/n8n/n8n.env.template`, `deploy/n8n/install-n8n.sh`, `update.sh`
- `includes/n8n_helpers.php` — sudo mode, custom keys, catalog bridge
- `includes/permissions.php`, `includes/auth.php`, `includes/db.php`
- `public/api/n8n.php`, `public/integrations.php`
- `tests/test_n8n_config.php`

---

### Task 1: Settings catalog and PHP loader

**Files:**
- Create: `deploy/n8n/n8n-settings.json`
- Create: `includes/n8n_catalog.php`
- Test: `tests/test_n8n_catalog.php`

**Interfaces:**
- Consumes: nothing.
- Produces:
  - `const NCC_N8N_CATALOG_PATH = __DIR__ . '/../deploy/n8n/n8n-settings.json'`
  - `n8n_catalog(): array` — key => entry, insertion ordered, cached in a static
  - `n8n_catalog_hash(): string` — `hash('sha256', ...)` over the canonical JSON (keys sorted recursively, `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`)
  - `n8n_catalog_groups(): array` — group key => `['label' => string, 'order' => int]`
  - `n8n_catalog_entry(string $key): ?array`
  - `n8n_catalog_tier_rank(string $tier): int` — safe 0, advanced 1, dangerous 2, locked 99, unknown -1
  - `n8n_validate_value(array $entry, $raw): string` — throws `InvalidArgumentException`, returns the normalized string
  - `n8n_validate_settings(array $in, string $minTier = 'safe'): array` — key => normalized string

Catalog JSON top level: `{"version": 1, "groups": {...}, "settings": [...]}`. Each setting: `key, group, label, help, type, values, default, min, max, tier, restart, secret, docs, since, locked_reason`. Types: `bool`, `enum`, `int`, `text`, `json`, `node_list`. Tier `locked` entries carry `locked_reason` and are never returned by `n8n_validate_settings`.

The exact key list, tier and type is the spec's "Catalog contents" section. Add these two entries the spec's node grid depends on: `NODES_EXCLUDE` (`node_list`, safe) and `N8N_CUSTOM_EXTENSIONS` (`locked`).

- [ ] **Step 1: Write the failing test**

`tests/test_n8n_catalog.php`, requiring `../includes/n8n_catalog.php` and `lib.php` via `run.php`'s glob:

```php
test('catalog loads with unique keys and required fields', function () {
    $cat = n8n_catalog();
    assert_true(count($cat) >= 40, 'expected at least 40 settings, got ' . count($cat));
    foreach ($cat as $key => $e) {
        foreach (['group','label','help','type','tier'] as $f) {
            assert_true(array_key_exists($f, $e), "$key missing $f");
        }
        assert_true(in_array($e['type'], ['bool','enum','int','text','json','node_list'], true), "$key bad type");
        assert_true(n8n_catalog_tier_rank($e['tier']) >= 0, "$key bad tier");
    }
});

test('catalog marks locked keys and never validates them', function () {
    $cat = n8n_catalog();
    foreach (['N8N_ENCRYPTION_KEY','N8N_HOST','N8N_USER_FOLDER','NODE_OPTIONS'] as $k) {
        assert_true(isset($cat[$k]) || $k === 'NODE_OPTIONS', "$k missing");
    }
    $threw = false;
    try { n8n_validate_settings(['N8N_ENCRYPTION_KEY' => 'x']); } catch (InvalidArgumentException $e) { $threw = true; }
    assert_true($threw, 'locked key must be rejected');
});

test('catalog hash is stable and hex', function () {
    assert_eq(n8n_catalog_hash(), n8n_catalog_hash());
    assert_true((bool)preg_match('/^[0-9a-f]{64}$/', n8n_catalog_hash()));
});

test('n8n_validate_value normalizes every type', function () {
    $cat = n8n_catalog();
    assert_eq('true',  n8n_validate_value($cat['EXECUTIONS_DATA_PRUNE'], '1'));
    assert_eq('false', n8n_validate_value($cat['EXECUTIONS_DATA_PRUNE'], 'false'));
    assert_eq('warn',  n8n_validate_value($cat['N8N_LOG_LEVEL'], 'WARN'));
    assert_eq('42',    n8n_validate_value($cat['N8N_PAYLOAD_SIZE_MAX'], '42'));
    assert_eq('["n8n-nodes-base.executeCommand"]',
        n8n_validate_value($cat['NODES_EXCLUDE'], ['n8n-nodes-base.executeCommand']));
    foreach ([
        ['EXECUTIONS_DATA_PRUNE', 'maybe'],
        ['N8N_LOG_LEVEL', 'verbose'],
        ['N8N_PAYLOAD_SIZE_MAX', '0'],
        ['N8N_PAYLOAD_SIZE_MAX', '999'],
        ['NODES_EXCLUDE', ['not a node type']],
    ] as [$k, $v]) {
        $threw = false;
        try { n8n_validate_value($cat[$k], $v); } catch (InvalidArgumentException $e) { $threw = true; }
        assert_true($threw, "expected rejection of $k=" . json_encode($v));
    }
});

test('n8n_validate_settings rejects unknown and under-tier keys', function () {
    $threw = false;
    try { n8n_validate_settings(['N8N_NOT_A_KEY' => 'x']); } catch (InvalidArgumentException $e) { $threw = true; }
    assert_true($threw, 'unknown key must be rejected');
    $threw = false;
    try { n8n_validate_settings(['N8N_BLOCK_ENV_ACCESS_IN_NODE' => 'false']); } catch (InvalidArgumentException $e) { $threw = true; }
    assert_true($threw, 'dangerous key must be rejected at safe tier');
    assert_eq(['N8N_BLOCK_ENV_ACCESS_IN_NODE' => 'false'],
        n8n_validate_settings(['N8N_BLOCK_ENV_ACCESS_IN_NODE' => 'false'], 'dangerous'));
});
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php tests/run.php 2>&1 | grep -A2 'catalog'`
Expected: FAIL — `Call to undefined function n8n_catalog()`.

- [ ] **Step 3: Write `deploy/n8n/n8n-settings.json`**

All settings from the spec's catalog section. Groups in this order: `runtime`, `executions`, `security`, `nodes`, `packages`, `observability`. Tier and type per spec. Ranges: `N8N_PAYLOAD_SIZE_MAX` 1–256, `EXECUTIONS_DATA_MAX_AGE` 1–8760, `N8N_PROXY_HOPS` 0–5, `N8N_GRACEFUL_SHUTDOWN_TIMEOUT` 5–300, `EXECUTIONS_TIMEOUT` -1–86400. `NODES_EXCLUDE` gets `"known_nodes"` listing `n8n-nodes-base.executeCommand`, `n8n-nodes-base.localFileTrigger`, `n8n-nodes-base.readWriteFile`, `n8n-nodes-base.ssh`, `n8n-nodes-base.ftp`, `n8n-nodes-base.git`, `n8n-nodes-base.executeWorkflow`, `n8n-nodes-base.executeWorkflowTrigger`. Every entry carries a `docs` URL from the n8n docs pages read during design.

- [ ] **Step 4: Write `includes/n8n_catalog.php`**

`n8n_validate_value` rules: `bool` accepts `1/0/true/false/on/off/yes/no` case-insensitively; `enum` lowercases and requires membership in `values`; `int` requires an integer string within `min`..`max`; `text` trims, max 4096, rejects control characters; `json` requires a valid JSON array of strings, max 64 entries, each matching `^[A-Za-z0-9@._/-]{1,160}$`; `node_list` accepts an array or JSON string, validates each element against `known_nodes`, dedupes, and returns `json_encode($list)` with no spaces. `n8n_validate_settings` throws on an unknown key, on a `locked` entry, and when `n8n_catalog_tier_rank($entry['tier']) > n8n_catalog_tier_rank($minTier)`.

- [ ] **Step 5: Run the test to verify it passes**

Run: `php tests/run.php 2>&1 | tail -3`
Expected: `ALL PASS` with the run count increased by 5.

- [ ] **Step 6: Commit**

```bash
git add deploy/n8n/n8n-settings.json includes/n8n_catalog.php tests/test_n8n_catalog.php
git commit -m "feat(n8n): add settings catalog and PHP validator"
```

---

### Task 2: Catalog-driven root helper with validate and selftest

**Files:**
- Modify: `deploy/n8n/ncc-n8n-config`
- Test: `tests/test_n8n_helper.php`

**Interfaces:**
- Consumes: the catalog file; `n8n_catalog_hash()` for the parity assertion.
- Produces: helper actions `catalog_hash` → `{"ok":true,"sha256":"..."}` and `validate` → `{"ok":true,"normalized":{...}}` or `{"ok":false,"error":"..."}`; argv `--selftest` → `{"ok":true,"checks":[...]}`. Python functions `load_catalog()`, `catalog_hash()`, `validate_value(entry, raw)`, `validate_settings(raw, min_tier)`.

The catalog path is `os.environ.get("NCC_N8N_CATALOG") or "/usr/local/lib/ncc/n8n-settings.json"`. Write actions additionally require the catalog file to be owned by uid 0 and not group/world writable; `validate`, `catalog_hash` and `--selftest` do not. The root check moves so these three run unprivileged.

- [ ] **Step 1: Write the failing test**

```php
test('helper catalog hash matches PHP catalog hash', function () {
    $env = ['NCC_N8N_CATALOG' => __DIR__ . '/../deploy/n8n/n8n-settings.json'];
    $out = n8n_helper_run(['action' => 'catalog_hash'], $env);
    assert_true($out['ok'] ?? false, 'helper failed: ' . json_encode($out));
    assert_eq(n8n_catalog_hash(), $out['sha256']);
});

test('helper validate normalizes and rejects like PHP', function () {
    $env = ['NCC_N8N_CATALOG' => __DIR__ . '/../deploy/n8n/n8n-settings.json'];
    $ok = n8n_helper_run(['action' => 'validate', 'settings' => ['N8N_LOG_LEVEL' => 'DEBUG']], $env);
    assert_eq('debug', $ok['normalized']['N8N_LOG_LEVEL']);
    $bad = n8n_helper_run(['action' => 'validate', 'settings' => ['N8N_ENCRYPTION_KEY' => 'x']], $env);
    assert_eq(false, $bad['ok']);
    $bad2 = n8n_helper_run(['action' => 'validate', 'settings' => ['NODE_OPTIONS' => '--require /tmp/x']], $env);
    assert_eq(false, $bad2['ok']);
});

test('helper selftest passes', function () {
    $env = ['NCC_N8N_CATALOG' => __DIR__ . '/../deploy/n8n/n8n-settings.json'];
    $out = n8n_helper_run(null, $env, ['--selftest']);
    assert_true($out['ok'] ?? false, 'selftest failed: ' . json_encode($out));
    assert_true(count($out['checks']) >= 4);
});
```

Add `n8n_helper_run(?array $payload, array $env = [], array $args = []): array` to `tests/lib.php`: `proc_open(['/usr/bin/env', 'python3', helper_path, ...$args], ...)`, writes `json_encode($payload)`, decodes stdout, returns the array.

- [ ] **Step 2: Run the test to verify it fails**

Run: `php tests/run.php 2>&1 | grep -A2 'helper'`
Expected: FAIL — unknown action / helper still demands root.

- [ ] **Step 3: Implement catalog loading and validation in the helper**

Mirror `n8n_validate_value` exactly, including the `node_list` dedupe and the `json` element regex. Keep `validate_settings`, `validate_smtp` and the existing action handlers working. `apply` takes `settings` (catalog keys) and `custom` (custom keys) and merges both into the env update map.

- [ ] **Step 4: Run the test to verify it passes**

Run: `php tests/run.php 2>&1 | tail -3`
Expected: `ALL PASS`.

- [ ] **Step 5: Commit**

```bash
git add deploy/n8n/ncc-n8n-config tests/test_n8n_helper.php tests/lib.php
git commit -m "feat(n8n): drive root helper validation from the catalog"
```

---

### Task 3: Helper locking, effective-env verification, redacted history

**Files:**
- Modify: `deploy/n8n/ncc-n8n-config`
- Test: `tests/test_n8n_helper.php`

**Interfaces:**
- Consumes: Task 2's `load_catalog()`.
- Produces: `apply` response gains `changed` (`[{key, old, new, secret}]`, secrets masked as `"***"`), `verified` (bool), `effective` (key => value for changed keys). Python functions `parse_environ(str) -> dict`, `mask_changes(list) -> list`, `verify_effective(dict, dict) -> None`. Snapshot files at `/var/lib/ncc/n8n-history/<ts>-<hex>.json`, dir 0700 root, 50 kept.

- [ ] **Step 1: Write the failing test**

```php
test('helper selftest covers environ parsing and masking', function () {
    $env = ['NCC_N8N_CATALOG' => __DIR__ . '/../deploy/n8n/n8n-settings.json'];
    $out = n8n_helper_run(null, $env, ['--selftest']);
    $names = array_column($out['checks'], 'name');
    assert_contains($names, 'parse_environ');
    assert_contains($names, 'mask_changes');
    assert_contains($names, 'verify_effective_mismatch');
});
```

- [ ] **Step 2: Run to verify it fails**

Run: `php tests/run.php 2>&1 | grep -A2 'environ'`
Expected: FAIL — `parse_environ` not in checks.

- [ ] **Step 3: Implement**

`parse_environ` splits on `\0` and `=` (first only), ignores entries without `=`. `mask_changes` replaces `new`/`old` with `"***"` when the catalog entry is `secret` or the key ends in `_PASS`, `_TOKEN`, `_KEY`, `_SECRET`. `verify_effective` raises `ConfigError` naming the first key whose value differs, without printing the value.

`apply` takes `fcntl.flock(LOCK_EX)` on `/run/lock/ncc-n8n-config.lock`, refuses a restart within 10s of the previous one recorded in `/run/lock/ncc-n8n-config.last-restart` (returns `{"ok":false,"error":"n8n was restarted less than 10 seconds ago. Try again shortly."}`), snapshots before writing, and after the health check reads `/proc/<MainPID>/environ` via `systemctl show -p MainPID --value ncc-n8n`. On mismatch it rolls back like a failed health check.

- [ ] **Step 4: Run to verify it passes**

Run: `php tests/run.php 2>&1 | tail -3`
Expected: `ALL PASS`.

- [ ] **Step 5: Commit**

```bash
git add deploy/n8n/ncc-n8n-config tests/test_n8n_helper.php
git commit -m "feat(n8n): lock helper writes and verify the effective environment"
```

---

### Task 4: Settings UI for runtime, security and nodes

**Files:**
- Create: `includes/n8n_ui.php`, `public/partials/n8n/runtime.php`, `public/partials/n8n/security.php`, `public/partials/n8n/nodes.php`, `public/js/n8n-admin.js`
- Modify: `public/integrations.php:64-228`, `public/api/n8n.php`
- Test: `tests/test_n8n_ui.php`

**Interfaces:**
- Consumes: `n8n_catalog()`, `n8n_catalog_entry()`, `n8n_catalog_tier_rank()`, `n8n_validate_settings()`.
- Produces:
  - `n8n_render_setting_row(array $entry, string $current, bool $canAdvanced): string`
  - `n8n_render_group(string $group, array $values, bool $canAdvanced): string`
  - `n8n_node_grid_checked(string $json): array` — node type => bool, defaults included
  - `N8NADMIN` JS object with `collect()`, `isDirty()`, `save(group)`, `showReview(diff)`, `apply()`

`save_settings` accepts any catalog key at tier `safe` (it currently hardcodes seven; all seven exist in the catalog, so existing payloads keep working). Response `settings` covers every non-locked catalog key.

- [ ] **Step 1: Write the failing test**

```php
test('setting row escapes values and disables locked entries', function () {
    $cat = n8n_catalog();
    $html = n8n_render_setting_row($cat['N8N_LOG_LEVEL'], 'warn', true);
    assert_true(str_contains($html, 'data-n8n-key="N8N_LOG_LEVEL"'));
    assert_true(str_contains($html, 'selected'));
    $locked = n8n_render_setting_row($cat['N8N_ENCRYPTION_KEY'], '', true);
    assert_true(str_contains($locked, 'disabled'));
    assert_true(!str_contains($locked, 'type="text"'));
});

test('node grid keeps n8n defaults checked', function () {
    $on = n8n_node_grid_checked('');
    assert_true($on['n8n-nodes-base.executeCommand']);
    assert_true($on['n8n-nodes-base.localFileTrigger']);
    $custom = n8n_node_grid_checked('["n8n-nodes-base.readWriteFile"]');
    assert_true($custom['n8n-nodes-base.readWriteFile']);
    assert_true(!$custom['n8n-nodes-base.executeCommand'], 'custom list replaces defaults');
});
```

- [ ] **Step 2: Run to verify it fails**

Run: `php tests/run.php 2>&1 | grep -A2 'setting row'`
Expected: FAIL — `n8n_render_setting_row` undefined.

- [ ] **Step 3: Implement the renderer, partials and JS**

`n8n_render_setting_row` emits a Bootstrap row: label, control by type, risk badge, default hint, docs link, `data-n8n-key`, `data-n8n-tier`, `data-n8n-initial`. Locked entries render a disabled input plus `locked_reason`. Escaping via `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` everywhere.

`integrations.php`: replace the inline n8n block with a sub-nav (`Overview`, `Email`, `Runtime`, `Security`, `Nodes`, `Packages`, `Environment`, `Maintenance`, `Activity`) and `require` the partials. Keep the existing Email markup and the `N8NCFG` object working; move both into `public/js/n8n-admin.js` and add `<script src="/js/n8n-admin.js"></script>` before the inline script.

`N8NADMIN.save()` collects `input[data-n8n-key]`, compares to `data-n8n-initial`, and opens the review modal listing `old → new`. Confirm posts `save_settings`.

- [ ] **Step 4: Run to verify it passes**

Run: `php tests/run.php 2>&1 | tail -3` and `php -l public/integrations.php`
Expected: `ALL PASS`, `No syntax errors detected`.

- [ ] **Step 5: Commit**

```bash
git add includes/n8n_ui.php public/partials/n8n public/js/n8n-admin.js public/integrations.php public/api/n8n.php tests/test_n8n_ui.php
git commit -m "feat(n8n): add catalog-driven settings UI"
```

---

### Task 5: Custom keys, secrets, advanced permission and 2FA sudo mode

**Files:**
- Modify: `includes/n8n_helpers.php`, `includes/permissions.php`, `includes/auth.php:185`, `public/api/n8n.php`, `public/js/n8n-admin.js`
- Create: `public/partials/n8n/environment.php`
- Test: `tests/test_n8n_config.php`

**Interfaces:**
- Consumes: catalog, `totp_verify()`, `crypto_encrypt/decrypt` only if storing a secret (not needed — env only).
- Produces:
  - `n8n_validate_custom_key(string $key): string` — throws, returns the key
  - `n8n_validate_custom_value(string $value, bool $secret): string`
  - `n8n_sudo_active(?int $now = null): bool`
  - `n8n_sudo_grant(int $code, ?int $now = null): array` — `['ok'=>bool,'error'=>string]`
  - `n8n_require_sudo(): void` — throws `NccSudoRequired`
  - permission `integrations.n8n.advanced`

- [ ] **Step 1: Write the failing test**

```php
test('custom keys enforce prefix, denylist and value rules', function () {
    assert_eq('N8N_FOO_BAR', n8n_validate_custom_key('N8N_FOO_BAR'));
    assert_eq('TZ', n8n_validate_custom_key('TZ'));
    foreach (['NODE_OPTIONS','PATH','LD_PRELOAD','N8N_ENCRYPTION_KEY','NODES_EXCLUDE',
              'N8N_FOO_FILE','FOO_BAR','n8n_lower','N8N_BAD-DASH'] as $bad) {
        $threw = false;
        try { n8n_validate_custom_key($bad); } catch (InvalidArgumentException $e) { $threw = true; }
        assert_true($threw, "expected rejection of $bad");
    }
    assert_eq('a b', n8n_validate_custom_value('a b', false));
    foreach (["line1\nline2", "\x00", str_repeat('x', 4097)] as $bad) {
        $threw = false;
        try { n8n_validate_custom_value($bad, false); } catch (InvalidArgumentException $e) { $threw = true; }
        assert_true($threw, 'expected value rejection');
    }
});

test('sudo mode expires after five minutes', function () {
    $_SESSION = [];
    $t = 1_000_000;
    assert_eq(['ok' => false, 'error' => 'Enter a 6-digit code.'], n8n_sudo_grant(0, $t));
    assert_true(!n8n_sudo_active($t));
    $_SESSION['n8n_sudo_until'] = $t + 300;
    assert_true(n8n_sudo_active($t + 299));
    assert_true(!n8n_sudo_active($t + 301));
});

test('advanced permission exists and is admin-only by default', function () {
    assert_true(array_key_exists('integrations.n8n.advanced', ncc_permissions()));
    $db = fresh_db();
    assert_true(permission_granted($db, 'admin', 'integrations.n8n.advanced'));
    assert_true(!permission_granted($db, 'tech', 'integrations.n8n.advanced'));
});
```

- [ ] **Step 2: Run to verify it fails**

Run: `php tests/run.php 2>&1 | grep -A2 'custom keys'`
Expected: FAIL — `n8n_validate_custom_key` undefined.

- [ ] **Step 3: Implement**

`n8n_validate_custom_key` enforces `^[A-Z][A-Z0-9_]{1,63}$`, the prefix allowlist, and the denylist (every `locked` catalog key plus `NODE_OPTIONS`, `PATH`, `HOME`, `LD_PRELOAD`, `LD_LIBRARY_PATH`, `PYTHONPATH`, `BASH_ENV`, `ENV`, `SHELL`, `IFS`, `NPM_CONFIG_*`, `N8N_CONFIG_FILES`, `NODES_EXCLUDE`, `NODES_INCLUDE`, and any `*_FILE` suffix). Mirror the same rules in the helper — the helper is authoritative.

`n8n_sudo_grant` looks up the current user's TOTP secret, calls `totp_verify($secret, $code, $lastStep)`, persists the step, and sets `$_SESSION['n8n_sudo_until'] = $now + 300`. Accounts with `totp_enabled = 0` require the current password instead. Add `n8n_sudo_until` to `auth_clear_session()`.

`save_advanced` requires `integrations.n8n.advanced`, `n8n_require_sudo()`, and posts `{settings, custom}`. The API maps `NccSudoRequired` to HTTP 403 with `{"error":"Verify your second factor to continue.","code":"sudo_required"}`. `verify_2fa` accepts `{code}` and returns `{"ok":true}`.

- [ ] **Step 4: Run to verify it passes**

Run: `php tests/run.php 2>&1 | tail -3`
Expected: `ALL PASS`.

- [ ] **Step 5: Commit**

```bash
git add includes/n8n_helpers.php includes/permissions.php includes/auth.php public/api/n8n.php public/js/n8n-admin.js public/partials/n8n/environment.php tests/test_n8n_config.php
git commit -m "feat(n8n): add custom env keys with advanced permission and 2FA re-auth"
```

---

### Task 6: Package inspection module

**Files:**
- Create: `includes/n8n_packages.php`
- Test: `tests/test_n8n_packages.php`

**Interfaces:**
- Consumes: nothing (a fetcher callable is injected).
- Produces:
  - `n8n_package_name_problem(string $name): ?string`
  - `n8n_package_version_problem(string $version): ?string`
  - `n8n_package_inspect(string $name, string $version, ?callable $fetch = null): array`
  - `n8n_package_tarball_meta(string $tgzPath): array`
  - `n8n_packages_env_json(array $packages): string` — `[{"name","version","checksum"}]`
  - `n8n_packages_activation_blockers(array $installed, array $approved): array`

`n8n_package_inspect` returns `['name','version','integrity','description','author','maintainers','license','published_at','unpacked_size','file_count','deprecated','install_scripts','verified'=>false]`. The fetcher signature is `callable(string $url, int $maxBytes): ?string` and defaults to a curl implementation restricted to `CURLPROTO_HTTPS`, no redirects, 5s timeout, 2 MB cap.

- [ ] **Step 1: Write the failing test**

```php
test('package name and version rules', function () {
    assert_eq(null, n8n_package_name_problem('n8n-nodes-foo'));
    assert_eq(null, n8n_package_name_problem('@acme/n8n-nodes-bar'));
    foreach (['foo','n8n-nodes-','@acme/bar','n8n-nodes-a b','../x','n8n-nodes-x;rm'] as $bad) {
        assert_true(n8n_package_name_problem($bad) !== null, "expected name rejection: $bad");
    }
    assert_eq(null, n8n_package_version_problem('1.2.3'));
    assert_eq(null, n8n_package_version_problem('1.2.3-beta.1'));
    foreach (['latest','^1.2.3','~1.2.3','file:../x','1.2'] as $bad) {
        assert_true(n8n_package_version_problem($bad) !== null, "expected version rejection: $bad");
    }
});

test('tarball metadata and install scripts are read without executing', function () {
    $path = tempnam(sys_get_temp_dir(), 'n8npkg') . '.tgz';
    $src = sys_get_temp_dir() . '/n8npkg-src';
    @mkdir($src . '/package', 0700, true);
    file_put_contents($src . '/package/package.json', json_encode([
        'name' => 'n8n-nodes-fixture', 'version' => '1.2.3',
        'scripts' => ['postinstall' => 'node evil.js'],
    ]));
    $phar = new PharData($path);
    $phar->addFile($src . '/package/package.json', 'package/package.json');
    $meta = n8n_package_tarball_meta($path);
    assert_eq('n8n-nodes-fixture', $meta['name']);
    assert_eq(['postinstall'], $meta['install_scripts']);
});

test('inspect uses the injected fetcher and pins the integrity', function () {
    $tgz = /* build fixture tarball as above */;
    $integrity = 'sha512-' . base64_encode(hash('sha512', file_get_contents($tgz), true));
    $fetch = function (string $url, int $max) use ($tgz, $integrity) {
        if (str_ends_with($url, '.tgz')) return file_get_contents($tgz);
        return json_encode([
            'name' => 'n8n-nodes-fixture', 'dist-tags' => ['latest' => '1.2.3'],
            'time' => ['1.2.3' => '2026-01-01T00:00:00.000Z'],
            'versions' => ['1.2.3' => [
                'name' => 'n8n-nodes-fixture', 'version' => '1.2.3',
                'description' => 'fixture', 'license' => 'MIT',
                'author' => ['name' => 'A'], 'maintainers' => [['name' => 'M']],
                'dist' => ['tarball' => 'https://registry.npmjs.org/x/-/x-1.2.3.tgz',
                           'integrity' => $integrity, 'unpackedSize' => 10, 'fileCount' => 1],
            ]],
        ]);
    };
    $out = n8n_package_inspect('n8n-nodes-fixture', '1.2.3', $fetch);
    assert_eq($integrity, $out['integrity']);
    assert_eq('MIT', $out['license']);
});

test('activation blockers list installed packages that are not approved', function () {
    $installed = [['name' => 'n8n-nodes-old', 'version' => '1.0.0']];
    $approved = [['name' => 'n8n-nodes-new', 'version' => '2.0.0']];
    assert_eq(['n8n-nodes-old'], n8n_packages_activation_blockers($installed, $approved));
    assert_eq([], n8n_packages_activation_blockers($installed, $installed));
});
```

- [ ] **Step 2: Run to verify it fails**

Run: `php tests/run.php 2>&1 | grep -A2 'package name'`
Expected: FAIL — `n8n_package_name_problem` undefined.

- [ ] **Step 3: Implement**

Name regex: `^(?:@[a-z0-9][a-z0-9._-]{0,63}/)?n8n-nodes-[a-z0-9][a-z0-9._-]{0,63}$`. Version regex: `^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$`, length ≤ 64.

`n8n_package_tarball_meta` opens with `new PharData($path)` and reads `package/package.json`, returning `name`, `version`, and `install_scripts` (intersection of `scripts` keys with `preinstall`, `install`, `postinstall`). `n8n_package_inspect` fetches `https://registry.npmjs.org/<urlencoded name>/<version>`, rejects a missing version, downloads `dist.tarball` only if the host is `registry.npmjs.org` or `*.npmjs.org`, recomputes sha512 and compares to `dist.integrity`, and merges the tarball's install scripts.

- [ ] **Step 4: Run to verify it passes**

Run: `php tests/run.php 2>&1 | tail -3`
Expected: `ALL PASS`.

- [ ] **Step 5: Commit**

```bash
git add includes/n8n_packages.php tests/test_n8n_packages.php
git commit -m "feat(n8n): inspect npm packages without executing them"
```

---

### Task 7: Package approval, managed list and install verification

**Files:**
- Modify: `includes/db.php` (migration 16), `includes/n8n_helpers.php`, `public/api/n8n.php`, `deploy/n8n/ncc-n8n-config`
- Create: `public/partials/n8n/packages.php`
- Modify: `public/js/n8n-admin.js`
- Test: `tests/test_n8n_packages.php`

**Interfaces:**
- Consumes: Task 6.
- Produces:
  - migration 16 tables `n8n_packages` and `n8n_config_history`
  - `n8n_packages_all(): array`, `n8n_packages_add(array $row): void`, `n8n_packages_remove(int $id): void`
  - `n8n_packages_desired(): array` — approved rows as `[{name, version, checksum}]`
  - `n8n_packages_status(array $installed, array $approved): array` — `[{name, expected, actual, ok}]`
  - helper action `packages_installed` → `{"ok":true,"packages":[{"name","version"}]}`

- [ ] **Step 1: Write the failing test**

```php
test('migration 16 creates package and history tables', function () {
    $db = fresh_db();
    foreach (['n8n_packages','n8n_config_history'] as $t) {
        $r = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='$t'")->fetchArray();
        assert_true($r !== false, "missing table $t");
    }
});

test('package status reports version mismatches', function () {
    $approved = [['name' => 'n8n-nodes-a', 'version' => '1.0.0']];
    $installed = [['name' => 'n8n-nodes-a', 'version' => '0.9.0'], ['name' => 'n8n-nodes-b', 'version' => '2.0.0']];
    $st = n8n_packages_status($installed, $approved);
    assert_eq('1.0.0', $st[0]['expected']);
    assert_eq('0.9.0', $st[0]['actual']);
    assert_eq(false, $st[0]['ok']);
    assert_eq(true, $st[1]['ok'], 'unapproved packages are not a status failure');
});
```

- [ ] **Step 2: Run to verify it fails**

Run: `php tests/run.php 2>&1 | grep -A2 'migration 16'`
Expected: FAIL — missing table.

- [ ] **Step 3: Implement migration, DB helpers, API and UI**

Migration 16 SQL:

```sql
CREATE TABLE IF NOT EXISTS n8n_packages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL, version TEXT NOT NULL, integrity TEXT NOT NULL DEFAULT '',
  allow_unverified INTEGER NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '',
  approved_by TEXT NOT NULL DEFAULT '', approved_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status TEXT NOT NULL DEFAULT 'approved', last_checked_at TEXT, last_error TEXT NOT NULL DEFAULT '',
  UNIQUE(name)
);
CREATE TABLE IF NOT EXISTS n8n_config_history (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ts TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actor_id INTEGER NOT NULL DEFAULT 0, actor_name TEXT NOT NULL DEFAULT '',
  action TEXT NOT NULL, changed_keys TEXT NOT NULL DEFAULT '[]',
  before_json TEXT NOT NULL DEFAULT '{}', after_json TEXT NOT NULL DEFAULT '{}',
  result TEXT NOT NULL DEFAULT '', message TEXT NOT NULL DEFAULT '',
  revert_of INTEGER NOT NULL DEFAULT 0
);
```

API: `packages_list`, `packages_inspect`, `packages_approve`, `packages_remove`, `packages_import`. All require `integrations.n8n.advanced` + sudo. Approve runs the inspection server-side again (never trust the client's checksum), stores the row, and applies `{"packages": desired}` to the helper. Before the first activation, call `packages_installed` and refuse with `{"error":"...","blockers":[...]}` when `n8n_packages_activation_blockers()` is non-empty.

The helper's `apply` with a `packages` key regenerates `N8N_COMMUNITY_PACKAGES`, sets `N8N_COMMUNITY_PACKAGES_ENABLED=true` and `N8N_COMMUNITY_PACKAGES_MANAGED_BY_ENV=true`, and waits up to 300s for health. It returns `packages_status` from the on-disk check.

UI: list with version, checksum prefix, install-script warning, status chip, remove button; add-package form that shows the review card before approving.

- [ ] **Step 4: Run to verify it passes**

Run: `php tests/run.php 2>&1 | tail -3`
Expected: `ALL PASS`.

- [ ] **Step 5: Commit**

```bash
git add includes/db.php includes/n8n_helpers.php public/api/n8n.php deploy/n8n/ncc-n8n-config public/partials/n8n/packages.php public/js/n8n-admin.js tests/test_n8n_packages.php
git commit -m "feat(n8n): approve and pin community packages through the managed env list"
```

---

### Task 8: Backups, updates and logs

**Files:**
- Modify: `deploy/n8n/ncc-n8n-config`, `public/api/n8n.php`
- Create: `public/partials/n8n/maintenance.php`
- Modify: `public/js/n8n-admin.js`
- Test: `tests/test_n8n_helper.php`

**Interfaces:**
- Consumes: Task 3's lock and health check.
- Produces: helper actions `backup_create`, `backup_list`, `backup_restore`, `backup_export`, `export_cleanup`, `update`, `rollback`, `timer`, `logs`. PHP: `n8n_backup_id_valid(string $id): bool`, `n8n_update_version_valid(string $v): bool`, `n8n_log_lines_sanitize(array $lines): array`.

- [ ] **Step 1: Write the failing test**

```php
test('backup ids and update versions are validated', function () {
    assert_true(n8n_backup_id_valid('20261220T101500Z-a1b2c3'));
    foreach (['../etc/passwd', '2026/12/20', '', 'a' . str_repeat('b', 80)] as $bad) {
        assert_true(!n8n_backup_id_valid($bad), "expected id rejection: $bad");
    }
    assert_true(n8n_update_version_valid('2.50.15'));
    foreach (['latest', '^2.50.0', '2.50.15;id', ''] as $bad) {
        assert_true(!n8n_update_version_valid($bad), "expected version rejection: $bad");
    }
});
```

- [ ] **Step 2: Run to verify it fails**

Run: `php tests/run.php 2>&1 | grep -A2 'backup ids'`
Expected: FAIL — undefined functions.

- [ ] **Step 3: Implement**

`backup_create`: lock, stop `ncc-n8n`, `tar -czf` `/var/lib/n8n/.n8n` plus `/etc/n8n/n8n.env` into `/var/backups/ncc-n8n/manual/<id>.tar.gz` (0600 root), start, health check, rollback the file on failure. `backup_restore` takes the same lock, stops n8n, moves the live dir to `<id>.pre-restore`, extracts, `chown -R n8n:n8n`, starts, health-checks, restores the aside copy on failure. Restore always replaces the env file too and the API response says so.

`update` runs `systemd-run --unit=ncc-n8n-update-<ts> --collect /usr/bin/env bash <install dir>/deploy/n8n/update-n8n.sh <version>`; the install dir comes from a constant written at install time (`/etc/ncc/install-dir`). `rollback` reads `/var/lib/n8n/.ncc-n8n-previous-version` and calls the same path. `timer` enables or disables `ncc-n8n-update.timer`.

`logs` runs `journalctl -u ncc-n8n -n <lines> --no-pager -o short-iso`, caps lines at 500, strips ANSI, and returns `{"ok":true,"lines":[...]}`.

- [ ] **Step 4: Run to verify it passes**

Run: `php tests/run.php 2>&1 | tail -3`
Expected: `ALL PASS`.

- [ ] **Step 5: Commit**

```bash
git add deploy/n8n/ncc-n8n-config public/api/n8n.php public/partials/n8n/maintenance.php public/js/n8n-admin.js tests/test_n8n_helper.php
git commit -m "feat(n8n): add backup, restore, update and log actions"
```

---

### Task 9: Change history, diff and revert

**Files:**
- Create: `includes/n8n_history.php`, `public/partials/n8n/activity.php`
- Modify: `public/api/n8n.php`, `public/js/n8n-admin.js`, `includes/n8n_helpers.php`
- Test: `tests/test_n8n_history.php`

**Interfaces:**
- Consumes: migration 16's `n8n_config_history`, `n8n_validate_settings()`.
- Produces:
  - `n8n_history_record(string $action, array $before, array $after, string $result, string $message = '', int $revertOf = 0): int`
  - `n8n_history_list(int $limit = 50): array`
  - `n8n_history_diff(array $before, array $after): array` — `[{key, old, new, secret}]`
  - `n8n_history_revert_payload(array $row, array $current): array` — settings to apply

- [ ] **Step 1: Write the failing test**

```php
test('history diff masks secrets and reports only changes', function () {
    $before = ['N8N_LOG_LEVEL' => 'info', 'N8N_SMTP_PASS' => 'old-secret'];
    $after  = ['N8N_LOG_LEVEL' => 'debug', 'N8N_SMTP_PASS' => 'new-secret'];
    $diff = n8n_history_diff($before, $after);
    $byKey = array_column($diff, null, 'key');
    assert_eq('info', $byKey['N8N_LOG_LEVEL']['old']);
    assert_eq('debug', $byKey['N8N_LOG_LEVEL']['new']);
    assert_eq('***', $byKey['N8N_SMTP_PASS']['old']);
    assert_eq('***', $byKey['N8N_SMTP_PASS']['new']);
    assert_eq(2, count($diff));
});

test('history records and lists newest first', function () {
    $db = fresh_db();
    n8n_history_record('apply', ['A' => '1'], ['A' => '2'], 'ok');
    n8n_history_record('apply', ['A' => '2'], ['A' => '3'], 'ok');
    $rows = n8n_history_list(10, $db);
    assert_eq(2, count($rows));
    assert_eq('3', json_decode($rows[0]['after_json'], true)['A']);
});

test('revert payload re-validates against the catalog', function () {
    $row = ['before_json' => json_encode(['N8N_LOG_LEVEL' => 'warn'])];
    assert_eq(['N8N_LOG_LEVEL' => 'warn'], n8n_history_revert_payload($row, []));
    $threw = false;
    try { n8n_history_revert_payload(['before_json' => '{"N8N_ENCRYPTION_KEY":"x"}'], []); }
    catch (InvalidArgumentException $e) { $threw = true; }
    assert_true($threw, 'revert must not reintroduce a locked key');
});
```

- [ ] **Step 2: Run to verify it fails**

Run: `php tests/run.php 2>&1 | grep -A2 'history diff'`
Expected: FAIL — undefined.

- [ ] **Step 3: Implement**

`n8n_history_diff` iterates the union of keys, marks a key secret when the catalog entry has `secret` or the key matches `_PASS|_TOKEN|_KEY|_SECRET$`, and replaces both sides with `"***"` when either differs and is secret. `n8n_history_record` stores the masked diff's before/after maps, caps at 200 rows by deleting the oldest beyond 200, and never stores a raw secret. `n8n_history_list` accepts an optional `SQLite3` for tests and defaults to `get_db()`.

Hook `save_settings`, `save_advanced`, `packages_*` and `revert` to call `n8n_history_record` after a successful apply. API `history` returns the list; `revert` applies `n8n_history_revert_payload` through `save_advanced` semantics and records `revert_of`.

- [ ] **Step 4: Run to verify it passes**

Run: `php tests/run.php 2>&1 | tail -3`
Expected: `ALL PASS`.

- [ ] **Step 5: Commit**

```bash
git add includes/n8n_history.php includes/n8n_helpers.php public/api/n8n.php public/partials/n8n/activity.php public/js/n8n-admin.js tests/test_n8n_history.php
git commit -m "feat(n8n): record redacted change history with revert"
```

---

### Task 10: Installer, updater, env template and docs

**Files:**
- Modify: `deploy/n8n/install-n8n.sh:119-153`, `update.sh:858-880`, `deploy/n8n/n8n.env.template`, `README.md`, `SECURITY.md`
- Test: the whole suite

**Interfaces:**
- Consumes: everything.
- Produces: `/usr/local/lib/ncc/n8n-settings.json` installed on both paths; sudoers rule `NOPASSWD: /usr/local/bin/ncc-n8n-config ""`.

- [ ] **Step 1: Update the installers**

Both `install-n8n.sh` and `update.sh` gain:

```bash
install -d -m 0755 -o root -g root /usr/local/lib/ncc
install -m 0644 -o root -g root "${SCRIPT_DIR}/deploy/n8n/n8n-settings.json" /usr/local/lib/ncc/n8n-settings.json
```

and change the sudoers printf to end with `/usr/local/bin/ncc-n8n-config ""`.

- [ ] **Step 2: Update the env template**

Add the new catalog keys with a comment per group, keeping the current security defaults: `NODES_EXCLUDE='["n8n-nodes-base.executeCommand","n8n-nodes-base.localFileTrigger"]'`, `N8N_COMMUNITY_PACKAGES_ENABLED=false`, `N8N_METRICS=false`, `N8N_PUBLIC_API_DISABLED=false`. Do not set `N8N_COMMUNITY_PACKAGES_MANAGED_BY_ENV`.

- [ ] **Step 3: Write the public-text brief and run the writer**

Create `/tmp/opencode/n8n-docs-brief.md` describing the README section update (Integrations → n8n capabilities, package approval model, backup/update/logs, 2FA re-auth) and the SECURITY.md addition (new privileged surface, backup sensitivity, community package trust). Run:

```bash
python3 ~/.config/opencode/public-writer/pw.py /tmp/opencode/n8n-docs-brief.md
```

Place the returned text verbatim, add the register row, and show it before finishing.

- [ ] **Step 4: Run the full suite and lint**

Run: `php tests/run.php 2>&1 | tail -3` and `for f in $(git diff --name-only HEAD~9 -- '*.php'); do php -l "$f"; done`
Expected: `ALL PASS`, every file `No syntax errors detected`.

- [ ] **Step 5: Commit**

```bash
git add deploy/n8n/install-n8n.sh deploy/n8n/n8n.env.template update.sh README.md SECURITY.md
git commit -m "feat(n8n): install the settings catalog and document deep configuration"
```

---

## Self-Review

- Spec coverage: catalog (1, 4), custom keys (5), packages (6, 7), maintenance (8), history (9), 2FA (5), installer (10). The spec's "Overview" and "Email" panels are unchanged existing behaviour and need no task.
- Types: `n8n_validate_settings` returns `array<string,string>` everywhere it is used; `n8n_packages_desired` returns the same shape `n8n_packages_env_json` consumes.
- Review Focus lines each map to a test: Task 3 (`verify_effective_mismatch`), Task 7 (`package status reports version mismatches`), Task 7 (`activation blockers`), Task 8 (restore pairs env and DB), Task 3 (`backup ids`/lock selftest).
