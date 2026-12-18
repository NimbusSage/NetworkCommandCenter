<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_auth();
require_permission('tools.dashboard');

$page_title = 'Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" integrity="sha384-NrKB+u6Ts6AtkIhwPixiKTzgSKNblyhlk0Sohlgar9UHUBzai/sgnNNWWd291xqt" crossorigin="anonymous"></script>

<!-- ======== System Resources ======== -->
<div class="d-flex align-items-center justify-content-between mb-3">
    <h6 class="mb-0" style="color:#8b949e;text-transform:uppercase;letter-spacing:.05em;font-size:.75rem;">
        <i class="fa-solid fa-server me-1"></i> Server Resources
    </h6>
    <div class="d-flex align-items-center gap-2">
        <span style="font-size:.7rem;color:#6c757d">Refresh:</span>
        <div class="btn-group btn-group-sm" id="dash-interval-picker">
            <button type="button" class="btn" data-secs="5"  onclick="DB.setRefreshInterval(5)">5s</button>
            <button type="button" class="btn" data-secs="10" onclick="DB.setRefreshInterval(10)">10s</button>
            <button type="button" class="btn" data-secs="30" onclick="DB.setRefreshInterval(30)">30s</button>
            <button type="button" class="btn" data-secs="60" onclick="DB.setRefreshInterval(60)">1m</button>
        </div>
        <span id="dash-updated" style="font-size:.72rem;color:#6c757d;min-width:110px;text-align:right">Loading…</span>
    </div>
</div>

<div class="row g-3 mb-4" id="sys-row">
    <!-- CPU -->
    <div class="col-sm-6 col-xl-3">
        <div class="ncc-card h-100">
            <div class="ncc-card-body">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span style="font-size:.8rem;color:#8b949e"><i class="fa-solid fa-microchip me-1"></i>CPU Load</span>
                    <span id="sys-cpu-pct" style="font-size:1.4rem;font-weight:700">—</span>
                </div>
                <div class="progress mb-1" style="height:6px;background:#2d3139">
                    <div id="sys-cpu-bar" class="progress-bar" style="width:0%"></div>
                </div>
                <div id="sys-cpu-sub" style="font-size:.72rem;color:#6c757d">load avg —</div>
            </div>
        </div>
    </div>
    <!-- RAM -->
    <div class="col-sm-6 col-xl-3">
        <div class="ncc-card h-100">
            <div class="ncc-card-body">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span style="font-size:.8rem;color:#8b949e"><i class="fa-solid fa-memory me-1"></i>Memory</span>
                    <span id="sys-mem-pct" style="font-size:1.4rem;font-weight:700">—</span>
                </div>
                <div class="progress mb-1" style="height:6px;background:#2d3139">
                    <div id="sys-mem-bar" class="progress-bar" style="width:0%"></div>
                </div>
                <div id="sys-mem-sub" style="font-size:.72rem;color:#6c757d">— GB used</div>
            </div>
        </div>
    </div>
    <!-- Disk -->
    <div class="col-sm-6 col-xl-3">
        <div class="ncc-card h-100">
            <div class="ncc-card-body">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span style="font-size:.8rem;color:#8b949e"><i class="fa-solid fa-hard-drive me-1"></i>Disk (/)</span>
                    <span id="sys-disk-pct" style="font-size:1.4rem;font-weight:700">—</span>
                </div>
                <div class="progress mb-1" style="height:6px;background:#2d3139">
                    <div id="sys-disk-bar" class="progress-bar" style="width:0%"></div>
                </div>
                <div id="sys-disk-sub" style="font-size:.72rem;color:#6c757d">— GB used</div>
            </div>
        </div>
    </div>
    <!-- Uptime -->
    <div class="col-sm-6 col-xl-3">
        <div class="ncc-card h-100">
            <div class="ncc-card-body d-flex flex-column justify-content-center text-center">
                <div style="font-size:2rem;color:#6f42c1"><i class="fa-solid fa-clock-rotate-left"></i></div>
                <div id="sys-uptime" style="font-size:1.3rem;font-weight:700;color:#c9d1d9" class="mt-2">—</div>
                <div style="font-size:.78rem;color:#6c757d">Server Uptime</div>
            </div>
        </div>
    </div>
