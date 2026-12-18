<?php
/**
 * Admin Panel — logs, system overview, and user management
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_auth();

$canLogs = user_can('logs.view');
$canUsers = user_can('users.manage');
if (!$canLogs && !$canUsers) {
    header('Location: /index.php');
    exit;
}
$defaultAdminTab = $canLogs ? 'logs' : 'users';

// Back-compat: the Integrations config moved to its own page.
if (($_GET['tab'] ?? '') === 'integrations') {
    header('Location: /integrations.php');
    exit;
}

$page_title = 'Admin Panel';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
/* ── Log viewer ─────────────────────────────────────────────────────────── */
.log-entry {
    display: flex;
    align-items: baseline;
    gap: 6px;
    padding: 3px 8px;
    border-left: 3px solid transparent;
    font-size: 0.78rem;
    font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
    line-height: 1.4;
    white-space: pre-wrap;
    word-break: break-all;
}
.log-entry:hover { background: rgba(255,255,255,0.04); }
.log-entry-error { border-left-color: #dc3545; }
.log-entry-warn  { border-left-color: #ffc107; }
.log-entry-info  { border-left-color: #0dcaf0; }
.log-entry-ok    { border-left-color: #198754; }
.log-entry-debug { border-left-color: #6c757d; }
.log-ts { color: #6c757d; min-width: 140px; flex-shrink: 0; font-size: 0.72rem; }
.log-msg { flex: 1; min-width: 0; color: #dee2e6; }
.log-ip { color: #6c757d; font-size: 0.72rem; flex-shrink: 0; }
.log-size-badge { color: #6c757d; font-size: 0.7rem; flex-shrink: 0; }
#log-display {
    background: #0d1117;
    border-radius: 0 0 8px 8px;
    min-height: 200px;
    max-height: 620px;
    overflow-y: auto;
}
.log-empty { color: #6c757d; text-align: center; padding: 60px 20px; font-family: monospace; }

</style>

<div class="content-wrapper">

    <!-- ── Page header ─────────────────────────────────────────────────────── -->
    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0 fw-bold">
                <i class="fa-solid fa-screwdriver-wrench me-2 text-primary"></i>Admin Panel
            </h4>
            <div class="text-muted small mt-1" id="admin-subtitle">
                System overview and application log viewer
            </div>
        </div>
    </div>

    <!-- ── Tab navigation ──────────────────────────────────────────────────── -->
    <ul class="nav nav-tabs mb-3" id="admin-main-tabs" role="tablist">
        <?php if ($canLogs): ?>
        <li class="nav-item">
            <button class="nav-link <?= $defaultAdminTab === 'logs' ? 'active' : '' ?>" id="tab-btn-logs"
                    onclick="ADMIN.switchTab('logs')">
                <i class="fa-solid fa-terminal me-1"></i>Logs
            </button>
        </li>
        <?php endif; ?>
        <?php if ($canUsers): ?>
        <li class="nav-item">
            <button class="nav-link <?= $defaultAdminTab === 'users' ? 'active' : '' ?>" id="tab-btn-users"
                    onclick="ADMIN.switchTab('users')">
                <i class="fa-solid fa-users-gear me-1"></i>Users
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" id="tab-btn-roles"
                    onclick="ADMIN.switchTab('roles')">
                <i class="fa-solid fa-user-lock me-1"></i>Roles
            </button>
        </li>
        <?php endif; ?>
    </ul>

    <!-- ══════════════════════════════════════════════════════════════════════ -->
    <!-- Logs tab                                                               -->
    <!-- ══════════════════════════════════════════════════════════════════════ -->
    <?php if ($canLogs): ?>
    <div id="admin-tab-logs" class="<?= $defaultAdminTab === 'logs' ? '' : 'd-none' ?>">

        <!-- ── System overview cards ─────────────────────────────────────── -->
        <div class="row g-3 mb-3" id="sysinfo-row">

            <!-- PHP Version -->
            <div class="col-sm-6 col-xl-3">
                <div class="ncc-card h-100">
                    <div class="ncc-card-body">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span style="font-size:.8rem;color:#8b949e">
                                <i class="fa-solid fa-code me-1"></i>PHP Runtime
                            </span>
                            <i class="fa-solid fa-code text-secondary opacity-25" style="font-size:1.5rem"></i>
                        </div>
                        <div id="si-php-ver" style="font-size:1.3rem;font-weight:700;color:#dee2e6">—</div>
                        <div id="si-mem-limit" style="font-size:.72rem;color:#6c757d">Memory limit —</div>
                    </div>
                </div>
            </div>

            <!-- System RAM -->
            <div class="col-sm-6 col-xl-3">
                <div class="ncc-card h-100">
                    <div class="ncc-card-body">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span style="font-size:.8rem;color:#8b949e">
                                <i class="fa-solid fa-memory me-1"></i>System RAM
                            </span>
                            <i class="fa-solid fa-memory text-secondary opacity-25" style="font-size:1.5rem"></i>
                        </div>
                        <div id="si-ram-avail" style="font-size:1.3rem;font-weight:700;color:#dee2e6">—</div>
                        <div id="si-ram-total" style="font-size:.72rem;color:#6c757d">Total —</div>
                    </div>
                </div>
            </div>

            <!-- Disk Free -->
            <div class="col-sm-6 col-xl-3">
                <div class="ncc-card h-100">
                    <div class="ncc-card-body">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span style="font-size:.8rem;color:#8b949e">
                                <i class="fa-solid fa-hard-drive me-1"></i>Disk Free
                            </span>
                            <i class="fa-solid fa-hard-drive text-secondary opacity-25" style="font-size:1.5rem"></i>
                        </div>
                        <div id="si-disk-free" style="font-size:1.3rem;font-weight:700;color:#dee2e6">—</div>
                        <div id="si-disk-total" style="font-size:.72rem;color:#6c757d">Total —</div>
                    </div>
                </div>
            </div>

            <!-- NCC Log -->
            <div class="col-sm-6 col-xl-3">
                <div class="ncc-card h-100">
                    <div class="ncc-card-body">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span style="font-size:.8rem;color:#8b949e">
                                <i class="fa-solid fa-file-lines me-1"></i>NCC Log Size
                            </span>
                            <i class="fa-solid fa-file-lines text-secondary opacity-25" style="font-size:1.5rem"></i>
                        </div>
                        <div id="si-log-size" style="font-size:1.3rem;font-weight:700;color:#dee2e6">—</div>
                        <div id="si-log-path" style="font-size:.68rem;color:#6c757d;word-break:break-all">—</div>
                    </div>
                </div>
            </div>

        </div><!-- /.row sysinfo -->

        <!-- ── Log Viewer card ────────────────────────────────────────────── -->
        <div class="ncc-card">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-terminal me-2"></i>Log Viewer</span>
                <span id="log-count-badge" class="badge bg-secondary ms-2 d-none"></span>
            </div>
            <div class="ncc-card-body pb-0">

                <!-- Controls row -->
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">

                    <!-- Source -->
                    <div class="d-flex align-items-center gap-1">
                        <label class="text-muted small mb-0 text-nowrap">Source:</label>
                        <select id="log-source" class="form-select form-select-sm"
                                style="min-width:180px"
                                onchange="ADMIN.onSourceChange()">
                            <option value="ncc_app">NCC App Log</option>
                        </select>
                    </div>

                    <!-- Lines -->
                    <div class="d-flex align-items-center gap-1">
                        <label class="text-muted small mb-0 text-nowrap">Lines:</label>
                        <select id="log-lines" class="form-select form-select-sm"
                                style="width:90px"
                                onchange="ADMIN.loadLogs()">
                            <option value="100">100</option>
                            <option value="250">250</option>
                            <option value="500" selected>500</option>
                            <option value="1000">1000</option>
                            <option value="2500">2500</option>
                            <option value="5000">5000</option>
                        </select>
                    </div>

                    <!-- Level -->
                    <div class="d-flex align-items-center gap-1">
                        <label class="text-muted small mb-0 text-nowrap">Level:</label>
                        <select id="log-level" class="form-select form-select-sm"
                                style="width:110px"
                                onchange="ADMIN.loadLogs()">
                            <option value="all">All</option>
                            <option value="info">Info+</option>
                            <option value="warn">Warn+</option>
                            <option value="error">Error only</option>
                        </select>
                    </div>

                    <!-- Search -->
                    <div class="d-flex align-items-center gap-1 flex-grow-1" style="min-width:160px">
                        <label class="text-muted small mb-0 text-nowrap">Search:</label>
                        <input type="text" id="log-search" class="form-control form-control-sm"
                               placeholder="Filter log lines…"
                               oninput="ADMIN.applySearch()"
                               style="min-width:120px">
                    </div>

                    <!-- Right-side buttons -->
                    <div class="d-flex align-items-center gap-2 ms-auto flex-wrap">

                        <!-- Refresh -->
                        <button class="btn btn-sm btn-outline-primary" onclick="ADMIN.loadLogs()" title="Refresh">
                            <i class="fa-solid fa-rotate-right me-1"></i>Refresh
                        </button>

                        <!-- Auto-refresh -->
                        <div class="d-flex align-items-center gap-1">
                            <label class="text-muted small mb-0 text-nowrap">Auto:</label>
                            <select id="log-auto" class="form-select form-select-sm"
                                    style="width:90px"
                                    onchange="ADMIN.setAutoRefresh(parseInt(this.value))">
                                <option value="0" selected>Off</option>
                                <option value="10">10s</option>
                                <option value="30">30s</option>
                                <option value="60">60s</option>
                                <option value="300">5min</option>
                            </select>
                        </div>

                        <!-- Clear NCC log (only shown when source is ncc_app) -->
                        <button id="btn-clear-log" class="btn btn-sm btn-outline-danger d-none"
                                onclick="ADMIN.clearNccLog()" title="Truncate the NCC app log">
                            <i class="fa-solid fa-trash me-1"></i>Clear Log
                        </button>

                    </div>
                </div>

            </div><!-- /.ncc-card-body (controls) -->

            <!-- Log display area — outside padding so it goes edge-to-edge -->
            <div id="log-display">
                <div class="log-empty">
                    <i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…
                </div>
            </div>

        </div><!-- /.ncc-card -->

    </div><!-- /#admin-tab-logs -->
    <?php endif; ?>


    <?php if ($canUsers): ?>
    <!-- Users tab -->
    <div id="admin-tab-users" class="<?= $defaultAdminTab === 'users' ? '' : 'd-none' ?>">
        <div class="ncc-card">
            <div class="ncc-card-header d-flex justify-content-between align-items-center">
                <span><i class="fa-solid fa-users-gear me-2"></i>User Accounts</span>
                <button class="btn btn-sm btn-primary" onclick="USERS.openAdd()">
                    <i class="fa-solid fa-user-plus me-1"></i>Add User
                </button>
            </div>
            <div class="ncc-card-body p-0">
                <table class="table table-sm table-dark mb-0 align-middle">
                    <thead><tr>
                        <th>Username</th><th>Role</th><th>2FA</th><th>Status</th>
                        <th>Last sign-in</th><th class="text-center">Sessions</th><th class="text-end">Actions</th>
                    </tr></thead>
                    <tbody id="users-tbody"><tr><td colspan="7" class="text-muted text-center py-4">Loading…</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Roles tab -->
    <div id="admin-tab-roles" class="d-none">
        <div class="ncc-card">
            <div class="ncc-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span><i class="fa-solid fa-user-lock me-2"></i>Role Permissions</span>
                <span class="small text-muted">Administrators always have every permission.</span>
            </div>
            <div class="ncc-card-body" id="roles-matrix">
                <div class="text-muted small py-3"><i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…</div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div><!-- /.content-wrapper -->

<!-- User add/edit modal -->
<div class="modal fade" id="userModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:460px">
    <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
      <div class="modal-header" style="border-bottom:1px solid #2d3139">
        <h6 class="modal-title" id="user-modal-title">Add User</h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="user-modal-alert" class="alert alert-danger py-2 d-none" style="font-size:.82rem"></div>
        <input type="hidden" id="user-modal-id">
        <div class="mb-3">
          <label class="form-label" style="font-size:.8rem">Username</label>
          <input type="text" id="user-modal-name" class="form-control form-control-sm" autocomplete="off">
          <div class="form-text" style="font-size:.72rem">Letters, numbers, dots, dashes and underscores.</div>
        </div>
        <div class="mb-3">
          <label class="form-label" style="font-size:.8rem">Password <span id="user-pw-hint" class="text-muted"></span></label>
          <input type="password" id="user-modal-pw" class="form-control form-control-sm" placeholder="At least <?= (int)max(8, (int)(get_config()['password_min_length'] ?? 10)) ?> characters" autocomplete="new-password">
          <div class="form-text" style="font-size:.72rem">The user sets up two-factor authentication on first sign-in.</div>
        </div>
        <div class="mb-3">
          <label class="form-label" style="font-size:.8rem">Role</label>
          <select id="user-modal-role" class="form-select form-select-sm">
            <option value="viewer">viewer — read-only dashboards, scripts and history</option>
            <option value="tech">tech — tools, script editing and view automations</option>
            <option value="admin">admin — full access</option>
          </select>
        </div>
        <div id="user-edit-options" class="d-none">
          <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="user-modal-disabled">
            <label class="form-check-label small" for="user-modal-disabled">Disable account (blocks sign-in and signs out all sessions)</label>
          </div>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="user-modal-reset2fa">
            <label class="form-check-label small" for="user-modal-reset2fa">Reset two-factor authentication (user must enrol again)</label>
          </div>
        </div>
      </div>
      <div class="modal-footer" style="border-top:1px solid #2d3139">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-sm btn-primary" onclick="USERS.save()">Save</button>
      </div>
    </div>
  </div>
</div>


<script>
const ADMIN_CONFIG = {
    defaultTab: <?= json_encode($defaultAdminTab) ?>,
    canLogs: <?= $canLogs ? 'true' : 'false' ?>,
    canUsers: <?= $canUsers ? 'true' : 'false' ?>,
    minPassword: <?= (int)max(8, (int)(get_config()['password_min_length'] ?? 10)) ?>,
};
// ════════════════════════════════════════════════════════════════════════════
// ADMIN — log viewer + system info + tab switching
// ════════════════════════════════════════════════════════════════════════════
const ADMIN = {

    // ── State ────────────────────────────────────────────────────────────────
    sources:       [],
    currentSource: 'ncc_app',
    lines:         500,
    level:         'all',
    search:        '',
    autoSecs:      0,
    activeTab:     'logs',
    _timer:        null,
    _searchTimer:  null,
    _sysInfo:      null,

    // ── Init ─────────────────────────────────────────────────────────────────
    async init() {
        const tabs = [];
        if (ADMIN_CONFIG.canLogs) tabs.push('logs');
        if (ADMIN_CONFIG.canUsers) tabs.push('users', 'roles');
        this._tabs = tabs;
        this._restore();

        if (!tabs.includes(this.activeTab)) this.activeTab = ADMIN_CONFIG.defaultTab;

        this._applyTab(this.activeTab, false);

        if (this.activeTab === 'users') {
            USERS.load();
        } else if (this.activeTab === 'roles') {
            ROLES.load();
        } else {
            await this.loadSources();
            this.loadSystemInfo();
            this.loadLogs();
        }
    },

    // ── Tab switching ─────────────────────────────────────────────────────────
    switchTab(tab) {
        if (this.activeTab === tab) return;
        this.activeTab = tab;
        this._applyTab(tab, true);
        this._save();

        if (tab === 'logs' && !this._sysInfo) {
            this.loadSources();
            this.loadSystemInfo();
            this.loadLogs();
        } else if (tab === 'users') {
            USERS.load();
        } else if (tab === 'roles') {
            ROLES.load();
        }
    },

    _applyTab(tab, updateUrl) {
        const tabs = this._tabs || [];
        for (const t of ['logs', 'users', 'roles']) {
            const btn   = document.getElementById('tab-btn-' + t);
            const panel = document.getElementById('admin-tab-' + t);
            const isActive = (t === tab);
            btn?.classList.toggle('active', isActive);
            panel?.classList.toggle('d-none', !isActive);
        }

        const subtitles = {
            logs:  'System overview and application log viewer',
            users: 'Manage NCC user accounts, roles, 2FA and sessions',
            roles: 'Choose which features each role can use',
        };
        const el = document.getElementById('admin-subtitle');
        if (el) el.textContent = subtitles[tab] || '';

        if (updateUrl) {
            const url = new URL(location.href);
            if (tab === ADMIN_CONFIG.defaultTab) url.searchParams.delete('tab');
            else                url.searchParams.set('tab', tab);
            history.replaceState(null, '', url.toString());
        }
    },

    // ── localStorage persist ─────────────────────────────────────────────────
    _save() {
        try {
            localStorage.setItem('ncc_admin_settings', JSON.stringify({
                source:    this.currentSource,
                lines:     this.lines,
                level:     this.level,
                autoSecs:  this.autoSecs,
                activeTab: this.activeTab,
            }));
        } catch(e) {}
    },

    _restore() {
        try {
            const s = JSON.parse(localStorage.getItem('ncc_admin_settings') || '{}');
            if (s.source)    this.currentSource = s.source;
            if (s.lines)     this.lines         = s.lines;
            if (s.level)     this.level         = s.level;
            if (s.autoSecs)  this.autoSecs      = s.autoSecs;
            if (s.activeTab) this.activeTab     = s.activeTab;

            // Apply to form elements
            const elLines = document.getElementById('log-lines');
            const elLevel = document.getElementById('log-level');
            const elAuto  = document.getElementById('log-auto');
            if (elLines) elLines.value = String(this.lines);
            if (elLevel) elLevel.value = this.level;
            if (elAuto)  elAuto.value  = String(this.autoSecs);
        } catch(e) {}
    },

    // ── Load log sources ─────────────────────────────────────────────────────
    async loadSources() {
        try {
            const data = await NCC.api('/api/admin.php?action=get_log_sources');
            this.sources = data.sources || [];

            const sel = document.getElementById('log-source');
            sel.innerHTML = '';
            for (const src of this.sources) {
                const opt = document.createElement('option');
                opt.value = src.id;
                opt.textContent = src.label + (src.exists ? '' : ' (not found)');
                if (!src.exists) opt.disabled = true;
                sel.appendChild(opt);
            }

            // Restore saved source or default to ncc_app
            const saved  = this.currentSource;
            const exists = this.sources.find(s => s.id === saved && s.exists);
            sel.value = exists ? saved : (this.sources.find(s => s.exists)?.id || 'ncc_app');
            this.currentSource = sel.value;

            this._updateClearButton();
        } catch(e) {
            NCC.toast('Failed to load log sources: ' + e.message, 'danger');
        }
    },

    // ── Load system info ─────────────────────────────────────────────────────
    async loadSystemInfo() {
        try {
            const d = await NCC.api('/api/admin.php?action=get_system_info');
            this._sysInfo = d;

            document.getElementById('si-php-ver').textContent    = 'PHP ' + d.php_version;
            document.getElementById('si-mem-limit').textContent  = 'Memory limit: ' + d.memory_limit;

            const avail = this.formatRam(d.ram_avail_kb);
            const total = this.formatRam(d.ram_total_kb);
            document.getElementById('si-ram-avail').textContent  = avail + ' avail';
            document.getElementById('si-ram-total').textContent  = 'Total: ' + total;

            document.getElementById('si-disk-free').textContent  = this.formatBytes(d.disk_free);
            document.getElementById('si-disk-total').textContent = 'Total: ' + this.formatBytes(d.disk_total);

            document.getElementById('si-log-size').textContent   = this.formatBytes(d.log_size);
            document.getElementById('si-log-path').textContent   = d.log_path;
        } catch(e) {
            // Non-fatal — leave cards showing dashes
        }
    },

    // ── Load + render logs ───────────────────────────────────────────────────
    async loadLogs() {
        const source = document.getElementById('log-source').value;
        const lines  = document.getElementById('log-lines').value;
        const level  = document.getElementById('log-level').value;
        const search = document.getElementById('log-search').value.trim();

        this.currentSource = source;
        this.lines  = parseInt(lines);
        this.level  = level;
        this.search = search;
        this._save();

        const display = document.getElementById('log-display');
        display.innerHTML = '<div class="log-empty"><i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…</div>';

        const badge = document.getElementById('log-count-badge');
        badge.classList.add('d-none');

        this._updateClearButton();

        try {
            const params = new URLSearchParams({ action: 'get_logs', source, lines, level, search });
            const data = await NCC.api('/api/admin.php?' + params.toString());

            if (!data.entries || data.entries.length === 0) {
                display.innerHTML = '<div class="log-empty"><i class="fa-solid fa-inbox me-2"></i>No log entries match the current filters.</div>';
                badge.textContent = '0';
                badge.className   = 'badge bg-secondary ms-2';
            } else {
                display.innerHTML = data.entries.map(e => this.renderEntry(e, data.source?.type)).join('');
                badge.textContent = data.filtered + (data.filtered !== data.total_lines
                    ? ' / ' + data.total_lines : '') + ' entries';
                badge.className = 'badge bg-secondary ms-2';
            }
        } catch(e) {
            display.innerHTML = '<div class="log-empty text-danger"><i class="fa-solid fa-triangle-exclamation me-2"></i>' +
                                 this._esc(e.message) + '</div>';
        }
    },

    // ── Render a single log entry ────────────────────────────────────────────
    renderEntry(e, sourceType) {
        const rowClass = 'log-entry log-entry-' + this.levelRowClass(e.level);

        if (sourceType === 'nginx_access') {
            const statusBadge = this._statusBadge(e.status);
            const methodBadge = '<span class="badge bg-secondary me-1" style="font-size:0.65rem">' +
                                  this._esc(e.method || '') + '</span>';
            const ipStr   = e.ip   ? '<span class="log-ip ms-2">'    + this._esc(e.ip)    + '</span>' : '';
            const byteStr = e.bytes != null
                ? '<span class="log-size-badge ms-1">(' + this.formatBytes(e.bytes) + ')</span>'
                : '';
            return `<div class="${rowClass}">` +
                   `<span class="log-ts">${this._esc(e.timestamp)}</span>` +
                   `${statusBadge}${methodBadge}` +
                   `<span class="log-msg">${this._esc(e.path || e.message)}</span>` +
                   `${ipStr}${byteStr}</div>`;
        }

        // NCC / nginx_error / phpfpm
        const lvlBadge = this.levelBadge(e.level);
        const catBadge = e.category
            ? '<span class="badge bg-dark border border-secondary me-1" style="font-size:0.65rem">' +
              this._esc(e.category) + '</span>'
            : '';
        return `<div class="${rowClass}">` +
               `<span class="log-ts">${this._esc(e.timestamp)}</span>` +
               `${lvlBadge}${catBadge}` +
               `<span class="log-msg">${this._esc(e.message)}</span></div>`;
    },

    // ── Badge helpers ─────────────────────────────────────────────────────────
    levelBadge(level) {
        const lvl = (level || 'INFO').toUpperCase();
        const cls = { ERROR:'bg-danger', WARN:'bg-warning text-dark', INFO:'bg-info text-dark', OK:'bg-success', DEBUG:'bg-secondary' }[lvl] || 'bg-secondary';
        return `<span class="badge ${cls} me-1" style="font-size:0.65rem;min-width:3.2rem;text-align:center">${this._esc(lvl)}</span>`;
    },

    _statusBadge(status) {
        const code = parseInt(status) || 0;
        let cls = 'bg-secondary';
        if (code >= 500)      cls = 'bg-danger';
        else if (code >= 400) cls = 'bg-warning text-dark';
        else if (code >= 300) cls = 'bg-info text-dark';
        else if (code >= 200) cls = 'bg-success';
        return `<span class="badge ${cls} me-1" style="font-size:0.65rem;min-width:2.8rem;text-align:center">${code}</span>`;
    },

    levelRowClass(level) {
        const lvl = (level || 'INFO').toUpperCase();
        if (lvl === 'ERROR') return 'error';
        if (lvl === 'WARN')  return 'warn';
        if (lvl === 'OK')    return 'ok';
        if (lvl === 'DEBUG') return 'debug';
        return 'info';
    },

    // ── Format helpers ────────────────────────────────────────────────────────
    formatBytes(n) {
        n = parseInt(n) || 0;
        if (n === 0)        return '0 B';
        if (n < 1024)       return n + ' B';
        if (n < 1048576)    return (n / 1024).toFixed(1) + ' KB';
        if (n < 1073741824) return (n / 1048576).toFixed(1) + ' MB';
        return (n / 1073741824).toFixed(2) + ' GB';
    },

    formatRam(kb) {
        kb = parseInt(kb) || 0;
        if (kb === 0)     return '—';
        if (kb < 1024)    return kb + ' KB';
        if (kb < 1048576) return (kb / 1024).toFixed(0) + ' MB';
        return (kb / 1048576).toFixed(1) + ' GB';
    },

    // ── Auto refresh ──────────────────────────────────────────────────────────
    setAutoRefresh(secs) {
        if (this._timer) { clearInterval(this._timer); this._timer = null; }
        this.autoSecs = secs;
        this._save();
        if (secs > 0) this._timer = setInterval(() => this.loadLogs(), secs * 1000);
    },

    // ── Clear NCC log ─────────────────────────────────────────────────────────
    async clearNccLog() {
        if (!confirm('Truncate the NCC app log? This cannot be undone.')) return;
        try {
            await NCC.api('/api/admin.php?action=clear_ncc_log', 'POST', {});
            NCC.toast('NCC app log cleared.', 'success');
            this.loadLogs();
            this.loadSystemInfo();
        } catch(e) {
            NCC.toast('Error: ' + e.message, 'danger');
        }
    },

    // ── Search (debounced) ────────────────────────────────────────────────────
    applySearch() {
        if (this._searchTimer) clearTimeout(this._searchTimer);
        this._searchTimer = setTimeout(() => this.loadLogs(), 400);
    },

    // ── Source changed ────────────────────────────────────────────────────────
    onSourceChange() {
        this._updateClearButton();
        this.loadLogs();
    },

    _updateClearButton() {
        const btn = document.getElementById('btn-clear-log');
        if (!btn) return;
        const src     = document.getElementById('log-source').value;
        const srcInfo = this.sources.find(s => s.id === src);
        btn.classList.toggle('d-none', !(srcInfo && srcInfo.clearable));
    },

    // ── HTML escape ──────────────────────────────────────────────────────────
    _esc(str) {
        if (!str && str !== 0) return '';
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    },
};

const USERS = {
    csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',
    async post(body) {
        const r = await fetch('/api/user.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrf }, body: JSON.stringify(body) });
        const d = await r.json().catch(() => ({}));
        if (!r.ok || d.error) throw new Error(d.error || 'Request failed.');
        return d;
    },
    async load() {
        const tb = document.getElementById('users-tbody');
        try {
            const r = await fetch('/api/user.php?action=list_users');
            const d = await r.json();
            if (!r.ok) { tb.innerHTML = `<tr><td colspan="7" class="text-danger text-center py-3">${this.esc(d.error||'Error')}</td></tr>`; return; }
            if (!d.users.length) { tb.innerHTML = '<tr><td colspan="7" class="text-muted text-center py-3">No users.</td></tr>'; return; }
            this.users = d.users;
            const roleBadge = { admin: 'primary', tech: 'info', viewer: 'secondary' };
            tb.innerHTML = d.users.map(u => `
                <tr>
                  <td>${this.esc(u.username)}</td>
                  <td><span class="badge bg-${roleBadge[u.role] || 'secondary'}">${this.esc(u.role)}</span></td>
                  <td>${u.totp_enabled ? '<span class="badge bg-success">On</span>' : '<span class="badge bg-warning text-dark">Setup on next sign-in</span>'}</td>
                  <td>${u.disabled ? '<span class="badge bg-danger">Disabled</span>' : '<span class="badge bg-success">Active</span>'}</td>
                  <td class="text-muted small">${this.esc(u.last_login_at || '—')}</td>
                  <td class="text-center"><span class="badge bg-${u.active_sessions ? 'info text-dark' : 'secondary'}">${u.active_sessions}</span></td>
                  <td class="text-end text-nowrap">
                    <button class="btn btn-sm btn-outline-secondary" title="Edit" onclick="USERS.openEditById(${Number(u.id)})"><i class="fa-solid fa-pen"></i></button>
                    <button class="btn btn-sm btn-outline-warning" title="Sign out sessions" onclick="USERS.revoke(${Number(u.id)}, ${this._js(u.username)})"><i class="fa-solid fa-arrow-right-from-bracket"></i></button>
                    <button class="btn btn-sm btn-outline-danger" title="Delete" onclick="USERS.del(${Number(u.id)}, ${this._js(u.username)})"><i class="fa-solid fa-trash"></i></button>
                  </td>
                </tr>`).join('');
        } catch(e) { tb.innerHTML = `<tr><td colspan="7" class="text-danger text-center py-3">${this.esc(e.message)}</td></tr>`; }
    },
    esc(s){ return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); },
    _js(v){ return this.esc(JSON.stringify(String(v ?? ''))); },
    openEditById(id){ const u = (this.users || []).find(x => Number(x.id) === Number(id)); if (u) this.openEdit(u); },
    _alert(msg){ const a=document.getElementById('user-modal-alert'); a.textContent=msg; a.classList.remove('d-none'); },
    openAdd(){
        document.getElementById('user-modal-title').textContent='Add User';
        document.getElementById('user-modal-id').value='';
        document.getElementById('user-modal-name').value='';
        document.getElementById('user-modal-name').disabled=false;
        document.getElementById('user-modal-pw').value='';
        document.getElementById('user-pw-hint').textContent='';
        document.getElementById('user-modal-role').value='viewer';
        document.getElementById('user-edit-options').classList.add('d-none');
        document.getElementById('user-modal-disabled').checked=false;
        document.getElementById('user-modal-reset2fa').checked=false;
        document.getElementById('user-modal-alert').classList.add('d-none');
        new bootstrap.Modal('#userModal').show();
    },
    openEdit(u){
        document.getElementById('user-modal-title').textContent='Edit User';
        document.getElementById('user-modal-id').value=u.id;
        document.getElementById('user-modal-name').value=u.username;
        document.getElementById('user-modal-name').disabled=true;
        document.getElementById('user-modal-pw').value='';
        document.getElementById('user-pw-hint').textContent='(leave blank to keep)';
        document.getElementById('user-modal-role').value=u.role;
        document.getElementById('user-edit-options').classList.remove('d-none');
        document.getElementById('user-modal-disabled').checked=!!u.disabled;
        document.getElementById('user-modal-reset2fa').checked=false;
        document.getElementById('user-modal-alert').classList.add('d-none');
        new bootstrap.Modal('#userModal').show();
    },
    async save(){
        const id=document.getElementById('user-modal-id').value;
        const username=document.getElementById('user-modal-name').value.trim();
        const password=document.getElementById('user-modal-pw').value;
        const role=document.getElementById('user-modal-role').value;
        const body=id
            ? {action:'admin_update_user', id:+id, role, password: password||null,
               disabled: document.getElementById('user-modal-disabled').checked ? 1 : 0,
               reset_2fa: document.getElementById('user-modal-reset2fa').checked}
            : {action:'admin_create_user', username, password, role};
        try {
            await this.post(body);
            bootstrap.Modal.getInstance(document.getElementById('userModal')).hide();
            this.load();
            if (ADMIN.activeTab === 'users') NCC.toast('User saved', 'success');
        } catch(e) { this._alert(e.message); }
    },
    async revoke(id, name){
        if(!confirm(`Sign out all sessions for "${name}"?`)) return;
        try { await this.post({action:'admin_revoke_sessions', id}); NCC.toast('Sessions signed out', 'success'); this.load(); }
        catch(e) { alert(e.message); }
    },
    async del(id, name){
        if(!confirm(`Delete user "${name}"? This cannot be undone.`)) return;
        try { await this.post({action:'admin_delete_user', id}); this.load(); }
        catch(e) { alert(e.message); }
    },
};

const ROLES = {
    csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',
    data: null,
    async load() {
        const box = document.getElementById('roles-matrix');
        try {
            const r = await fetch('/api/user.php?action=get_roles');
            const d = await r.json();
            if (!r.ok) throw new Error(d.error || 'Failed to load roles');
            this.data = d;
            this.render();
        } catch(e) { box.innerHTML = `<div class="text-danger small">${this.esc(e.message)}</div>`; }
    },
    render() {
        const box = document.getElementById('roles-matrix');
        const perms = this.data.permissions;
        const editable = ['tech', 'viewer'];
        let html = '<div class="table-responsive"><table class="table table-sm table-dark align-middle mb-3"><thead><tr><th>Permission</th><th class="text-center">Tech</th><th class="text-center">Viewer</th></tr></thead><tbody>';
        for (const [key, meta] of Object.entries(perms)) {
            const tech = this.data.matrix.tech.includes(key);
            const viewer = this.data.matrix.viewer.includes(key);
            html += `<tr>
                <td><div class="fw-semibold small">${this.esc(meta[0])}</div><div class="text-muted" style="font-size:.72rem">${this.esc(meta[1])}</div><div class="text-muted" style="font-size:.68rem;font-family:monospace">${this.esc(key)}</div></td>
                <td class="text-center"><input class="form-check-input role-perm" data-role="tech" value="${this.esc(key)}" type="checkbox" ${tech?'checked':''}></td>
                <td class="text-center"><input class="form-check-input role-perm" data-role="viewer" value="${this.esc(key)}" type="checkbox" ${viewer?'checked':''}></td>
            </tr>`;
        }
        html += '</tbody></table></div>';
        html += `<button class="btn btn-sm btn-primary" onclick="ROLES.save('tech')"><i class="fa-solid fa-floppy-disk me-1"></i>Save Tech permissions</button>
                 <button class="btn btn-sm btn-primary ms-2" onclick="ROLES.save('viewer')"><i class="fa-solid fa-floppy-disk me-1"></i>Save Viewer permissions</button>`;
        box.innerHTML = html;
    },
    esc(s){ return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); },
    async save(role) {
        const permissions = [...document.querySelectorAll(`.role-perm[data-role="${role}"]:checked`)].map(el => el.value);
        try {
            const r = await fetch('/api/user.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrf },
                body: JSON.stringify({ action: 'update_role_permissions', role, permissions }),
            });
            const d = await r.json();
            if (!r.ok || d.error) throw new Error(d.error || 'Save failed');
            this.data.matrix[role] = permissions;
            NCC.toast(`${role} permissions saved`, 'success');
        } catch(e) { alert(e.message); }
    },
};

document.addEventListener('DOMContentLoaded', () => ADMIN.init());
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
