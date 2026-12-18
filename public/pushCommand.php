<?php
/**
 * Command Pusher — main UI
 *
 * Subnet-based SSH scanning tool: expands CIDRs, pings every host, optionally
 * port-scans, SSHes in with configured credentials, runs any command profile
 * (MikroTik RouterOS, Linux, or fully custom), and streams results live.
 *
 * Designed for both operational tasks (firmware version scraping, config push)
 * and security/recon work on your own public subnets.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_auth();
require_permission('tools.push');

$page_title = 'Command Pusher';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- ═══════════════════════════════════════════════════════════════════════════
     ROW 1 — Configuration cards (Subnets / Credentials / Profile)
═══════════════════════════════════════════════════════════════════════════ -->
<div class="row g-3 mb-3">

    <!-- ── Subnets / IP List ────────────────────────────────────────────────── -->
    <div class="col-xl-4">
        <div class="ncc-card h-100">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-network-wired me-2"></i>Targets</span>
                <div class="d-flex align-items-center gap-2">
                    <div class="btn-group btn-group-sm" role="group" aria-label="Target mode">
                        <button type="button" id="cp-mode-btn-subnets" class="btn btn-primary"
                                onclick="CP.switchTargetMode('subnets')" title="Use saved subnets">Subnets</button>
                        <button type="button" id="cp-mode-btn-iplist" class="btn btn-outline-secondary"
                                onclick="CP.switchTargetMode('iplist')" title="Paste a list of IPs">IP List</button>
                    </div>
                    <button id="cp-add-subnet-btn" class="btn btn-sm btn-success" onclick="CP.toggleAddSubnet(true)" title="Add subnet">
                        <i class="fa-solid fa-plus"></i>
                    </button>
                </div>
            </div>
            <div class="ncc-card-body">
                <!-- Subnets mode content -->
                <div id="cp-subnets-content">
                    <div id="cp-subnets-list" class="mb-2">
                        <p class="text-muted small mb-0">Loading…</p>
                    </div>
                    <!-- Add-subnet inline form -->
                    <div id="cp-add-subnet-form" class="d-none">
                        <div class="row g-1 mt-1">
                            <div class="col">
                                <input type="text" id="cp-new-cidr" class="form-control form-control-sm"
                                       placeholder="192.168.0.0/24"
                                       onkeydown="if(event.key==='Enter') CP.addSubnet()">
                            </div>
                            <div class="col">
                                <input type="text" id="cp-new-subnet-label" class="form-control form-control-sm"
                                       placeholder="Label (optional)"
                                       onkeydown="if(event.key==='Enter') CP.addSubnet()">
                            </div>
                        </div>
                        <div class="d-flex gap-1 mt-1">
                            <button class="btn btn-sm btn-success flex-grow-1" onclick="CP.addSubnet()">
                                <i class="fa-solid fa-plus me-1"></i>Add
                            </button>
                            <button class="btn btn-sm btn-outline-secondary" onclick="CP.toggleAddSubnet(false)">
                                Cancel
                            </button>
                        </div>
                    </div>
                </div>
                <!-- IP List mode content -->
                <div id="cp-iplist-area" class="d-none">
                    <p class="text-muted small mb-1">
                        Paste IP addresses — one per line or comma-separated. CIDRs accepted.
                    </p>
                    <textarea id="cp-ip-list"
                              class="form-control form-control-sm font-monospace"
                              rows="6"
                              placeholder="192.168.1.1&#10;192.168.1.2, 192.168.1.3&#10;10.0.0.0/24"
                              oninput="CP.updateIpCount()"></textarea>
                    <div class="form-text mt-1">
                        <i class="fa-solid fa-circle-info opacity-50 me-1"></i>
                        Mix IPs, CIDRs, and comma or newline separators freely.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Credentials ─────────────────────────────────────────────────────── -->
    <div class="col-xl-4">
        <div class="ncc-card h-100">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-key me-2"></i>Credentials</span>
                <button class="btn btn-sm btn-success" onclick="CP.toggleAddCred(true)" title="Add credential">
                    <i class="fa-solid fa-plus"></i>
                </button>
            </div>
            <div class="ncc-card-body">
                <p class="text-muted small mb-2">Check to include in scan (tried in order):</p>
                <div id="cp-creds-list">
                    <p class="text-muted small mb-0">Loading…</p>
                </div>
                <!-- Add-credential inline form -->
                <div id="cp-add-cred-form" class="d-none mt-2 border-top pt-2">
                    <div class="row g-1">
                        <div class="col-12">
                            <input type="text" id="cp-new-cred-label" class="form-control form-control-sm"
                                   placeholder="Label (e.g. admin-default)">
                        </div>
                        <div class="col">
                            <input type="text" id="cp-new-cred-user" class="form-control form-control-sm"
                                   placeholder="Username" value="admin">
                        </div>
                        <div class="col">
                            <input type="password" id="cp-new-cred-pass" class="form-control form-control-sm"
                                   placeholder="Password"
                                   onkeydown="if(event.key==='Enter') CP.addCredential()">
                        </div>
                        <div class="col-3">
                            <input type="number" id="cp-new-cred-port" class="form-control form-control-sm"
                                   placeholder="Port" value="22" min="1" max="65535">
                        </div>
                    </div>
                    <div class="d-flex gap-1 mt-1">
                        <button class="btn btn-sm btn-success flex-grow-1" onclick="CP.addCredential()">
                            <i class="fa-solid fa-plus me-1"></i>Save
                        </button>
                        <button class="btn btn-sm btn-outline-secondary" onclick="CP.toggleAddCred(false)">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Command Profile ─────────────────────────────────────────────────── -->
    <div class="col-xl-4">
        <div class="ncc-card h-100">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-code me-2"></i>Command Profile</span>
                <button class="btn btn-sm btn-success" title="Save new custom profile"
                        data-bs-toggle="modal" data-bs-target="#addProfileModal">
                    <i class="fa-solid fa-plus"></i>
                </button>
            </div>
            <div class="ncc-card-body">
                <select id="cp-profile-select" class="form-select form-select-sm mb-2"
                        onchange="CP.onProfileChange()">
                    <option value="">— select a profile —</option>
                </select>
                <!-- Commands preview for selected built-in/saved profile -->
                <div id="cp-profile-cmds-preview" class="d-none">
                    <p class="text-muted small mb-1">Commands that will run:</p>
                    <ul id="cp-profile-cmds-list" class="list-unstyled mb-0 small"></ul>
                </div>
                <!-- Ad-hoc command textarea -->
                <div id="cp-adhoc-area" class="d-none">
                    <p class="text-muted small mb-1">
                        Enter commands — one per line. Output shown as raw text per host.
                    </p>
                    <textarea id="cp-adhoc-commands" class="form-control form-control-sm font-monospace"
                              rows="5" placeholder="/system identity print&#10;/system resource print"></textarea>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     ROW 2 — Options bar + Run button
═══════════════════════════════════════════════════════════════════════════ -->
<div class="ncc-card mb-3">
    <div class="ncc-card-body py-2">

        <!-- Main options row -->
        <div class="row g-2 align-items-center flex-wrap mb-2">

            <div class="col-auto">
                <label class="form-label mb-0 small text-muted">Concurrency</label>
                <input type="number" id="cp-concurrency" class="form-control form-control-sm"
                       value="25" min="1" max="200" style="width:75px"
                       onchange="CP.saveSettings()">
            </div>

            <div class="col-auto">
                <label class="form-label mb-0 small text-muted">Timeout (s)</label>
                <input type="number" id="cp-timeout" class="form-control form-control-sm"
                       value="5" min="1" max="60" style="width:70px">
            </div>

            <div class="col-auto">
                <div class="form-check form-switch mb-0 mt-1">
                    <input class="form-check-input" type="checkbox" id="cp-port-scan"
                           onchange="CP.onPortScanToggle()">
                    <label class="form-check-label small" for="cp-port-scan">Port Scan</label>
                </div>
            </div>

            <div class="col-auto">
                <div class="form-check form-switch mb-0 mt-1">
                    <input class="form-check-input" type="checkbox" id="cp-force-ssh">
                    <label class="form-check-label small" for="cp-force-ssh">Force SSH (skip ping req.)</label>
                </div>
            </div>

            <!-- Port list (shown when port scan enabled) -->
            <div class="col-auto d-none" id="cp-ports-config">
                <label class="form-label mb-0 small text-muted">Ports</label>
                <input type="text" id="cp-scan-ports" class="form-control form-control-sm"
                       value="22,23,80,443,8080,8291,2000,8728" style="width:240px">
            </div>

            <!-- Spacer -->
            <div class="col"></div>

            <!-- Scan presets -->
            <div class="col-auto d-flex align-items-center gap-1">
                <small class="text-muted me-1">Preset:</small>
                <button class="btn btn-sm btn-outline-secondary" data-preset="quick"
                        onclick="CP.applyPreset('quick')"
                        title="Quick: 75 workers, 2s timeout, Ping+TCP">Quick</button>
                <button class="btn btn-sm btn-outline-secondary" data-preset="balanced"
                        onclick="CP.applyPreset('balanced')"
                        title="Balanced: 25 workers, 5s timeout, Ping+TCP">Balanced</button>
                <button class="btn btn-sm btn-outline-secondary" data-preset="deep"
                        onclick="CP.applyPreset('deep')"
                        title="Deep: 10 workers, 10s timeout, Ping+TCP">Deep</button>
            </div>

            <div class="col-auto d-flex align-items-center gap-2">
                <small class="text-muted" id="cp-ip-count">0 IPs</small>
                <button id="cp-run-btn" class="btn btn-success btn-sm px-3" onclick="CP.runScan()">
                    <i class="fa-solid fa-play me-1"></i>Run Scan
                </button>
                <button id="cp-stop-btn" class="btn btn-danger btn-sm px-3 d-none" onclick="CP.stopScan()">
                    <i class="fa-solid fa-stop me-1"></i>Stop
                </button>
            </div>

        </div>

        <!-- Discovery options row -->
        <div class="row g-2 align-items-center flex-wrap border-top pt-2">

            <div class="col-auto">
                <label class="form-label mb-0 small text-muted">Discovery</label>
                <select id="cp-discovery-mode" class="form-select form-select-sm"
                        style="width:190px" onchange="CP.saveSettings()">
                    <option value="ping_tcp">Ping + TCP fallback</option>
                    <option value="ping_only">Ping only (ICMP)</option>
                    <option value="tcp_only">TCP only (no ICMP)</option>
                </select>
            </div>

            <div class="col-auto">
                <label class="form-label mb-0 small text-muted">Discovery Ports</label>
                <input type="text" id="cp-discovery-ports" class="form-control form-control-sm"
                       value="22,80,443,8291,23" style="width:170px"
                       title="Ports probed for TCP host discovery when ICMP is blocked">
            </div>

            <div class="col-auto">
                <small class="text-muted">
                    <i class="fa-solid fa-circle-info me-1 opacity-50"></i>
                    TCP fallback: <code>ECONNREFUSED</code> = host alive (port closed).
                    Host alive via TCP is shown as <span class="badge bg-warning text-dark" style="font-size:0.65rem">TCP</span> in results.
                </small>
            </div>

        </div>

    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     ROW 3 — Progress panel (hidden until scan starts)
═══════════════════════════════════════════════════════════════════════════ -->
<div id="cp-progress-panel" class="ncc-card mb-3 d-none">
    <div class="ncc-card-body py-2">
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
            <span class="small fw-semibold" id="cp-progress-text">Scanning…</span>
            <div class="d-flex gap-3 small flex-wrap">
                <span title="Alive via ICMP ping">
                    <i class="fa-solid fa-circle text-success"></i>
                    ICMP: <strong id="cp-stat-icmp">0</strong>
                </span>
                <span title="Alive via TCP probe (ICMP blocked)">
                    <i class="fa-solid fa-plug text-warning"></i>
                    TCP: <strong id="cp-stat-tcp">0</strong>
                </span>
                <span title="SSH authenticated successfully">
                    <i class="fa-solid fa-unlock text-info"></i>
                    Auth OK: <strong id="cp-stat-ssh-ok">0</strong>
                </span>
                <span title="SSH reachable but auth failed">
                    <i class="fa-solid fa-lock-open text-warning"></i>
                    Auth Fail: <strong id="cp-stat-ssh-fail">0</strong>
                </span>
                <span title="No response (ping + TCP timed out)">
                    <i class="fa-solid fa-circle-xmark text-danger"></i>
                    Dead: <strong id="cp-stat-dead">0</strong>
                </span>
                <span title="Scan completed">
                    <i class="fa-solid fa-check-circle text-muted"></i>
                    Done: <strong id="cp-stat-done">0</strong> / <strong id="cp-stat-total">0</strong>
                </span>
            </div>
        </div>
        <div class="progress" style="height:8px">
            <div id="cp-progress-bar"
                 class="progress-bar progress-bar-striped progress-bar-animated bg-success"
                 style="width:0%"></div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     ROW 4 — Results card (column toggles + table)
═══════════════════════════════════════════════════════════════════════════ -->
<div class="ncc-card mb-3">
    <div class="ncc-card-header">
        <span>
            <i class="fa-solid fa-table-list me-2"></i>Results
            <span id="cp-results-count" class="badge bg-secondary ms-1">0</span>
        </span>
        <div class="d-flex gap-2">
            <button class="btn btn-sm btn-outline-secondary" onclick="CP.clearResults()" title="Clear results">
                <i class="fa-solid fa-trash"></i>
            </button>
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                    <i class="fa-solid fa-download me-1"></i>Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="#" onclick="event.preventDefault();CP.exportCSV()">
                        <i class="fa-solid fa-file-csv me-2"></i>Export CSV
                    </a></li>
                    <li><a class="dropdown-item" href="#" onclick="event.preventDefault();CP.exportJSON()">
                        <i class="fa-solid fa-file-code me-2"></i>Export JSON
                    </a></li>
                </ul>
            </div>
            <button class="btn btn-sm btn-outline-secondary" type="button"
                    data-bs-toggle="collapse" data-bs-target="#cp-col-toggles"
                    title="Toggle columns">
                <i class="fa-solid fa-sliders me-1"></i>Columns
            </button>
        </div>
    </div>

    <!-- Column visibility toggles (collapsible) -->
    <div class="collapse" id="cp-col-toggles">
        <div class="p-3 border-bottom" id="cp-col-toggle-btns">
            <!-- Rendered by CP.renderColToggles() -->
        </div>
    </div>

    <!-- Filter bar -->
    <div class="px-3 py-2 border-bottom d-flex align-items-center gap-1 flex-wrap" id="cp-filter-bar">
        <small class="text-muted me-1">Filter:</small>
        <button class="btn btn-xs btn-sm btn-primary"            data-filter="all"       onclick="CP.applyFilter('all')">All</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="alive"     onclick="CP.applyFilter('alive')">Any Alive</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="icmp"      onclick="CP.applyFilter('icmp')">ICMP Alive</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="tcp"       onclick="CP.applyFilter('tcp')">TCP Alive</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="dead"      onclick="CP.applyFilter('dead')">Dead</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="auth_ok"   onclick="CP.applyFilter('auth_ok')">Auth OK</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="auth_fail" onclick="CP.applyFilter('auth_fail')">Auth Fail</button>
        <span class="text-muted mx-1">|</span>
        <small class="text-muted me-1">Port:</small>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="port:22"   onclick="CP.applyFilter('port:22')">:22</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="port:23"   onclick="CP.applyFilter('port:23')">:23</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="port:80"   onclick="CP.applyFilter('port:80')">:80</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="port:443"  onclick="CP.applyFilter('port:443')">:443</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="port:8080" onclick="CP.applyFilter('port:8080')">:8080</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="port:8291" onclick="CP.applyFilter('port:8291')">:8291</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="port:2000" onclick="CP.applyFilter('port:2000')">:2000</button>
        <button class="btn btn-xs btn-sm btn-outline-secondary" data-filter="port:8728" onclick="CP.applyFilter('port:8728')">:8728</button>
    </div>

    <!-- Results table -->
    <div class="table-responsive">
        <table id="cp-results-table" class="table table-hover table-sm mb-0 align-middle">
            <thead id="cp-results-thead"></thead>
            <tbody id="cp-results-tbody">
                <tr id="cp-no-results-row">
                    <td colspan="30" class="text-center text-muted py-5">
                        <i class="fa-solid fa-satellite-dish fa-2x mb-2 d-block opacity-25"></i>
                        No results yet — configure subnets &amp; credentials, then run a scan.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     ROW 5 — Detail panel (shown when a result row is clicked)
═══════════════════════════════════════════════════════════════════════════ -->
<div id="cp-detail-panel" class="ncc-card mb-3 d-none">
    <div class="ncc-card-header">
        <span>
            <i class="fa-solid fa-terminal me-2"></i>
            Raw Output —
            <code id="cp-detail-ip" class="text-info ms-1"></code>
        </span>
        <button class="btn btn-sm btn-outline-secondary" onclick="CP.hideDetail()">
            <i class="fa-solid fa-times"></i>
        </button>
    </div>
    <div class="ncc-card-body">
        <div id="cp-detail-meta" class="row g-2 mb-3 small"></div>
        <div id="cp-detail-outputs" class="row g-3"></div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     Modal — Add Custom Profile
═══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="addProfileModal" tabindex="-1" aria-labelledby="addProfileModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addProfileModalLabel">
                    <i class="fa-solid fa-code me-2"></i>Save Custom Profile
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small text-muted">Profile Name</label>
                    <input type="text" id="cp-modal-profile-name" class="form-control form-control-sm"
                           placeholder="e.g. MikroTik Version Check">
                </div>
                <div class="mb-3">
                    <label class="form-label small text-muted">
                        Commands
                        <span class="text-muted fw-normal">— one per line. Format: <code>key::command</code> or just the command (key auto-generated).</span>
                    </label>
                    <textarea id="cp-modal-profile-cmds" class="form-control form-control-sm font-monospace"
                              rows="8"
                              placeholder="identity::/system identity print&#10;resource::/system resource print&#10;/ip address print"></textarea>
                    <div class="form-text">
                        Example: <code>version::/system resource print</code> uses key "version" for the output.
                        Parser is set to "raw" for all custom commands.
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success btn-sm" onclick="CP.saveProfile()">
                    <i class="fa-solid fa-save me-1"></i>Save Profile
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const CP = {

    // ── State ────────────────────────────────────────────────────────────────
    subnets:         [],
    credentials:     [],
    profiles:        [],
    selectedCredIds: new Set(),
    currentProfile:  null,   // {id, label, commands, builtin, ...}
    results:         {},     // ip → full result object
    scanning:        false,
    scanEs:          null,
    activeFilter:    'all',
    targetMode:      'subnets',  // 'subnets' | 'iplist'
    stats:           { total: 0, done: 0, icmp: 0, tcp: 0, ssh_ok: 0, ssh_fail: 0, dead: 0 },

    // ── Column definitions ───────────────────────────────────────────────────
    COLS: [
        { key: 'ip',          label: 'IP Address',   always: true,  def: true  },
        { key: 'ping',        label: 'Ping',         always: false, def: true  },
        { key: 'alive_via',   label: 'Via',          always: false, def: true,  group: 'Discovery' },
        { key: 'latency',     label: 'ms',           always: false, def: true  },
        { key: 'ssh',         label: 'SSH',          always: false, def: true  },
        { key: 'banner',      label: 'SSH Banner',   always: false, def: false, group: 'Security' },
        { key: 'identity',    label: 'Identity',     always: false, def: true  },
        { key: 'version',     label: 'Version',      always: false, def: true  },
        { key: 'model',       label: 'Model',        always: false, def: true  },
        { key: 'serial',      label: 'Serial',       always: false, def: false },
        { key: 'platform',    label: 'Platform',     always: false, def: false },
        { key: 'uptime',      label: 'Uptime',       always: false, def: false },
        { key: 'cpu_load',    label: 'CPU %',        always: false, def: false },
        { key: 'free_memory', label: 'Memory',       always: false, def: false },
        { key: 'current_fw',  label: 'FW Current',   always: false, def: false },
        { key: 'upgrade_fw',  label: 'FW Upgrade',   always: false, def: false },
        { key: 'hostname',    label: 'Hostname',     always: false, def: false },
        { key: 'os_info',     label: 'OS Info',      always: false, def: false },
        { key: 'p22',         label: ':22 SSH',      always: false, def: false, group: 'Ports' },
        { key: 'p23',         label: ':23 Telnet',   always: false, def: false, group: 'Ports' },
        { key: 'p80',         label: ':80 HTTP',     always: false, def: false, group: 'Ports' },
        { key: 'p443',        label: ':443 HTTPS',   always: false, def: false, group: 'Ports' },
        { key: 'p8080',       label: ':8080',        always: false, def: false, group: 'Ports' },
        { key: 'p8291',       label: ':8291 Winbox', always: false, def: false, group: 'Ports' },
        { key: 'p2000',       label: ':2000 BW-Test',always: false, def: false, group: 'Ports' },
        { key: 'p8728',       label: ':8728 API',    always: false, def: false, group: 'Ports' },
        { key: 'actions',     label: '',             always: true,  def: true  },
    ],
    colVis: {},
    LS: 'ncc_cp',

    // ── Init ─────────────────────────────────────────────────────────────────
    async init() {
        this.loadSettings();
        this.renderColToggles();
        this.renderTableHeader();
        // Apply restored target mode (DOM is ready at this point)
        this.switchTargetMode(this.targetMode, true);
        await Promise.all([
            this.loadSubnets(),
            this.loadCredentials(),
            this.loadProfiles(),
        ]);
        this.updateIpCount();
    },

    // ── Settings (localStorage) ──────────────────────────────────────────────
    loadSettings() {
        try {
            const s = JSON.parse(localStorage.getItem(this.LS + '_settings') || '{}');
            this.colVis = s.cols || {};
            for (const col of this.COLS) {
                if (!(col.key in this.colVis)) {
                    this.colVis[col.key] = !!(col.always || col.def);
                }
            }
            if (s.concurrency) {
                const el = document.getElementById('cp-concurrency');
                if (el) el.value = s.concurrency;
            }
            if (s.discovery_mode) {
                const el = document.getElementById('cp-discovery-mode');
                if (el) el.value = s.discovery_mode;
            }
            if (s.discovery_ports) {
                const el = document.getElementById('cp-discovery-ports');
                if (el) el.value = s.discovery_ports;
            }
            if (s.target_mode === 'iplist') {
                // defer until DOM is ready — switchTargetMode is called after init
                this.targetMode = 'iplist';
            }
        } catch(e) {
            for (const col of this.COLS) this.colVis[col.key] = !!(col.always || col.def);
        }
    },

    saveSettings() {
        const conc = parseInt(document.getElementById('cp-concurrency')?.value || '25');
        localStorage.setItem(this.LS + '_settings', JSON.stringify({
            cols:             this.colVis,
            concurrency:      conc,
            discovery_mode:   document.getElementById('cp-discovery-mode')?.value  || 'ping_tcp',
            discovery_ports:  document.getElementById('cp-discovery-ports')?.value || '22,80,443,8291,23',
            target_mode:      this.targetMode,
        }));
    },

    // ── Subnets ──────────────────────────────────────────────────────────────
    async loadSubnets() {
        try {
            const data = await NCC.api('/api/push.php?action=list_subnets');
            this.subnets = data.subnets || [];
            this.renderSubnets();
            this.updateIpCount();
        } catch(e) {
            NCC.toast('Failed to load subnets: ' + e.message, 'error');
        }
    },

    renderSubnets() {
        const el = document.getElementById('cp-subnets-list');
        if (!el) return;
        if (!this.subnets.length) {
            el.innerHTML = '<p class="text-muted small mb-0">No subnets saved. Add one above.</p>';
            return;
        }
        el.innerHTML = this.subnets.map(s => `
            <div class="d-flex align-items-center gap-2 mb-1" id="cp-subnet-${s.id}">
                <div class="form-check form-switch mb-0 flex-grow-1">
                    <input class="form-check-input" type="checkbox" id="cp-sn-${s.id}"
                           ${s.enabled ? 'checked' : ''}
                           onchange="CP.toggleSubnet(${s.id}, this.checked)">
                    <label class="form-check-label small" for="cp-sn-${s.id}">
                        <code class="text-info">${this.escape(s.cidr)}</code>
                        ${s.label !== s.cidr ? `<span class="text-muted ms-1">${this.escape(s.label)}</span>` : ''}
                        <span class="text-muted ms-1">(${this.cidrCount(s.cidr).toLocaleString()} IPs)</span>
                    </label>
                </div>
                <button class="btn btn-xs btn-outline-danger p-0 px-1" style="line-height:1.4"
                        onclick="CP.deleteSubnet(${s.id})" title="Remove subnet">
                    <i class="fa-solid fa-times"></i>
                </button>
            </div>`
        ).join('');
    },

    toggleAddSubnet(show) {
        document.getElementById('cp-add-subnet-form').classList.toggle('d-none', !show);
        if (show) document.getElementById('cp-new-cidr').focus();
    },

    async addSubnet() {
        const cidr  = document.getElementById('cp-new-cidr').value.trim();
        const label = document.getElementById('cp-new-subnet-label').value.trim();
        if (!cidr) { NCC.toast('Enter a CIDR or IP address', 'warn'); return; }
        try {
            const data = await NCC.api('/api/push.php?action=add_subnet', 'POST', { cidr, label });
            this.subnets.push({ id: data.id, label: data.label, cidr: data.cidr, enabled: true });
            this.renderSubnets();
            this.updateIpCount();
            document.getElementById('cp-new-cidr').value          = '';
            document.getElementById('cp-new-subnet-label').value  = '';
            this.toggleAddSubnet(false);
            NCC.toast('Subnet added', 'success');
        } catch(e) {
            NCC.toast(e.message, 'error');
        }
    },

    async toggleSubnet(id, enabled) {
        try {
            await NCC.api('/api/push.php?action=toggle_subnet', 'POST', { id, enabled: enabled ? 1 : 0 });
            const s = this.subnets.find(x => x.id === id);
            if (s) s.enabled = enabled;
            this.updateIpCount();
        } catch(e) {
            NCC.toast('Failed to update subnet: ' + e.message, 'error');
        }
    },

    async deleteSubnet(id) {
        if (!confirm('Remove this subnet?')) return;
        try {
            await NCC.api('/api/push.php?action=delete_subnet', 'POST', { id });
            this.subnets = this.subnets.filter(s => s.id !== id);
            this.renderSubnets();
            this.updateIpCount();
            NCC.toast('Subnet removed', 'success');
        } catch(e) {
            NCC.toast(e.message, 'error');
        }
    },

    cidrCount(cidr) {
        if (!cidr.includes('/')) return 1;
        const prefix = parseInt(cidr.split('/')[1]);
        if (isNaN(prefix) || prefix < 0 || prefix > 32) return 0;
        return Math.pow(2, 32 - prefix);
    },

    updateIpCount() {
        let total = 0;
        if (this.targetMode === 'iplist') {
            const raw = document.getElementById('cp-ip-list')?.value || '';
            const entries = raw.split(/[\n,]/).map(s => s.trim()).filter(s => s.length > 0);
            total = entries.reduce((sum, ip) => sum + this.cidrCount(ip), 0);
        } else {
            for (const s of this.subnets) {
                if (s.enabled) total += this.cidrCount(s.cidr);
            }
        }
        const el = document.getElementById('cp-ip-count');
        if (!el) return;
        if (total === 0) {
            el.textContent = '0 IPs';
            el.className   = 'text-muted';
        } else if (total > 10000) {
            el.textContent = total.toLocaleString() + ' IPs (large scan)';
            el.className   = 'text-warning';
        } else {
            el.textContent = total.toLocaleString() + ' IPs in scope';
            el.className   = 'text-muted';
        }
    },

    // ── Target mode toggle ────────────────────────────────────────────────────
    switchTargetMode(mode, skipSave) {
        this.targetMode = mode;
        const isSubnets = mode === 'subnets';

        // Show/hide content areas
        document.getElementById('cp-subnets-content')?.classList.toggle('d-none', !isSubnets);
        document.getElementById('cp-iplist-area')?.classList.toggle('d-none', isSubnets);
        document.getElementById('cp-add-subnet-btn')?.classList.toggle('d-none', !isSubnets);

        // If switching away from subnets, also hide the add form
        if (!isSubnets) {
            document.getElementById('cp-add-subnet-form')?.classList.add('d-none');
        }

        // Update toggle button states
        const btnSubnets = document.getElementById('cp-mode-btn-subnets');
        const btnIplist  = document.getElementById('cp-mode-btn-iplist');
        if (btnSubnets) {
            btnSubnets.classList.toggle('btn-primary',          isSubnets);
            btnSubnets.classList.toggle('btn-outline-secondary', !isSubnets);
        }
        if (btnIplist) {
            btnIplist.classList.toggle('btn-primary',           !isSubnets);
            btnIplist.classList.toggle('btn-outline-secondary',  isSubnets);
        }

        if (!skipSave) this.saveSettings();
        this.updateIpCount();
    },

    // ── Credentials ──────────────────────────────────────────────────────────
    async loadCredentials() {
        try {
            const data = await NCC.api('/api/push.php?action=list_credentials');
            this.credentials = data.credentials || [];
            this.renderCredentials();
        } catch(e) {
            NCC.toast('Failed to load credentials: ' + e.message, 'error');
        }
    },

    renderCredentials() {
        const el = document.getElementById('cp-creds-list');
        if (!el) return;
        if (!this.credentials.length) {
            el.innerHTML = '<p class="text-muted small mb-0">No credentials saved. Add one below.</p>';
            return;
        }
        el.innerHTML = this.credentials.map(c => `
            <div class="d-flex align-items-center gap-2 mb-1" id="cp-cred-${c.id}">
                <div class="form-check mb-0 flex-grow-1">
                    <input class="form-check-input" type="checkbox" id="cp-cr-${c.id}"
                           ${this.selectedCredIds.has(c.id) ? 'checked' : ''}
                           onchange="CP.toggleCredSelection(${c.id}, this.checked)">
                    <label class="form-check-label small" for="cp-cr-${c.id}">
                        <strong>${this.escape(c.label)}</strong>
                        <span class="text-muted ms-1">${this.escape(c.username)}@port ${c.ssh_port}</span>
                    </label>
                </div>
                <button class="btn btn-xs btn-outline-danger p-0 px-1" style="line-height:1.4"
                        onclick="CP.deleteCredential(${c.id})" title="Remove">
                    <i class="fa-solid fa-times"></i>
                </button>
            </div>`
        ).join('');
    },

    toggleAddCred(show) {
        document.getElementById('cp-add-cred-form').classList.toggle('d-none', !show);
        if (show) document.getElementById('cp-new-cred-label').focus();
    },

    async addCredential() {
        const label    = document.getElementById('cp-new-cred-label').value.trim();
        const username = document.getElementById('cp-new-cred-user').value.trim();
        const password = document.getElementById('cp-new-cred-pass').value;
        const ssh_port = parseInt(document.getElementById('cp-new-cred-port').value) || 22;
        if (!username) { NCC.toast('Username is required', 'warn'); return; }
        try {
            const data = await NCC.api('/api/push.php?action=add_credential', 'POST',
                { label, username, password, ssh_port });
            const cred = { id: data.id, label: data.label, username: data.username, ssh_port: data.ssh_port };
            this.credentials.push(cred);
            this.selectedCredIds.add(data.id);
            this.renderCredentials();
            document.getElementById('cp-new-cred-label').value = '';
            document.getElementById('cp-new-cred-user').value  = 'admin';
            document.getElementById('cp-new-cred-pass').value  = '';
            document.getElementById('cp-new-cred-port').value  = '22';
            this.toggleAddCred(false);
            NCC.toast('Credential saved', 'success');
        } catch(e) {
            NCC.toast(e.message, 'error');
        }
    },

    async deleteCredential(id) {
        if (!confirm('Remove this credential?')) return;
        try {
            await NCC.api('/api/push.php?action=delete_credential', 'POST', { id });
            this.credentials = this.credentials.filter(c => c.id !== id);
            this.selectedCredIds.delete(id);
            this.renderCredentials();
            NCC.toast('Credential removed', 'success');
        } catch(e) {
            NCC.toast(e.message, 'error');
        }
    },

    toggleCredSelection(id, checked) {
        if (checked) this.selectedCredIds.add(id);
        else         this.selectedCredIds.delete(id);
    },

    // ── Profiles ─────────────────────────────────────────────────────────────
    async loadProfiles() {
        try {
            const data = await NCC.api('/api/push.php?action=list_profiles');
            this.profiles = data.profiles || [];
            this.renderProfileSelect();
        } catch(e) {
            NCC.toast('Failed to load profiles: ' + e.message, 'error');
        }
    },

    renderProfileSelect() {
        const sel = document.getElementById('cp-profile-select');
        if (!sel) return;
        const val = sel.value;
        sel.innerHTML = '<option value="">— select a profile —</option>';

        const builtins = this.profiles.filter(p => p.builtin);
        const customs  = this.profiles.filter(p => !p.builtin);

        if (builtins.length) {
            const og = document.createElement('optgroup');
            og.label = 'Built-in';
            builtins.forEach(p => {
                const o = document.createElement('option');
                o.value       = p.id;
                o.textContent = p.label;
                og.appendChild(o);
            });
            sel.appendChild(og);
        }
        if (customs.length) {
            const og = document.createElement('optgroup');
            og.label = 'Saved Custom';
            customs.forEach(p => {
                const o = document.createElement('option');
                o.value       = p.id;
                o.textContent = p.label;
                og.appendChild(o);
            });
            sel.appendChild(og);
        }
        // Ad-hoc option always last
        const adhoc = document.createElement('option');
        adhoc.value       = '__adhoc__';
        adhoc.textContent = '✎  Enter commands manually…';
        sel.appendChild(adhoc);

        if (val) sel.value = val;
    },

    onProfileChange() {
        const sel = document.getElementById('cp-profile-select');
        const id  = sel.value;

        const preview = document.getElementById('cp-profile-cmds-preview');
        const adhoc   = document.getElementById('cp-adhoc-area');

        preview.classList.add('d-none');
        adhoc.classList.add('d-none');
        this.currentProfile = null;

        if (!id) return;

        if (id === '__adhoc__') {
            adhoc.classList.remove('d-none');
            return;
        }

        const profile = this.profiles.find(p => String(p.id) === id);
        if (!profile) return;
        this.currentProfile = profile;

        const list = document.getElementById('cp-profile-cmds-list');
        if (list) {
            list.innerHTML = (profile.commands || []).map(c =>
                `<li><code class="text-warning">${this.escape(c.command)}</code>
                     <span class="text-muted ms-1">→ ${this.escape(c.label)}</span></li>`
            ).join('');
        }
        if (profile.id === 'mikrotik') {
            // Auto-enable routerboard-related columns
            ['identity','version','model','serial','current_fw','upgrade_fw'].forEach(k => {
                if (!this.colVis[k]) this.toggleColumn(k, true);
            });
        }
        if (profile.id === 'linux') {
            ['hostname','os_info'].forEach(k => {
                if (!this.colVis[k]) this.toggleColumn(k, true);
            });
        }
        preview.classList.remove('d-none');
    },

    async saveProfile() {
        const name = document.getElementById('cp-modal-profile-name').value.trim();
        const raw  = document.getElementById('cp-modal-profile-cmds').value.trim();
        if (!name) { NCC.toast('Profile name required', 'warn'); return; }
        if (!raw)  { NCC.toast('At least one command required', 'warn'); return; }

        const commands = raw.split('\n').filter(l => l.trim()).map((line, i) => {
            line = line.trim();
            const sep = line.indexOf('::');
            if (sep > 0) {
                const key = line.slice(0, sep).trim().replace(/\s+/g, '_').toLowerCase();
                return { key, command: line.slice(sep + 2).trim(), label: key, parser: 'raw' };
            }
            return { key: 'cmd_' + (i + 1), command: line, label: 'Command ' + (i + 1), parser: 'raw' };
        });

        try {
            const data = await NCC.api('/api/push.php?action=add_profile', 'POST', { label: name, commands });
            this.profiles.push({ id: data.id, label: data.label, commands: data.commands, builtin: false });
            this.renderProfileSelect();
            document.getElementById('cp-modal-profile-name').value = '';
            document.getElementById('cp-modal-profile-cmds').value = '';
            bootstrap.Modal.getInstance(document.getElementById('addProfileModal'))?.hide();
            NCC.toast('Profile saved', 'success');
        } catch(e) {
            NCC.toast(e.message, 'error');
        }
    },

    // ── Port scan toggle ─────────────────────────────────────────────────────
    onPortScanToggle() {
        const on = document.getElementById('cp-port-scan').checked;
        document.getElementById('cp-ports-config').classList.toggle('d-none', !on);
        // Auto-show port columns when port scan is enabled
        if (on) {
            ['p22','p23','p80','p443','p8291'].forEach(k => {
                if (!this.colVis[k]) this.toggleColumn(k, true);
            });
        }
    },

    // ── Scan ─────────────────────────────────────────────────────────────────
    async runScan() {
        if (this.scanning) return;

        // Validate config — build CIDR list from whichever mode is active
        let cidrs = [];
        if (this.targetMode === 'iplist') {
            const raw = document.getElementById('cp-ip-list')?.value || '';
            cidrs = raw.split(/[\n,]/).map(s => s.trim()).filter(s => s.length > 0);
            if (!cidrs.length) {
                NCC.toast('Enter at least one IP address in the IP List', 'warn'); return;
            }
        } else {
            const enabledSubnets = this.subnets.filter(s => s.enabled);
            if (!enabledSubnets.length) {
                NCC.toast('Enable at least one subnet to scan', 'warn'); return;
            }
            cidrs = enabledSubnets.map(s => s.cidr);
        }

        // Credentials are optional — no credentials = ping/port-scan only, no SSH
        if (!this.selectedCredIds.size && !document.getElementById('cp-port-scan').checked) {
            // No creds + no port scan = ping-only, which is still useful but warn the user
            if (!confirm('No credentials selected and port scan is off.\nThis will be a ping-sweep only. Continue?')) return;
        }

        // Gather commands from selected profile or ad-hoc input
        let commands = [];
        const profileId = document.getElementById('cp-profile-select').value;
        if (profileId === '__adhoc__') {
            const raw = document.getElementById('cp-adhoc-commands').value.trim();
            if (!raw) { NCC.toast('Enter at least one command', 'warn'); return; }
            commands = raw.split('\n').filter(l => l.trim()).map((line, i) => {
                line = line.trim();
                const sep = line.indexOf('::');
                if (sep > 0) {
                    const key = line.slice(0, sep).trim().replace(/\s+/g, '_').toLowerCase();
                    return { key, command: line.slice(sep + 2).trim(), label: key, parser: 'raw' };
                }
                return { key: 'cmd_' + (i + 1), command: line, label: 'Command ' + (i + 1), parser: 'raw' };
            });
        } else if (this.currentProfile) {
            commands = this.currentProfile.commands || [];
        }
        // If no profile/commands: just ping + optional port scan

        // Options
        const portScan       = document.getElementById('cp-port-scan').checked;
        const forceSsh       = document.getElementById('cp-force-ssh').checked;
        const timeout        = parseInt(document.getElementById('cp-timeout').value) || 5;
        const scanPorts      = portScan
            ? (document.getElementById('cp-scan-ports').value || '22,23,80,443,8080,8291,2000,8728')
                .split(',').map(p => parseInt(p.trim())).filter(p => p > 0)
            : [];
        const discoveryMode  = document.getElementById('cp-discovery-mode')?.value  || 'ping_tcp';
        const discoveryPorts = (document.getElementById('cp-discovery-ports')?.value || '22,80,443,8291,23')
            .split(',').map(p => parseInt(p.trim())).filter(p => p > 0);

        const concurrency = parseInt(document.getElementById('cp-concurrency').value) || 25;

        const payload = {
            cidrs,
            credential_ids: [...this.selectedCredIds],
            commands,
            options: {
                port_scan:        portScan,
                ports:            scanPorts,
                force_ssh:        forceSsh,
                timeout,
                discovery_mode:   discoveryMode,
                discovery_ports:  discoveryPorts,
            },
            concurrency,
        };

        try {
            const prep = await NCC.api('/api/push.php?action=prepare_scan', 'POST', payload);
            NCC.toast(`Scanning ${prep.ip_count.toLocaleString()} IPs…`, 'info');
        } catch(e) {
            NCC.toast('Prepare failed: ' + e.message, 'error');
            return;
        }

        // Reset stats & progress
        this.stats        = { total: 0, done: 0, icmp: 0, tcp: 0, ssh_ok: 0, ssh_fail: 0, dead: 0 };
        this.activeFilter = 'all';
        this.results = {};
        this.clearResultsUI();
        this.scanning = true;
        document.getElementById('cp-run-btn').classList.add('d-none');
        document.getElementById('cp-stop-btn').classList.remove('d-none');
        document.getElementById('cp-progress-panel').classList.remove('d-none');
        document.getElementById('cp-progress-bar').style.width = '0%';

        // Open SSE stream
        this.scanEs = new EventSource('/api/push_scan.php');

        this.scanEs.onmessage = (e) => {
            try {
                const data = JSON.parse(e.data);
                this.handleSseEvent(data);
            } catch(err) { /* ignore malformed */ }
        };

        this.scanEs.onerror = () => {
            if (this.scanning) {
                NCC.toast('Scan stream ended', 'info');
                this.finalizeScan();
            }
        };
    },

    stopScan() {
        if (this.scanEs) {
            this.scanEs.close();
            this.scanEs = null;
        }
        this.finalizeScan();
        NCC.toast('Scan stopped', 'warn');
    },

    handleSseEvent(data) {
        switch (data.type) {
            case 'start':
                this.stats.total = data.total;
                document.getElementById('cp-stat-total').textContent = data.total;
                document.getElementById('cp-progress-text').textContent =
                    `Scanning ${data.total.toLocaleString()} IPs (concurrency: ${data.concurrency})…`;
                break;

            case 'result':
                this.addResult(data);
                break;

            case 'done':
                this.finalizeScan();
                break;

            case 'error':
                NCC.toast('Scan error: ' + data.message, 'error');
                this.finalizeScan();
                break;
        }
    },

    addResult(r) {
        const ip     = r.ip;
        this.results[ip] = r;
        this.stats.done++;

        const ping   = r.ping || {};
        const ssh    = r.ssh  || {};
        const method = ping.alive_method || 'none';

        if (method === 'icmp')             this.stats.icmp++;
        else if (method.startsWith('tcp')) this.stats.tcp++;
        else                               this.stats.dead++;

        if (ssh.auth)                this.stats.ssh_ok++;
        else if (ping.alive && ssh.connected) this.stats.ssh_fail++;

        // Update stats display
        document.getElementById('cp-stat-done').textContent     = this.stats.done;
        document.getElementById('cp-stat-icmp').textContent     = this.stats.icmp;
        document.getElementById('cp-stat-tcp').textContent      = this.stats.tcp;
        document.getElementById('cp-stat-ssh-ok').textContent   = this.stats.ssh_ok;
        document.getElementById('cp-stat-ssh-fail').textContent = this.stats.ssh_fail;
        document.getElementById('cp-stat-dead').textContent     = this.stats.dead;

        // Progress bar
        if (this.stats.total > 0) {
            const pct = Math.round((this.stats.done / this.stats.total) * 100);
            document.getElementById('cp-progress-bar').style.width = pct + '%';
        }

        // Results count badge
        const count = Object.keys(this.results).length;
        document.getElementById('cp-results-count').textContent = count;

        // Hide empty state row
        document.getElementById('cp-no-results-row')?.remove();

        // Build row and apply active filter
        const tbody = document.getElementById('cp-results-tbody');
        if (!tbody) return;

        const rowId  = 'cp-row-' + ip.replace(/\./g, '_');
        const exist  = document.getElementById(rowId);
        const newRow = this.buildRow(r);

        if (!this.matchesFilter(r, this.activeFilter)) newRow.style.display = 'none';

        if (exist) exist.replaceWith(newRow);
        else       tbody.appendChild(newRow);
    },

    finalizeScan() {
        if (this.scanEs) {
            this.scanEs.close();
            this.scanEs = null;
        }
        this.scanning = false;
        document.getElementById('cp-run-btn').classList.remove('d-none');
        document.getElementById('cp-stop-btn').classList.add('d-none');
        document.getElementById('cp-progress-bar').classList.remove('progress-bar-animated');
        const alive = this.stats.icmp + this.stats.tcp;
        document.getElementById('cp-progress-text').textContent =
            `Scan complete — ${this.stats.done.toLocaleString()} hosts (${alive} alive, ${this.stats.ssh_ok} auth OK).`;
    },

    // ── Filter & presets ─────────────────────────────────────────────────────
    applyFilter(type) {
        this.activeFilter = type;
        // Update filter button active states
        document.querySelectorAll('[data-filter]').forEach(btn => {
            const active = btn.dataset.filter === type;
            btn.classList.toggle('btn-primary',          active);
            btn.classList.toggle('btn-outline-secondary', !active);
        });
        // Show/hide existing result rows
        for (const [ip, r] of Object.entries(this.results)) {
            const row = document.getElementById('cp-row-' + ip.replace(/\./g, '_'));
            if (row) row.style.display = this.matchesFilter(r, type) ? '' : 'none';
        }
    },

    matchesFilter(r, type) {
        const ping   = r.ping || {};
        const ssh    = r.ssh  || {};
        const method = ping.alive_method || 'none';
        switch (type) {
            case 'alive':     return ping.alive === true;
            case 'icmp':      return method === 'icmp';
            case 'tcp':       return method.startsWith('tcp:');
            case 'dead':      return !ping.alive;
            case 'auth_ok':   return ssh.auth === true;
            case 'auth_fail': return ping.alive && ssh.connected && !ssh.auth;
            default: {
                if (type.startsWith('port:')) {
                    const port = type.slice(5);
                    const s = (r.ports || {})[port];
                    return s === 'open' || s === 'filtered' || s === true; // true = backwards compat
                }
                return true; // 'all'
            }
        }
    },

    applyPreset(type) {
        const presets = {
            quick:    { concurrency: 75, timeout: 2,  discovery_mode: 'ping_tcp' },
            balanced: { concurrency: 25, timeout: 5,  discovery_mode: 'ping_tcp' },
            deep:     { concurrency: 10, timeout: 10, discovery_mode: 'ping_tcp' },
        };
        const p = presets[type];
        if (!p) return;
        const conc = document.getElementById('cp-concurrency');
        const tout = document.getElementById('cp-timeout');
        const mode = document.getElementById('cp-discovery-mode');
        if (conc) conc.value = p.concurrency;
        if (tout) tout.value = p.timeout;
        if (mode) mode.value = p.discovery_mode;
        this.saveSettings();
        // Update button active state
        document.querySelectorAll('[data-preset]').forEach(btn => {
            const active = btn.dataset.preset === type;
            btn.classList.toggle('btn-info',             active);
            btn.classList.toggle('btn-outline-secondary', !active);
        });
    },

    // ── Results table ────────────────────────────────────────────────────────
    buildRow(r) {
        const ip     = r.ip;
        const ping   = r.ping  || {};
        const ssh    = r.ssh   || {};
        const data   = r.data  || {};
        const ports  = r.ports || {};
        const method = ping.alive_method || 'none';

        const pingBadge = ping.alive
            ? '<span class="badge bg-success px-1">↑</span>'
            : '<span class="badge bg-danger px-1">↓</span>';

        // alive_via badge: how was the host discovered?
        let viaBadge = '<span class="text-muted small">—</span>';
        if (method === 'icmp') {
            viaBadge = '<span class="badge bg-success px-1" title="Alive via ICMP ping">ICMP</span>';
        } else if (method.startsWith('tcp:')) {
            const parts  = method.split(':'); // tcp:{port}:{state}
            const port   = parts[1] || '?';
            const state  = parts[2] || '';
            const cls    = state === 'open' ? 'bg-info' : 'bg-warning text-dark';
            const suffix = state === 'open' ? '↑' : '↓';
            viaBadge = `<span class="badge ${cls} px-1" title="Alive via TCP:${port} (${state})">TCP:${port}${suffix}</span>`;
        }

        const sshBadge = ssh.auth
            ? '<span class="badge bg-success px-1"><i class="fa-solid fa-unlock fa-xs"></i></span>'
            : ssh.connected
                ? '<span class="badge bg-warning px-1 text-dark"><i class="fa-solid fa-lock-open fa-xs"></i></span>'
                : '<span class="badge bg-secondary px-1"><i class="fa-solid fa-minus fa-xs"></i></span>';

        // Port badge: open=green, closed=yellow (host alive, port not listening), filtered=gray
        const portBadge = (port) => {
            const state = ports[port];
            if (state === undefined || state === null) return '<span class="text-muted">—</span>';
            if (state === 'open'     || state === true)  return '<span class="badge bg-success px-1">open</span>';
            if (state === 'closed')                      return '<span class="badge bg-warning text-dark px-1" title="Port closed (host alive)">cld</span>';
            if (state === 'filtered')                    return '<span class="badge bg-secondary px-1 opacity-50" title="Filtered (timeout)">flt</span>';
            return '<span class="text-muted">—</span>';
        };

        const tr = document.createElement('tr');
        tr.id            = 'cp-row-' + ip.replace(/\./g, '_');
        tr.style.cursor  = 'pointer';
        tr.title         = 'Click to view raw output';
        tr.onclick       = () => this.showDetail(ip);

        if (!ping.alive)         tr.classList.add('text-muted');
        else if (ssh.auth)       tr.style.borderLeft = '3px solid #28a745';
        else if (ssh.connected)  tr.style.borderLeft = '3px solid #ffc107';
        else if (ping.alive)     tr.style.borderLeft = '3px solid #6c757d';

        const cell = (key, html) => {
            const show = this.colVis[key] || this.COLS.find(c=>c.key===key)?.always;
            return `<td class="col-${key}" style="${show ? '' : 'display:none'}" data-ip="${ip}">${html}</td>`;
        };

        const upgrade = data.upgrade_fw && data.current_fw && data.upgrade_fw !== data.current_fw
            ? `<span class="badge bg-warning text-dark ms-1" title="Upgrade available">${this.escape(data.upgrade_fw)}</span>`
            : '';

        tr.innerHTML = [
            cell('ip',          `<code class="text-info small">${this.escape(ip)}</code>`),
            cell('ping',        pingBadge),
            cell('alive_via',   viaBadge),
            cell('latency',     ping.latency_ms != null ? `<small>${this.escape(String(ping.latency_ms))}ms</small>` : ''),
            cell('ssh',         sshBadge),
            cell('banner',      ssh.banner ? `<code class="small text-muted">${this.escape(ssh.banner.substring(0,40))}</code>` : ''),
            cell('identity',    this.escape(data.identity || '')),
            cell('version',     this.escape(data.version  || '')),
            cell('model',       this.escape(data.model    || data.rb_model || '')),
            cell('serial',      this.escape(data.serial   || '')),
            cell('platform',    this.escape(data.platform || '')),
            cell('uptime',      this.escape(data.uptime   || '')),
            cell('cpu_load',    data.cpu_load    ? this.escape(String(data.cpu_load)) + '%' : ''),
            cell('free_memory', this.escape(data.free_memory || '')),
            cell('current_fw',  this.escape(data.current_fw || '') + upgrade),
            cell('upgrade_fw',  data.upgrade_fw ? `<span class="badge bg-warning text-dark">${this.escape(data.upgrade_fw)}</span>` : ''),
            cell('hostname',    this.escape(data.hostname || '')),
            cell('os_info',     `<small class="text-muted">${this.escape((data.os_info||'').substring(0,50))}</small>`),
            cell('p22',   portBadge('22')),
            cell('p23',   portBadge('23')),
            cell('p80',   portBadge('80')),
            cell('p443',  portBadge('443')),
            cell('p8080', portBadge('8080')),
            cell('p8291', portBadge('8291')),
            cell('p2000', portBadge('2000')),
            cell('p8728', portBadge('8728')),
            cell('actions',
                `<button class="btn btn-sm btn-outline-info py-0 px-1"
                         onclick="event.stopPropagation();CP.showDetail(${this.js(ip)})"
                         title="View raw output">
                     <i class="fa-solid fa-eye fa-xs"></i>
                 </button>`),
        ].join('');

        return tr;
    },

    // ── Detail panel ─────────────────────────────────────────────────────────
    showDetail(ip) {
        const r = this.results[ip];
        if (!r) return;

        document.getElementById('cp-detail-ip').textContent = ip;

        // Meta info row
        const ping  = r.ping  || {};
        const ssh   = r.ssh   || {};
        const data  = r.data  || {};
        const ports = r.ports || {};

        const meta = document.getElementById('cp-detail-meta');
        meta.innerHTML = `
            <div class="col-auto">
                <span class="text-muted">Discovery:</span>
                ${ping.alive
                    ? `<span class="text-success ms-1">alive</span>
                       <span class="badge bg-secondary ms-1">${this.escape(ping.alive_method || 'unknown')}</span>
                       <span class="text-muted ms-1">${ping.latency_ms != null ? this.escape(String(ping.latency_ms)) + 'ms' : ''}</span>`
                    : '<span class="text-danger ms-1">unreachable</span>'}
            </div>
            <div class="col-auto">
                <span class="text-muted">SSH:</span>
                ${ssh.auth
                    ? '<span class="text-success ms-1">authenticated</span>'
                    : ssh.connected
                        ? '<span class="text-warning ms-1">connected / auth failed</span>'
                        : '<span class="text-secondary ms-1">not connected</span>'}
            </div>
            ${ssh.banner ? `<div class="col-auto"><span class="text-muted">Banner:</span> <code class="ms-1">${this.escape(ssh.banner)}</code></div>` : ''}
            ${r.error    ? `<div class="col-12"><span class="badge bg-danger me-1">Error</span><small class="text-muted">${this.escape(r.error)}</small></div>` : ''}
            ${Object.keys(ports).length ? `<div class="col-12"><span class="text-muted">Port scan:</span>
                ${Object.entries(ports).map(([p, state]) => {
                    const s = (state === true) ? 'open' : (state === false) ? 'closed' : (state || 'unknown');
                    const cls = s === 'open' ? 'bg-success' : s === 'closed' ? 'bg-warning text-dark' : 'bg-secondary opacity-50';
                    return `<span class="badge ${cls} ms-1" title="${this.escape(s)}">${this.escape(p)}/${this.escape(s)}</span>`;
                }).join('')}
            </div>` : ''}
        `;

        // Raw output blocks
        const outputs = document.getElementById('cp-detail-outputs');
        const raw = r.raw_output || {};
        const cmds = this.currentProfile?.commands || [];

        if (!Object.keys(raw).length) {
            outputs.innerHTML = '<div class="col-12"><p class="text-muted small mb-0">No command output captured.</p></div>';
        } else {
            outputs.innerHTML = Object.entries(raw).map(([key, val]) => {
                const cmd = cmds.find(c => c.key === key);
                const lbl = cmd ? cmd.label : key;
                return `
                    <div class="col-md-6">
                        <p class="text-muted small mb-1 fw-semibold">${this.escape(lbl)}</p>
                        <pre class="bg-dark border rounded p-2 small mb-0" style="max-height:200px;overflow-y:auto;white-space:pre-wrap">${this.escape(val || '(no output)')}</pre>
                    </div>`;
            }).join('');
        }

        // Structured data summary
        if (Object.keys(data).length) {
            const kvRows = Object.entries(data).map(([k,v]) =>
                `<tr><td class="text-muted small pe-3">${this.escape(k)}</td><td class="small">${this.escape(String(v))}</td></tr>`
            ).join('');
            outputs.innerHTML += `
                <div class="col-12 mt-2">
                    <p class="text-muted small mb-1 fw-semibold">Parsed Data</p>
                    <table class="table table-sm table-borderless mb-0"><tbody>${kvRows}</tbody></table>
                </div>`;
        }

        document.getElementById('cp-detail-panel').classList.remove('d-none');
        document.getElementById('cp-detail-panel').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    },

    hideDetail() {
        document.getElementById('cp-detail-panel').classList.add('d-none');
    },

    clearResultsUI() {
        const tbody = document.getElementById('cp-results-tbody');
        if (tbody) {
            tbody.innerHTML = `
                <tr id="cp-no-results-row">
                    <td colspan="30" class="text-center text-muted py-5">
                        <i class="fa-solid fa-satellite-dish fa-2x mb-2 d-block opacity-25"></i>
                        No results yet — configure subnets &amp; credentials, then run a scan.
                    </td>
                </tr>`;
        }
        document.getElementById('cp-results-count').textContent = '0';
        this.hideDetail();
    },

    clearResults() {
        this.results = {};
        this.stats   = { total: 0, done: 0, icmp: 0, tcp: 0, ssh_ok: 0, ssh_fail: 0, dead: 0 };
        this.activeFilter = 'all';
        this.clearResultsUI();
        ['cp-stat-done','cp-stat-icmp','cp-stat-tcp','cp-stat-ssh-ok','cp-stat-ssh-fail','cp-stat-dead','cp-stat-total']
            .forEach(id => { const el = document.getElementById(id); if (el) el.textContent = '0'; });
        document.getElementById('cp-progress-panel').classList.add('d-none');
        // Reset filter buttons
        document.querySelectorAll('[data-filter]').forEach(btn => {
            btn.classList.toggle('btn-primary',          btn.dataset.filter === 'all');
            btn.classList.toggle('btn-outline-secondary', btn.dataset.filter !== 'all');
        });
    },

    // ── Column visibility ────────────────────────────────────────────────────
    renderColToggles() {
        const container = document.getElementById('cp-col-toggle-btns');
        if (!container) return;

        const groups = {};
        for (const col of this.COLS) {
            if (col.always) continue;
            const g = col.group || 'General';
            if (!groups[g]) groups[g] = [];
            groups[g].push(col);
        }

        container.innerHTML = Object.entries(groups).map(([grp, cols]) => `
            <div class="mb-2">
                <small class="text-muted text-uppercase fw-semibold me-2" style="font-size:0.7rem">${this.escape(grp)}</small>
                ${cols.map(col => `
                    <button class="btn btn-xs btn-sm me-1 mb-1 ${this.colVis[col.key] ? 'btn-primary' : 'btn-outline-secondary'}"
                            data-col="${col.key}"
                            style="font-size:0.75rem;padding:1px 8px"
                            onclick="CP.toggleColumn('${col.key}')">
                        ${this.escape(col.label)}
                    </button>`
                ).join('')}
            </div>`
        ).join('');
    },

    renderTableHeader() {
        const thead = document.getElementById('cp-results-thead');
        if (!thead) return;
        thead.innerHTML = '<tr>' + this.COLS.map(col => {
            const show = this.colVis[col.key] || col.always;
            return `<th class="col-${col.key} small fw-semibold text-muted"
                        style="${show ? '' : 'display:none'};white-space:nowrap">
                        ${this.escape(col.label)}
                    </th>`;
        }).join('') + '</tr>';
    },

    toggleColumn(key, forceOn) {
        if (forceOn !== undefined) {
            this.colVis[key] = forceOn;
        } else {
            this.colVis[key] = !this.colVis[key];
        }
        this.saveSettings();
        const show = this.colVis[key];

        document.querySelectorAll(`.col-${key}`).forEach(el => {
            el.style.display = show ? '' : 'none';
        });

        const btn = document.querySelector(`[data-col="${key}"]`);
        if (btn) {
            btn.classList.toggle('btn-primary',          show);
            btn.classList.toggle('btn-outline-secondary', !show);
        }
    },

    // ── Export ───────────────────────────────────────────────────────────────
    exportCSV() {
        const rows = Object.values(this.results).filter(r => this.matchesFilter(r, this.activeFilter));
        if (!rows.length) { NCC.toast('No results to export', 'warn'); return; }

        const headers = [
            'IP','Ping','Via','Latency(ms)','SSH Auth','SSH Banner',
            'Identity','Version','Model','Serial','Platform',
            'Uptime','CPU%','Memory','FW Current','FW Upgrade',
            'Hostname','OS Info',
            'Port 22','Port 23','Port 80','Port 443','Port 8080','Port 8291','Port 2000','Port 8728',
            'Error',
        ];

        const portVal = (ports, port) => {
            const s = ports[port];
            if (s === undefined || s === null) return '';
            if (s === true)  return 'open';   // backwards compat
            if (s === false) return 'closed';
            return s; // 'open', 'closed', 'filtered'
        };

        const csvRows = rows.map(r => {
            const d = r.data || {}; const p = r.ping || {}; const s = r.ssh || {}; const ports = r.ports || {};
            return [
                r.ip,
                p.alive ? 'alive' : 'dead',
                p.alive_method || 'none',
                p.latency_ms ?? '',
                s.auth ? 'ok' : (s.connected ? 'auth_fail' : 'no_conn'),
                s.banner || '',
                d.identity || '', d.version || '', d.model || d.rb_model || '',
                d.serial || '', d.platform || '', d.uptime || '',
                d.cpu_load || '', d.free_memory || '',
                d.current_fw || '', d.upgrade_fw || '',
                d.hostname || '', d.os_info || '',
                portVal(ports,'22'), portVal(ports,'23'), portVal(ports,'80'), portVal(ports,'443'),
                portVal(ports,'8080'), portVal(ports,'8291'), portVal(ports,'2000'), portVal(ports,'8728'),
                r.error || '',
            ];
        });

        const escape = v => `"${String(v ?? '').replace(/"/g, '""')}"`;
        const csv = [headers, ...csvRows].map(row => row.map(escape).join(',')).join('\n');

        const ts     = new Date().toISOString().slice(0, 19).replace(/[T:]/g, '-');
        const filter = this.activeFilter === 'all' ? '' : `_${this.activeFilter}`;
        const a      = document.createElement('a');
        a.href     = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
        a.download = `ncc_scan_${ts}${filter}.csv`;
        a.click();
        URL.revokeObjectURL(a.href);
        NCC.toast(`CSV exported (${rows.length} row${rows.length !== 1 ? 's' : ''})`, 'success');
    },

    exportJSON() {
        const rows = Object.values(this.results).filter(r => this.matchesFilter(r, this.activeFilter));
        if (!rows.length) { NCC.toast('No results to export', 'warn'); return; }
        const ts     = new Date().toISOString().slice(0, 19).replace(/[T:]/g, '-');
        const filter = this.activeFilter === 'all' ? '' : `_${this.activeFilter}`;
        const a      = document.createElement('a');
        a.href     = URL.createObjectURL(new Blob([JSON.stringify(rows, null, 2)], { type: 'application/json' }));
        a.download = `ncc_scan_${ts}${filter}.json`;
        a.click();
        URL.revokeObjectURL(a.href);
        NCC.toast(`JSON exported (${rows.length} row${rows.length !== 1 ? 's' : ''})`, 'success');
    },

    // ── Utils ────────────────────────────────────────────────────────────────
    escape(str) {
        if (str == null) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    },
    js(v) { return this.escape(JSON.stringify(String(v ?? ''))); },
};

document.addEventListener('DOMContentLoaded', () => CP.init());
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