</div>

<!-- ======== Tool Summary Cards ======== -->
<div class="d-flex align-items-center justify-content-between mb-3">
    <h6 class="mb-0" style="color:#8b949e;text-transform:uppercase;letter-spacing:.05em;font-size:.75rem;">
        <i class="fa-solid fa-toolbox me-1"></i> Tools
    </h6>
    <span style="font-size:.7rem;color:#6c757d">Click a card header to collapse</span>
</div>

<div class="row g-3 mb-4 align-items-start">
    <!-- BGP Peer Collector -->
    <div class="col-md-6 col-xl-3">
        <div class="ncc-card">
            <div class="ncc-card-header d-flex align-items-center justify-content-between"
                 role="button" data-bs-toggle="collapse" data-bs-target="#tool-bgp"
                 aria-expanded="true" aria-controls="tool-bgp" style="cursor:pointer"
                 onclick="DB.toggleCard('bgp',this)">
                <span><i class="fa-solid fa-network-wired me-2" style="color:#0d6efd"></i>BGP Peer Collector
                    <small id="bgp-badge" class="ms-2" style="font-size:.7rem;color:#8b949e"></small>
                </span>
                <div class="d-flex align-items-center gap-2">
                    <a href="/getBGPpeers.php" class="btn btn-sm" onclick="event.stopPropagation()"
                       style="font-size:.72rem;padding:2px 8px;background:#2d3139;color:#c9d1d9;border:none">Open <i class="fa-solid fa-arrow-right ms-1"></i></a>
                    <i class="fa-solid fa-chevron-up" id="bgp-chevron" style="font-size:.7rem;color:#6c757d;transition:transform .2s"></i>
                </div>
            </div>
            <div class="collapse show" id="tool-bgp">
                <div class="ncc-card-body">
                    <div class="row g-2 text-center">
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="bgp-routers">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Routers (enabled)</div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="bgp-creds">—</div>
                            <div style="font-size:.72rem;color:#6c757d">SSH Credentials</div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="bgp-filters">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Peer Filters</div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="bgp-logs">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Collection Runs</div>
                        </div>
                    </div>
                    <hr style="border-color:#2d3139;margin:.75rem 0">
                    <div style="font-size:.75rem;color:#6c757d">
                        Last collection: <span id="bgp-last" style="color:#c9d1d9">—</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Command Pusher -->
    <div class="col-md-6 col-xl-3">
        <div class="ncc-card">
            <div class="ncc-card-header d-flex align-items-center justify-content-between"
                 role="button" data-bs-toggle="collapse" data-bs-target="#tool-cp"
                 aria-expanded="true" aria-controls="tool-cp" style="cursor:pointer"
                 onclick="DB.toggleCard('cp',this)">
                <span><i class="fa-solid fa-terminal me-2" style="color:#28a745"></i>Command Pusher
                    <small id="cp-badge" class="ms-2" style="font-size:.7rem;color:#8b949e"></small>
                </span>
                <div class="d-flex align-items-center gap-2">
                    <a href="/pushCommand.php" class="btn btn-sm" onclick="event.stopPropagation()"
                       style="font-size:.72rem;padding:2px 8px;background:#2d3139;color:#c9d1d9;border:none">Open <i class="fa-solid fa-arrow-right ms-1"></i></a>
                    <i class="fa-solid fa-chevron-up" id="cp-chevron" style="font-size:.7rem;color:#6c757d;transition:transform .2s"></i>
                </div>
            </div>
            <div class="collapse show" id="tool-cp">
                <div class="ncc-card-body">
                    <div class="row g-2 text-center">
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="cp-subnets">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Subnets (enabled)</div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="cp-creds">—</div>
                            <div style="font-size:.72rem;color:#6c757d">SSH Credentials</div>
                        </div>
                        <div class="col-12">
                            <div style="font-size:1.4rem;font-weight:700" id="cp-profiles">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Command Profiles</div>
                        </div>
                    </div>
                    <hr style="border-color:#2d3139;margin:.75rem 0">
                    <div style="font-size:.75rem;color:#6c757d">
                        Scan subnets and push SSH commands to live hosts in parallel.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Alert Scheduler -->
    <div class="col-md-6 col-xl-3">
        <div class="ncc-card">
            <div class="ncc-card-header d-flex align-items-center justify-content-between"
                 role="button" data-bs-toggle="collapse" data-bs-target="#tool-alerts"
                 aria-expanded="true" aria-controls="tool-alerts" style="cursor:pointer"
                 onclick="DB.toggleCard('alerts',this)">
                <span><i class="fa-solid fa-bell me-2" style="color:#ffc107"></i>Alert Scheduler
                    <small id="alerts-badge" class="ms-2" style="font-size:.7rem;color:#8b949e"></small>
                </span>
                <div class="d-flex align-items-center gap-2">
                    <a href="/alertScheduler.php" class="btn btn-sm" onclick="event.stopPropagation()"
                       style="font-size:.72rem;padding:2px 8px;background:#2d3139;color:#c9d1d9;border:none">Open <i class="fa-solid fa-arrow-right ms-1"></i></a>
                    <i class="fa-solid fa-chevron-up" id="alerts-chevron" style="font-size:.7rem;color:#6c757d;transition:transform .2s"></i>
                </div>
            </div>
            <div class="collapse show" id="tool-alerts">
                <div class="ncc-card-body">
                    <div class="row g-2 text-center">
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="al-active">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Active Alerts</div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="al-webhooks">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Webhooks</div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="al-smtp">—</div>
                            <div style="font-size:.72rem;color:#6c757d">SMTP Senders</div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="al-templates">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Templates</div>
                        </div>
                    </div>
                    <hr style="border-color:#2d3139;margin:.75rem 0">
                    <div style="font-size:.75rem;color:#6c757d">
                        Next: <span id="al-next" style="color:#c9d1d9">—</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- UISP Dashboard -->
    <div class="col-md-6 col-xl-3">
        <div class="ncc-card">
            <div class="ncc-card-header d-flex align-items-center justify-content-between"
                 role="button" data-bs-toggle="collapse" data-bs-target="#tool-uisp"
                 aria-expanded="true" aria-controls="tool-uisp" style="cursor:pointer"
                 onclick="DB.toggleCard('uisp',this)">
                <span><i class="fa-solid fa-wifi me-2" style="color:#6f42c1"></i>UISP Dashboard
                    <small id="uisp-badge" class="ms-2" style="font-size:.7rem;color:#8b949e"></small>
                </span>
                <div class="d-flex align-items-center gap-2">
                    <a href="/uispDashboard.php" class="btn btn-sm" onclick="event.stopPropagation()"
                       style="font-size:.72rem;padding:2px 8px;background:#2d3139;color:#c9d1d9;border:none">Open <i class="fa-solid fa-arrow-right ms-1"></i></a>
                    <i class="fa-solid fa-chevron-up" id="uisp-chevron" style="font-size:.7rem;color:#6c757d;transition:transform .2s"></i>
                </div>
            </div>
            <div class="collapse show" id="tool-uisp">
                <div class="ncc-card-body">
                    <div class="row g-2 text-center">
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="uisp-devices">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Total Devices</div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700" id="uisp-servers">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Servers (enabled)</div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700;color:#28a745" id="uisp-online">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Online</div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:1.4rem;font-weight:700;color:#dc3545" id="uisp-offline">—</div>
                            <div style="font-size:.72rem;color:#6c757d">Offline</div>
                        </div>
                    </div>
                    <hr style="border-color:#2d3139;margin:.75rem 0">
                    <div style="font-size:.75rem;color:#6c757d">
                        Last scrape: <span id="uisp-scrape" style="color:#c9d1d9">—</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ======== Charts Row ======== -->
<div class="row g-3">
    <!-- BGP Collection History -->
    <div class="col-lg-8">
        <div class="ncc-card h-100">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-chart-bar me-2"></i>BGP Collection History</span>
            </div>
            <div class="ncc-card-body" style="position:relative;min-height:220px">
                <div id="bgp-chart-empty" style="display:none;text-align:center;padding:3rem 0;color:#6c757d;font-size:.85rem">
                    No collection history yet.
                </div>
                <canvas id="bgpChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Alert Status Doughnut -->
    <div class="col-lg-4">
        <div class="ncc-card h-100">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-chart-pie me-2"></i>Alert Status</span>
            </div>
            <div class="ncc-card-body d-flex flex-column align-items-center justify-content-center" style="min-height:220px">
                <div id="alert-chart-empty" style="display:none;text-align:center;color:#6c757d;font-size:.85rem">
                    No alerts scheduled yet.
                </div>
                <canvas id="alertChart" style="max-width:200px;max-height:200px"></canvas>
                <div id="alert-legend" class="mt-3 d-flex flex-wrap gap-3 justify-content-center" style="font-size:.75rem"></div>
            </div>
        </div>
    </div>
</div>

<!-- ======== Networking ======== -->
<div class="row g-3 mt-1">
    <div class="col-12">
        <div class="ncc-card">
            <div class="ncc-card-header d-flex align-items-center justify-content-between">
                <span><i class="fa-solid fa-globe me-2"></i>Networking</span>
                <span id="net-fqdn" style="font-size:.78rem;color:#8b949e;font-family:monospace"></span>
            </div>
            <div class="ncc-card-body">
                <!-- Summary row -->
                <div class="row g-3 mb-3">
                    <div class="col-6 col-md-3">
                        <div style="font-size:.7rem;color:#6c757d;margin-bottom:3px">Public IP</div>
                        <div id="net-pubip" style="font-size:.9rem;font-weight:600;font-family:monospace">—</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div style="font-size:.7rem;color:#6c757d;margin-bottom:3px">ASN / ISP</div>
                        <div id="net-asn" style="font-size:.88rem;font-weight:600">—</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div style="font-size:.7rem;color:#6c757d;margin-bottom:3px">Location / Timezone</div>
                        <div id="net-loc" style="font-size:.88rem;font-weight:600">—</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div style="font-size:.7rem;color:#6c757d;margin-bottom:3px">Gateway · DNS</div>
                        <div id="net-gw-dns" style="font-size:.82rem;line-height:1.6">—</div>
                    </div>
                </div>
                <!-- Interface table -->
                <div class="table-responsive">
                    <table class="table table-sm mb-0" style="font-size:.78rem;--bs-table-bg:transparent;--bs-table-border-color:#2d3139;--bs-table-color:#c9d1d9">
                        <thead>
                            <tr style="color:#6c757d">
                                <th>Interface</th>
                                <th>State</th>
                                <th>MAC</th>
                                <th>MTU</th>
                                <th>IPv4</th>
                                <th>IPv6</th>
                                <th>↓ RX rate</th>
                                <th>↑ TX rate</th>
                                <th>Total RX</th>
                                <th>Total TX</th>
                            </tr>
                        </thead>
                        <tbody id="net-iface-tbody">
                            <tr><td colspan="10" class="text-center py-3" style="color:#6c757d">Loading…</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const DB = {
    bgpChart: null,
    alertChart: null,
    _refreshTimer: null,
    _ticker: null,
    _secondsAgo: 0,
    _intervalSecs: 10,
    _INTERVAL_KEY: 'ncc_dash_interval',
    _COLLAPSE_KEY: 'ncc_dash_collapsed',

    init() {
        // Restore saved interval (default 10s)
        const saved = parseInt(localStorage.getItem(this._INTERVAL_KEY) || '10', 10);
        this._intervalSecs = [5, 10, 30, 60].includes(saved) ? saved : 10;
        this._applyIntervalPicker();
        this._restoreCollapseState();
        this.refresh();
        this._startTimer();
        this._ticker = setInterval(() => {
            this._secondsAgo++;
            if (this._secondsAgo >= 5) {
                document.getElementById('dash-updated').textContent =
                    `Updated ${this._secondsAgo}s ago`;
            }
        }, 1000);
    },

    // ---- collapsible cards ----
    _restoreCollapseState() {
        const collapsed = JSON.parse(localStorage.getItem(this._COLLAPSE_KEY) || '[]');
        collapsed.forEach(id => {
            const el = document.getElementById('tool-' + id);
            if (el) {
                el.classList.remove('show');
                const chevron = document.getElementById(id + '-chevron');
                if (chevron) chevron.style.transform = 'rotate(180deg)';
            }
        });
    },

    toggleCard(id, headerEl) {
        const collapseEl = document.getElementById('tool-' + id);
        const chevron    = document.getElementById(id + '-chevron');
        if (!collapseEl) return;
        const isOpen = collapseEl.classList.contains('show');
        if (chevron) chevron.style.transform = isOpen ? 'rotate(180deg)' : '';

        // Persist collapsed state
        let collapsed = JSON.parse(localStorage.getItem(this._COLLAPSE_KEY) || '[]');
        if (isOpen) {
            if (!collapsed.includes(id)) collapsed.push(id);
        } else {
            collapsed = collapsed.filter(x => x !== id);
        }
        localStorage.setItem(this._COLLAPSE_KEY, JSON.stringify(collapsed));
    },

    _startTimer() {
        if (this._refreshTimer) clearInterval(this._refreshTimer);
        this._refreshTimer = setInterval(() => this.refresh(), this._intervalSecs * 1000);
    },

    setRefreshInterval(secs) {
        this._intervalSecs = secs;
        localStorage.setItem(this._INTERVAL_KEY, secs);
        this._applyIntervalPicker();
        this._startTimer();
        this.refresh();
    },

    _applyIntervalPicker() {
        document.querySelectorAll('#dash-interval-picker button').forEach(btn => {
            const active = parseInt(btn.dataset.secs) === this._intervalSecs;
            btn.className = 'btn btn-sm ' + (active
                ? 'btn-primary'
                : 'btn-outline-secondary');
            btn.style.fontSize = '.7rem';
            btn.style.padding  = '1px 8px';
        });
    },

    async refresh() {
        try {
            const r = await fetch('/api/dashboard.php');
            if (!r.ok) return;
            const d = await r.json();
            this._secondsAgo = 0;
            document.getElementById('dash-updated').innerHTML =
                'Just now &nbsp;<button onclick="DB.refresh()" class="btn btn-sm p-0" ' +
                'style="font-size:.7rem;color:#6c757d;background:none;border:none" title="Refresh now">' +
                '<i class="fa-solid fa-rotate-right"></i></button>';
            this.renderSystem(d.system);
            this.renderBgp(d.bgp);
            this.renderCp(d.command_pusher);
            this.renderAlerts(d.alerts);
            this.renderUisp(d.uisp || {});
            this.renderBgpChart(d.bgp.history);
            this.renderAlertChart(d.alerts);
            this.renderNetworking(d.networking);
        } catch (e) {
            console.error('Dashboard refresh failed:', e);
        }
    },

    // ---- helpers ----
    esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    },

    barColor(pct) {
        if (pct >= 90) return '#dc3545';
        if (pct >= 70) return '#ffc107';
        return '#28a745';
    },

    setBar(barId, labelId, pct, label) {
        const bar = document.getElementById(barId);
        bar.style.width = pct + '%';
        bar.style.backgroundColor = this.barColor(pct);
        document.getElementById(labelId).textContent = pct + '%';
        if (label) {
            const sub = barId.replace('-bar', '-sub');
            document.getElementById(sub).textContent = label;
        }
    },

    fmtDt(utcStr) {
        if (!utcStr) return 'Never';
        const d = new Date(utcStr + 'Z');
        return d.toLocaleString([], {month:'short', day:'numeric', hour:'numeric', minute:'2-digit'});
    },

    relTime(utcStr) {
        if (!utcStr) return '—';
        const diff = new Date(utcStr + 'Z') - Date.now();
        if (diff < 0) return 'overdue';
        const m = Math.round(diff / 60000);
        if (m < 60) return `in ${m}m`;
        const h = Math.round(diff / 3600000);
        if (h < 24) return `in ${h}h`;
        return `in ${Math.round(diff / 86400000)}d`;
    },

    // ---- system ----
    renderSystem(s) {
        this.setBar('sys-cpu-bar', 'sys-cpu-pct', s.cpu_pct,
            `load ${s.cpu_load_1} / ${s.cpu_load_5} / ${s.cpu_load_15} (${s.cpu_count} cores)`);
        this.setBar('sys-mem-bar', 'sys-mem-pct', s.mem_pct,
            `${s.mem_used_gb} GB used of ${s.mem_total_gb} GB`);
        this.setBar('sys-disk-bar', 'sys-disk-pct', s.disk_pct,
            `${s.disk_used_gb} GB used of ${s.disk_total_gb} GB`);
        document.getElementById('sys-uptime').textContent = s.uptime;
    },

    // ---- BGP ----
    renderBgp(b) {
        document.getElementById('bgp-routers').textContent =
            `${b.routers_enabled}/${b.routers_total}`;
        document.getElementById('bgp-creds').textContent   = b.credentials;
        document.getElementById('bgp-filters').textContent = b.filters;
        document.getElementById('bgp-logs').textContent    = b.total_logs;
        document.getElementById('bgp-last').textContent    = this.fmtDt(b.last_collection);
        document.getElementById('bgp-badge').textContent   =
            `${b.routers_enabled} router${b.routers_enabled !== 1 ? 's' : ''}`;
    },

    // ---- Command Pusher ----
    renderCp(cp) {
        document.getElementById('cp-subnets').textContent  =
            `${cp.subnets_enabled}/${cp.subnets_total}`;
        document.getElementById('cp-creds').textContent    = cp.credentials;
        document.getElementById('cp-profiles').textContent = cp.profiles;
        document.getElementById('cp-badge').textContent    =
            `${cp.subnets_enabled} subnet${cp.subnets_enabled !== 1 ? 's' : ''}`;
    },

    // ---- Alerts ----
    renderAlerts(a) {
        document.getElementById('al-active').textContent    = a.active;
        document.getElementById('al-webhooks').textContent  = a.webhooks;
        document.getElementById('al-smtp').textContent      = a.smtp;
        document.getElementById('al-templates').textContent = a.templates;
        document.getElementById('alerts-badge').textContent =
            `${a.active} active`;
        const nextEl = document.getElementById('al-next');
        if (a.next) {
            nextEl.textContent = this.fmtDt(a.next) + ' (' + this.relTime(a.next) + ')';
        } else {
            nextEl.textContent = 'None scheduled';
        }
    },

    // ---- UISP ----
    renderUisp(u) {
        if (!u || u.servers_total === undefined) return;
        document.getElementById('uisp-devices').textContent =
            u.devices_total > 0 ? u.devices_total.toLocaleString() : (u.servers_enabled > 0 ? 'No cache' : '—');
        document.getElementById('uisp-servers').textContent =
            `${u.servers_enabled}/${u.servers_total}`;
        document.getElementById('uisp-online').textContent  =
            u.devices_total > 0 ? u.devices_online.toLocaleString() : '—';
        document.getElementById('uisp-offline').textContent =
            u.devices_total > 0 ? u.devices_offline.toLocaleString() : '—';
        document.getElementById('uisp-badge').textContent   =
            u.devices_total > 0 ? `${u.devices_total.toLocaleString()} devices` : `${u.servers_enabled} server${u.servers_enabled !== 1 ? 's' : ''}`;
        const scrapeEl = document.getElementById('uisp-scrape');
        if (u.last_scrape) {
            const d    = new Date(u.last_scrape * 1000);
            const ago  = Math.round((Date.now() - d) / 60000);
            const fmt  = d.toLocaleString([], {month:'short', day:'numeric', hour:'numeric', minute:'2-digit'});
            const rel  = ago < 60 ? `${ago}m ago` : ago < 1440 ? `${Math.round(ago/60)}h ago` : `${Math.round(ago/1440)}d ago`;
            scrapeEl.textContent = `${fmt} (${rel})`;
        } else {
            scrapeEl.textContent = u.servers_enabled > 0 ? 'Not yet scraped' : 'No servers configured';
        }
    },

    // ---- BGP Chart ----
    renderBgpChart(history) {
        const empty = document.getElementById('bgp-chart-empty');
        const canvas = document.getElementById('bgpChart');

        if (!history || history.length === 0) {
            empty.style.display = 'block';
            canvas.style.display = 'none';
            return;
        }
        empty.style.display = 'none';
        canvas.style.display = '';

        const labels   = history.map(h => {
            const d = new Date(h.created_at + 'Z');
            return d.toLocaleString([], {month:'short', day:'numeric', hour:'numeric', minute:'2-digit'});
        });
        const peers    = history.map(h => h.peer_count);
        const colors   = history.map(h => h.status === 'success' ? '#0d6efd' : '#dc3545');
        const borders  = history.map(h => h.status === 'success' ? '#0d6efd' : '#dc3545');

        if (this.bgpChart) {
            this.bgpChart.data.labels          = labels;
            this.bgpChart.data.datasets[0].data            = peers;
            this.bgpChart.data.datasets[0].backgroundColor = colors;
            this.bgpChart.data.datasets[0].borderColor     = borders;
            this.bgpChart.update();
        } else {
            this.bgpChart = new Chart(canvas, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{
                        label: 'Peers Collected',
                        data: peers,
                        backgroundColor: colors,
                        borderColor: borders,
                        borderWidth: 1,
                        borderRadius: 3,
                    }]
                },
                options: {
                    animation: false,
                    responsive: true,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                title: (items) => history[items[0].dataIndex].router_name,
                                label: (item)  => `${item.raw} peers`,
                            }
                        }
                    },
                    scales: {
                        x: {
                            ticks: { color: '#6c757d', font: { size: 10 }, maxRotation: 45 },
                            grid:  { color: '#2d3139' },
                        },
                        y: {
                            beginAtZero: true,
                            ticks: { color: '#8b949e', precision: 0 },
                            grid:  { color: '#2d3139' },
                        }
                    }
                }
            });
        }
    },

    // ---- Alert Doughnut ----
    renderAlertChart(a) {
        const total  = a.active + a.sent + a.failed + a.paused;
        const empty  = document.getElementById('alert-chart-empty');
        const canvas = document.getElementById('alertChart');
        const legend = document.getElementById('alert-legend');

        if (total === 0) {
            empty.style.display = 'block';
            canvas.style.display = 'none';
            legend.innerHTML = '';
            return;
        }
        empty.style.display = 'none';
        canvas.style.display = '';

        const labels = ['Active', 'Sent', 'Failed', 'Paused'];
        const data   = [a.active, a.sent, a.failed, a.paused];
        const colors = ['#0d6efd', '#28a745', '#dc3545', '#6c757d'];

        // Legend
        legend.innerHTML = labels.map((l, i) =>
            `<span style="color:${colors[i]}"><i class="fa-solid fa-circle" style="font-size:.6rem"></i> ${l}: ${data[i]}</span>`
        ).join('');

        if (this.alertChart) {
            this.alertChart.data.datasets[0].data = data;
            this.alertChart.update();
        } else {
            this.alertChart = new Chart(canvas, {
                type: 'doughnut',
                data: {
                    labels,
                    datasets: [{
                        data,
                        backgroundColor: colors,
                        borderColor: '#1a1d23',
                        borderWidth: 3,
                        hoverOffset: 6,
                    }]
                },
                options: {
                    animation: false,
                    responsive: true,
                    cutout: '68%',
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (item) => ` ${item.label}: ${item.raw}`
                            }
                        }
                    }
                }
            });
        }
    },

    // ---- Networking helpers ----
    fmtBps(bps) {
        if (bps < 1024)       return bps + ' B/s';
        if (bps < 1048576)    return (bps / 1024).toFixed(1) + ' KB/s';
        if (bps < 1073741824) return (bps / 1048576).toFixed(2) + ' MB/s';
        return (bps / 1073741824).toFixed(2) + ' GB/s';
    },

    fmtBytes(b) {
        if (b < 1024)          return b + ' B';
        if (b < 1048576)       return (b / 1024).toFixed(1) + ' KB';
        if (b < 1073741824)    return (b / 1048576).toFixed(1) + ' MB';
        if (b < 1099511627776) return (b / 1073741824).toFixed(2) + ' GB';
        return (b / 1099511627776).toFixed(2) + ' TB';
    },

    renderNetworking(net) {
        if (!net) return;

        document.getElementById('net-fqdn').textContent = net.fqdn || net.hostname || '';

        const pub = net.public || {};
        document.getElementById('net-pubip').textContent =
            pub.ip || '—';
        document.getElementById('net-asn').textContent =
            [pub.asn, pub.isp].filter(Boolean).join(' · ') || '—';
        document.getElementById('net-loc').textContent =
            [[pub.city, pub.country].filter(Boolean).join(', '), pub.tz]
                .filter(Boolean).join(' · ') || '—';

        const gwStr  = (net.gateways || []).map(g =>
            this.esc(g.gw) + (g.dev ? ` <span style="color:#6c757d">(${this.esc(g.dev)})</span>` : '')
        ).join(', ') || '—';
        const dnsStr = (net.dns || []).map(d => this.esc(d)).join('&emsp;') || '—';
        document.getElementById('net-gw-dns').innerHTML =
            `<span style="font-family:monospace">${gwStr}</span><br>` +
            `<span style="font-family:monospace;font-size:.72rem;color:#8b949e">${dnsStr}</span>`;

        const tbody = document.getElementById('net-iface-tbody');
        if (!net.interfaces || net.interfaces.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" class="text-center py-3" style="color:#6c757d">No interfaces found</td></tr>';
            return;
        }

        tbody.innerHTML = net.interfaces.map(iface => {
            const stateColor =
                iface.state === 'UP'      ? '#28a745' :
                iface.state === 'DOWN'    ? '#dc3545' :
                iface.state === 'UNKNOWN' ? '#6c757d' : '#ffc107';
            const badge = `<span style="background:${stateColor};color:#fff;font-size:.65rem;` +
                `padding:1px 6px;border-radius:3px">${this.esc(iface.state)}</span>`;

            const v4 = iface.addrs_v4.length
                ? iface.addrs_v4.map(a => `<span style="font-family:monospace">${this.esc(a)}</span>`).join('<br>')
                : '<span style="color:#495057">—</span>';
            const v6 = iface.addrs_v6.length
                ? iface.addrs_v6.map(a => {
                    const short = a.length > 30 ? a.slice(0, 28) + '…' : a;
                    return `<span style="font-family:monospace;font-size:.7rem" title="${this.esc(a)}">${this.esc(short)}</span>`;
                  }).join('<br>')
                : '<span style="color:#495057">—</span>';

            const rxColor = iface.rx_bps > 0 ? '#58a6ff' : '#495057';
            const txColor = iface.tx_bps > 0 ? '#3fb950' : '#495057';

            return `<tr>
                <td style="font-family:monospace;font-weight:600;white-space:nowrap">${this.esc(iface.name)}</td>
                <td>${badge}</td>
                <td style="font-family:monospace;font-size:.72rem;color:#8b949e;white-space:nowrap">${this.esc(iface.mac || '—')}</td>
                <td style="color:#8b949e">${this.esc(iface.mtu || '—')}</td>
                <td>${v4}</td>
                <td>${v6}</td>
                <td style="font-family:monospace;white-space:nowrap;color:${rxColor}">${this.fmtBps(iface.rx_bps)}</td>
                <td style="font-family:monospace;white-space:nowrap;color:${txColor}">${this.fmtBps(iface.tx_bps)}</td>
                <td style="font-family:monospace;font-size:.72rem;color:#6c757d;white-space:nowrap">${this.fmtBytes(iface.rx_total)}</td>
                <td style="font-family:monospace;font-size:.72rem;color:#6c757d;white-space:nowrap">${this.fmtBytes(iface.tx_total)}</td>
            </tr>`;
        }).join('');
    }
};

document.addEventListener('DOMContentLoaded', () => {
    DB.init();
    // Pause all timers when the tab is hidden (saves CPU + battery on mobile).
    // Resume and refresh immediately when the tab becomes visible again.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            clearInterval(DB._refreshTimer);
            clearInterval(DB._ticker);
            DB._refreshTimer = null;
            DB._ticker = null;
        } else {
            DB.refresh();
            DB._startTimer();
            DB._ticker = setInterval(() => {
                DB._secondsAgo++;
                if (DB._secondsAgo >= 5) {
                    document.getElementById('dash-updated').textContent =
                        `Updated ${DB._secondsAgo}s ago`;
                }
            }, 1000);
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
