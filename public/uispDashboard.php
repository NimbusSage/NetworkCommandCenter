<?php
/**
 * UISP Dashboard
 *
 * Lightweight alternative to the UISP web UI for viewing device data and
 * pulling historical statistics without the browser RAM/CPU overhead.
 *
 * Sub-tools:
 *   1. Device Search — search by IP, name, or site; works as the base for all actions
 *   2. Historical Data — pull time-series stats (wireless signal, capacity, traffic, ping)
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_auth();
require_permission('tools.uisp');

$page_title = 'UISP Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Chart.js for historical data charts -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" integrity="sha384-NrKB+u6Ts6AtkIhwPixiKTzgSKNblyhlk0Sohlgar9UHUBzai/sgnNNWWd291xqt" crossorigin="anonymous"></script>
<!-- date-fns adapter so Chart.js can use time-scale axes -->
<script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns@3.0.0/dist/chartjs-adapter-date-fns.bundle.min.js" integrity="sha384-cVMg8E3QFwTvGCDuK+ET4PD341jF3W8nO1auiXfuZNQkzbUUiBGLsIQUE+b1mxws" crossorigin="anonymous"></script>

<div class="content-wrapper">

    <!-- ── Page header ─────────────────────────────────────────────────────── -->
    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0 fw-bold">
                <i class="fa-solid fa-tower-broadcast me-2 text-primary"></i>UISP Dashboard
            </h4>
            <div class="text-muted small mt-1">
                Lightweight viewer for UISP device data &amp; historical statistics
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span id="server-status-badge"></span>
            <button id="btn-browse-devices" class="btn btn-sm btn-outline-info d-none"
                    onclick="UISP.openBrowseModal()">
                <i class="fa-solid fa-table-list me-1"></i>Browse All Devices
            </button>
            <button id="btn-add-device" class="btn btn-sm btn-success d-none"
                    onclick="UISP.openAddDeviceWizard()">
                <i class="fa-solid fa-circle-plus me-1"></i>Add Device
            </button>
            <button class="btn btn-sm btn-outline-secondary" onclick="UISP.openManageServersModal()">
                <i class="fa-solid fa-gear me-1"></i>Manage Servers
            </button>
        </div>
    </div>

    <!-- ── Server selector ─────────────────────────────────────────────────── -->
    <div class="ncc-card mb-3">
        <div class="ncc-card-body py-2">
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <div class="d-flex align-items-center gap-2">
                    <label class="text-muted small mb-0 text-nowrap">UISP Server:</label>
                    <select id="server-select" class="form-select form-select-sm"
                            style="min-width:200px;max-width:320px"
                            onchange="UISP.setActiveServer(this.value)">
                        <option value="">— Select a server —</option>
                    </select>
                    <button class="btn btn-sm btn-success" onclick="UISP.openAddServerModal()" title="Add Server">
                        <i class="fa-solid fa-plus"></i>
                    </button>
                </div>
                <div id="server-meta" class="small text-muted d-none">
                    <i class="fa-solid fa-link me-1"></i><span id="server-meta-url"></span>
                </div>
                <div class="ms-auto d-flex gap-2 align-items-center flex-wrap">
                    <span id="devices-count-badge" class="small text-muted d-none">
                        <i class="fa-solid fa-microchip me-1"></i><span id="devices-total">0</span> devices
                    </span>
                    <!-- Cache age indicator -->
                    <span id="cache-age-badge" class="small d-none" title="When the device list was last fetched from UISP">
                        <i class="fa-solid fa-clock me-1"></i><span id="cache-age-text"></span>
                    </span>
                    <button id="btn-refresh-devices" class="btn btn-sm btn-outline-primary d-none"
                            onclick="UISP.forceRefresh()" title="Bypass cache and fetch fresh from UISP">
                        <i class="fa-solid fa-rotate-right me-1"></i>Force Refresh
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Search / filter bar ─────────────────────────────────────────────── -->
    <div class="ncc-card mb-3">
        <div class="ncc-card-body py-2">
            <div class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">
                        <i class="fa-solid fa-magnifying-glass me-1"></i>Search
                    </label>
                    <input type="text" id="device-search" class="form-control form-control-sm"
                           placeholder="IP address, hostname, or site name…"
                           autocomplete="off">
                </div>
                <div class="col-md-3">
                    <label class="form-label small text-muted mb-1">
                        <i class="fa-solid fa-sitemap me-1"></i>Site
                    </label>
                    <select id="site-filter" class="form-select form-select-sm" onchange="UISP.applySearch()">
                        <option value="">All Sites</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1">
                        <i class="fa-solid fa-tag me-1"></i>Type
                    </label>
                    <select id="type-filter" class="form-select form-select-sm" onchange="UISP.applySearch()">
                        <option value="">All Types</option>
                        <option value="airmax">AirMax</option>
                        <option value="airfiber">AirFiber</option>
                        <option value="ltu">LTU</option>
                        <option value="router">Router</option>
                        <option value="switch">Switch</option>
                        <option value="olt">OLT</option>
                        <option value="onu">ONU</option>
                        <option value="uap">UAP / WiFi</option>
                        <option value="gpon">GPON</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1">
                        <i class="fa-solid fa-circle me-1"></i>Status
                    </label>
                    <select id="status-filter" class="form-select form-select-sm" onchange="UISP.applySearch()">
                        <option value="">All</option>
                        <option value="active">Online</option>
                        <option value="inactive">Offline</option>
                        <option value="disconnected">Disconnected</option>
                    </select>
                </div>
                <div class="col-md-1">
                    <button class="btn btn-sm btn-outline-secondary w-100" onclick="UISP.clearSearch()"
                            title="Clear filters">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Main two-column layout ──────────────────────────────────────────── -->
    <div class="row g-3">

        <!-- Left: Device list -->
        <div class="col-xl-4 col-lg-5">
            <div class="ncc-card" style="min-height:500px">
                <div class="ncc-card-header">
                    <span>
                        <i class="fa-solid fa-list me-2"></i>Devices
                        <span id="list-count" class="badge bg-secondary ms-1">0</span>
                    </span>
                    <div id="devices-spinner" class="d-none d-flex align-items-center gap-2">
                        <span class="spinner-border spinner-border-sm text-primary"></span>
                        <span id="devices-loading-text" class="small text-muted" style="font-size:.75rem"></span>
                    </div>
                </div>
                <div class="ncc-card-body p-0">
                    <!-- Persistent error area — stays visible until next successful load -->
                    <div id="device-load-error" class="d-none p-3 pb-0">
                        <div class="alert alert-danger py-2 small mb-2">
                            <div class="fw-bold mb-1">
                                <i class="fa-solid fa-triangle-exclamation me-1"></i>Failed to load devices
                            </div>
                            <div id="device-load-error-msg"
                                 style="font-family:monospace;font-size:0.8rem;white-space:pre-wrap;word-break:break-all;max-height:120px;overflow-y:auto;"></div>
                        </div>
                        <div class="d-flex gap-2 mb-2">
                            <button class="btn btn-xs btn-outline-warning" onclick="UISP.runDiagnose()">
                                <i class="fa-solid fa-stethoscope me-1"></i>Diagnose URL
                            </button>
                            <button class="btn btn-xs btn-outline-secondary" onclick="UISP.forceRefresh()">
                                <i class="fa-solid fa-rotate-right me-1"></i>Retry
                            </button>
                        </div>
                    </div>

                    <div id="device-list" style="max-height:600px;overflow-y:auto;font-size:0.85rem;">
                        <div class="text-center text-muted py-5 px-3" id="device-list-empty">
                            <i class="fa-solid fa-tower-broadcast fa-2x mb-2 d-block opacity-25"></i>
                            Select a UISP server above to load devices
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Device detail panel -->
        <div class="col-xl-8 col-lg-7">
            <div class="ncc-card" style="min-height:500px" id="detail-card">
                <div class="ncc-card-header">
                    <span id="detail-header-title">
                        <i class="fa-solid fa-circle-info me-2"></i>Device Detail
                    </span>
                    <div id="detail-header-badges" class="d-flex gap-2 align-items-center"></div>
                </div>
                <div class="ncc-card-body p-0">

                    <!-- No device selected -->
                    <div id="no-device-msg" class="text-center text-muted py-5 px-3">
                        <i class="fa-solid fa-arrow-left fa-2x mb-2 d-block opacity-25"></i>
                        Select a device from the list
                    </div>

                    <!-- Device detail content (hidden until device selected) -->
                    <div id="device-content" class="d-none">

                        <!-- Tab nav -->
                        <ul class="nav nav-tabs border-bottom px-3 pt-2" id="detail-tabs">
                            <li class="nav-item">
                                <a class="nav-link active" href="#" data-tab="overview"
                                   onclick="UISP.switchTab('overview'); return false;">
                                    <i class="fa-solid fa-circle-info me-1"></i>Overview
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="#" data-tab="wireless"
                                   onclick="UISP.switchTab('wireless'); return false;">
                                    <i class="fa-solid fa-tower-broadcast me-1"></i>Wireless Stats
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="#" data-tab="fiber"
                                   onclick="UISP.switchTab('fiber'); return false;">
                                    <i class="fa-solid fa-circle-dot me-1"></i>Fiber Stats
                                </a>
                            </li>
                            <li class="nav-item d-none">
                                <a class="nav-link" href="#" data-tab="service"
                                   onclick="UISP.switchTab('service'); return false;">
                                    <i class="fa-solid fa-box me-1"></i>Service Package
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="#" data-tab="history"
                                   onclick="UISP.switchTab('history'); return false;">
                                    <i class="fa-solid fa-chart-line me-1"></i>Historical Data
                                </a>
                            </li>
                        </ul>

                        <!-- ── Overview tab ─────────────────────────────────────── -->
                        <div id="tab-overview" class="p-3">
                            <div id="overview-loading" class="text-center py-4 d-none">
                                <span class="spinner-border spinner-border-sm text-primary me-2"></span>
                                Loading device details…
                            </div>
                            <div id="overview-content">
                                <!-- Rendered by JS -->
                            </div>
                        </div>

                        <!-- ── Wireless Stats tab ───────────────────────────────── -->
                        <div id="tab-wireless" class="p-3 d-none">

                            <!-- AP summary pills (rendered by JS from device detail) -->
                            <div id="ws-ap-summary" class="mb-3"></div>

                            <!-- Station list header row -->
                            <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                                <span class="fw-semibold small text-muted" id="ws-section-label">
                                    <i class="fa-solid fa-satellite-dish me-1"></i>Connected Stations
                                </span>
                                <span class="badge bg-secondary" id="ws-count-badge">—</span>
                                <small class="text-muted" id="ws-cache-time"></small>
                                <button class="btn btn-xs btn-outline-secondary ms-auto"
                                        onclick="UISP.loadStations(true)"
                                        title="Force refresh station list">
                                    <i class="fa-solid fa-rotate-right"></i>
                                </button>
                            </div>

                            <div id="ws-loading" class="text-center py-3 d-none">
                                <span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading station data…
                            </div>
                            <div id="ws-none" class="text-muted text-center py-4 d-none">
                                <i class="fa-solid fa-link-slash fa-2x mb-2 d-block opacity-25"></i>
                                No stations connected — device may not be in AP mode or no clients are associated
                            </div>
                            <div id="ws-error" class="alert alert-danger py-2 small d-none"></div>

                            <div class="table-responsive d-none" id="ws-table-wrap">
                                <table class="table table-dark table-sm table-hover table-bordered small mb-0">
                                    <thead class="text-muted">
                                        <tr>
                                            <th>Device Name</th>
                                            <th>IP Address</th>
                                            <th>Model</th>
                                            <th>Signal</th>
                                            <th>Noise</th>
                                            <th>SNR</th>
                                            <th>Distance</th>
                                            <th title="AP→Station capacity (modulation ceiling). Hover for modulation.">TX Cap</th>
                                            <th title="Station→AP capacity (modulation ceiling). Hover for modulation.">RX Cap</th>
                                        </tr>
                                    </thead>
                                    <tbody id="ws-tbody"></tbody>
                                </table>
                            </div>

                        </div><!-- /tab-wireless -->

                        <!-- ── Fiber Stats tab ─────────────────────────────────── -->
                        <div id="tab-fiber" class="p-3 d-none">

                            <div id="fs-loading" class="text-center py-3 d-none">
                                <span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading fiber data…
                            </div>
                            <div id="fs-error" class="alert alert-danger py-2 small d-none"></div>
                            <div id="fs-content"></div>

                        </div><!-- /tab-fiber -->

                        <!-- ── Service Package tab ─────────────────────────────── -->
                        <div id="tab-service" class="p-3 d-none">
                            <div id="sp-loading" class="text-center py-3 d-none">
                                <span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading service data…
                            </div>
                            <div id="sp-error" class="alert alert-danger py-2 small d-none"></div>
                            <div id="sp-content"></div>
                        </div><!-- /tab-service -->

                        <!-- ── Historical Data tab ──────────────────────────────── -->
                        <div id="tab-history" class="p-3 d-none">

                            <!-- Time range row -->
                            <div class="row g-2 mb-3 align-items-end">
                                <div class="col-12">
                                    <label class="form-label small text-muted mb-1 d-block">
                                        <i class="fa-solid fa-clock me-1"></i>Time Range
                                    </label>
                                    <div class="d-flex flex-wrap gap-1 mb-2" id="preset-buttons">
                                        <button class="btn btn-xs btn-outline-secondary" data-preset="1h"  onclick="UISP.setPreset('1h')">1h</button>
                                        <button class="btn btn-xs btn-outline-secondary" data-preset="6h"  onclick="UISP.setPreset('6h')">6h</button>
                                        <button class="btn btn-xs btn-primary"           data-preset="24h" onclick="UISP.setPreset('24h')">24h</button>
                                        <button class="btn btn-xs btn-outline-secondary" data-preset="7d"  onclick="UISP.setPreset('7d')">7d</button>
                                        <button class="btn btn-xs btn-outline-secondary" data-preset="30d" onclick="UISP.setPreset('30d')">30d</button>
                                        <button class="btn btn-xs btn-outline-secondary" data-preset="3mo" onclick="UISP.setPreset('3mo')">3mo</button>
                                        <button class="btn btn-xs btn-outline-secondary" data-preset="1y"  onclick="UISP.setPreset('1y')">1y</button>
                                        <button class="btn btn-xs btn-outline-secondary" data-preset="custom" onclick="UISP.setPreset('custom')">Custom…</button>
                                    </div>
                                    <div id="custom-range-row" class="d-none row g-2">
                                        <div class="col-auto">
                                            <input type="datetime-local" id="hist-start" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-auto d-flex align-items-center text-muted small">→</div>
                                        <div class="col-auto">
                                            <input type="datetime-local" id="hist-end" class="form-control form-control-sm">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Metric group + interval row -->
                            <div class="row g-2 mb-3 align-items-end">
                                <div class="col-md-7">
                                    <label class="form-label small text-muted mb-1 d-block">
                                        <i class="fa-solid fa-chart-bar me-1"></i>Metric Group
                                    </label>
                                    <div class="d-flex flex-wrap gap-1" id="metric-group-buttons">
                                        <button class="btn btn-xs btn-primary"           data-mg="wireless" onclick="UISP.setMetricGroup('wireless')">
                                            <i class="fa-solid fa-wifi me-1"></i>Signal
                                        </button>
                                        <button class="btn btn-xs btn-outline-secondary d-none" data-mg="fiber" onclick="UISP.setMetricGroup('fiber')">
                                            <i class="fa-solid fa-circle-dot me-1"></i>Optical Power
                                        </button>
                                        <button class="btn btn-xs btn-outline-secondary" data-mg="capacity" onclick="UISP.setMetricGroup('capacity')">
                                            <i class="fa-solid fa-gauge-high me-1"></i>Capacity
                                        </button>
                                        <button class="btn btn-xs btn-outline-secondary" data-mg="system"   onclick="UISP.setMetricGroup('system')">
                                            <i class="fa-solid fa-microchip me-1"></i>System
                                        </button>
                                        <button class="btn btn-xs btn-outline-secondary" data-mg="traffic"  onclick="UISP.setMetricGroup('traffic')">
                                            <i class="fa-solid fa-arrows-left-right me-1"></i>Traffic+Cap
                                        </button>
                                        <button class="btn btn-xs btn-outline-secondary" data-mg="ping"     onclick="UISP.setMetricGroup('ping')">
                                            <i class="fa-solid fa-stopwatch me-1"></i>Ping
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small text-muted mb-1">Interval</label>
                                    <select id="hist-interval" class="form-select form-select-sm">
                                        <option value="auto">Auto</option>
                                        <option value="hour">Hour</option>
                                        <option value="day">Day</option>
                                        <option value="week">Week</option>
                                        <option value="month">Month</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <button class="btn btn-sm btn-success w-100" onclick="UISP.loadHistoricalData()">
                                        <i class="fa-solid fa-chart-line me-1"></i>Load
                                    </button>
                                </div>
                            </div>

                            <!-- States -->
                            <div id="hist-idle" class="text-muted small">
                                Set the time range and metric group above, then click <strong>Load</strong>.
                            </div>

                            <div id="hist-loading" class="d-none text-center py-3">
                                <span class="spinner-border text-primary me-2"></span>
                                <span id="hist-loading-text">Fetching historical data from UISP…</span>
                            </div>

                            <div id="hist-error" class="d-none alert alert-warning small py-2"></div>

                            <!-- Chart area -->
                            <div id="hist-chart-area" class="d-none">
                                <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                                    <div>
                                        <span id="hist-chart-title" class="fw-bold small"></span>
                                        <span id="hist-chart-range" class="small text-muted ms-2"></span>
                                    </div>
                                    <div class="d-flex gap-1">
                                        <button class="btn btn-xs btn-outline-secondary" onclick="UISP.exportHistCSV()">
                                            <i class="fa-solid fa-file-csv me-1"></i>CSV
                                        </button>
                                        <button class="btn btn-xs btn-outline-secondary" onclick="UISP.exportHistJSON()">
                                            <i class="fa-solid fa-file-code me-1"></i>JSON
                                        </button>
                                    </div>
                                </div>

                                <!-- Chart canvas -->
                                <div style="position:relative;height:280px;margin-bottom:0.75rem">
                                    <canvas id="hist-chart"></canvas>
                                </div>

                                <!-- Per-series metric toggles / legend -->
                                <div id="hist-legend" class="d-flex flex-wrap gap-2 mb-3"></div>

                                <!-- Summary stats table -->
                                <div id="hist-summary-area">
                                    <div class="small text-muted mb-1 fw-bold">Summary</div>
                                    <div style="max-height:260px;overflow-y:auto;">
                                        <table class="table table-sm table-hover small mb-0" style="font-size:0.8rem;">
                                            <thead id="hist-table-head"></thead>
                                            <tbody id="hist-table-body"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                        </div><!-- /tab-history -->
                    </div><!-- /device-content -->
                </div><!-- /ncc-card-body -->
            </div><!-- /ncc-card -->
        </div><!-- /col right -->
    </div><!-- /row -->
</div><!-- /content-wrapper -->

<!-- ── Add / Edit Server Modal ────────────────────────────────────────────── -->
<div class="modal fade" id="serverModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="serverModalTitle">Add UISP Server</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="sm-id" value="">

                <div class="mb-3">
                    <label class="form-label small">Label <span class="text-danger">*</span></label>
                    <input type="text" id="sm-label" class="form-control form-control-sm"
                           placeholder="My UISP Server">
                </div>

                <div class="mb-3">
                    <label class="form-label small">API Base URL <span class="text-danger">*</span></label>
                    <input type="url" id="sm-url" class="form-control form-control-sm"
                           placeholder="https://uisp.example.com/nms/api/v2.1">
                    <div class="form-text text-muted" style="font-size:0.75rem;">
                        Full path to the UISP REST API root. Common formats:<br>
                        UISP 1.x / 2.x: <code>https://server/nms/api/v2.1</code><br>
                        UNMS / older:    <code>https://server/api/v2.1</code><br>
                        Not sure? Just enter <code>https://server</code> and click <strong>Diagnose URL</strong>.
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small" id="sm-key-label">
                        API Key <span class="text-danger">*</span>
                    </label>
                    <div class="input-group input-group-sm">
                        <input type="password" id="sm-key" class="form-control"
                               placeholder="Paste your UISP API key (super admin recommended)">
                        <button class="btn btn-outline-secondary" type="button"
                                onclick="UISP.toggleKeyVisibility()">
                            <i class="fa-solid fa-eye" id="sm-key-eye"></i>
                        </button>
                    </div>
                    <div class="form-text text-muted" style="font-size:0.75rem;">
                        Generate in UISP → Settings → Users → API Keys. Super-admin scope recommended.
                        <span id="sm-key-edit-note" class="d-none">Leave blank to keep the existing key.</span>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small" id="sm-crm-key-label">
                        CRM API Key <span class="text-muted fw-normal">(optional)</span>
                    </label>
                    <div class="input-group input-group-sm">
                        <input type="password" id="sm-crm-key" class="form-control"
                               placeholder="Paste your UISP CRM App Key">
                        <button class="btn btn-outline-secondary" type="button"
                                onclick="UISP.toggleCrmKeyVisibility()">
                            <i class="fa-solid fa-eye" id="sm-crm-key-eye"></i>
                        </button>
                    </div>
                    <div class="form-text text-muted" style="font-size:0.75rem;">
                        Required for the Service Package tab (plan changes). Generate in UISP CRM → Settings → Security → App Keys (Write access).
                        <span id="sm-crm-key-configured" class="d-none text-success">
                            <i class="fa-solid fa-check me-1"></i>Key configured. Leave blank to keep it, or paste a new one to replace.
                        </span>
                        <span id="sm-crm-key-clear-wrap" class="d-none">
                            <button type="button" class="btn btn-link btn-sm p-0 text-danger"
                                    onclick="UISP.clearCrmKey()">Remove CRM key</button>
                        </span>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="sm-verify-ssl">
                        <label class="form-check-label small" for="sm-verify-ssl">
                            Verify SSL certificate
                            <span class="text-muted">(disable if using a self-signed cert)</span>
                        </label>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small">Device List Refresh Interval</label>
                    <select id="sm-cache-ttl" class="form-select form-select-sm">
                        <option value="0">Default (30 min)</option>
                        <option value="300">5 minutes</option>
                        <option value="600">10 minutes</option>
                        <option value="900">15 minutes</option>
                        <option value="1800">30 minutes</option>
                        <option value="3600">1 hour</option>
                        <option value="7200">2 hours</option>
                        <option value="14400">4 hours</option>
                        <option value="21600">6 hours</option>
                        <option value="43200">12 hours</option>
                        <option value="86400">24 hours</option>
                    </select>
                    <div class="form-text text-muted" style="font-size:0.75rem;">
                        How often the full device list is fetched from UISP (shared across all users).
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small">Custom Timeouts <span class="text-muted">(seconds, 0 = use global default)</span></label>
                    <div class="row g-2">
                        <div class="col-6">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text" title="Used for Test Connection, single device detail, and site list">Quick</span>
                                <input type="number" id="sm-timeout-quick" class="form-control"
                                       min="0" max="300" placeholder="default: 15s" value="0">
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text" title="Used for full device list and statistics — can be very slow on a loaded UISP server">Large</span>
                                <input type="number" id="sm-timeout-large" class="form-control"
                                       min="0" max="600" placeholder="default: 60s" value="0">
                            </div>
                        </div>
                    </div>
                    <div class="form-text text-muted" style="font-size:0.75rem;">
                        Quick = test/single-device/sites. Large = device list &amp; statistics (can be very slow on a loaded UISP server). Leave at 0 to use the global defaults (15s / 60s).
                    </div>
                </div>

                <div id="sm-test-result" class="d-none small mt-2" style="max-height:180px;overflow-y:auto;"></div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-sm btn-outline-secondary" type="button"
                        id="btn-sm-test" onclick="UISP.testServerFromModal()">
                    <i class="fa-solid fa-plug me-1"></i>Test
                </button>
                <button class="btn btn-sm btn-outline-info" type="button"
                        id="btn-sm-diagnose" onclick="UISP.runDiagnose(true)">
                    <i class="fa-solid fa-stethoscope me-1"></i>Diagnose URL
                </button>
                <button class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-sm btn-primary" onclick="UISP.saveServer()">
                    <i class="fa-solid fa-floppy-disk me-1"></i>Save
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── Manage Servers Modal ───────────────────────────────────────────────── -->
<div class="modal fade" id="manageServersModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Manage UISP Servers</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="p-3 border-bottom">
                    <button class="btn btn-sm btn-success" onclick="UISP.openAddServerModal()">
                        <i class="fa-solid fa-plus me-1"></i>Add Server
                    </button>
                </div>
                <div id="manage-servers-list" style="max-height:400px;overflow-y:auto;">
                    <div class="text-muted small p-3 text-center">No servers configured</div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- ── Browse All Devices Modal ───────────────────────────────────────────── -->
<div class="modal fade" id="browseModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fa-solid fa-table-list me-2"></i>Browse All Devices
                    <span id="browse-count" class="badge bg-secondary ms-2 fw-normal fs-6"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <!-- Filter bar -->
                <div class="p-3 border-bottom">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-4">
                            <input type="text" id="browse-search" class="form-control form-control-sm"
                                   placeholder="Search name, IP, site…"
                                   autocomplete="off">
                        </div>
                        <div class="col-md-3">
                            <select id="browse-site" class="form-select form-select-sm" onchange="UISP._renderBrowseTable()">
                                <option value="">All Sites</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <select id="browse-type" class="form-select form-select-sm" onchange="UISP._renderBrowseTable()">
                                <option value="">All Types</option>
                                <option value="airmax">AirMax</option>
                                <option value="airfiber">AirFiber</option>
                                <option value="ltu">LTU</option>
                                <option value="router">Router</option>
                                <option value="switch">Switch</option>
                                <option value="olt">OLT</option>
                                <option value="onu">ONU</option>
                                <option value="uap">UAP / WiFi</option>
                                <option value="gpon">GPON</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <select id="browse-status" class="form-select form-select-sm" onchange="UISP._renderBrowseTable()">
                                <option value="">All Status</option>
                                <option value="active">Online</option>
                                <option value="inactive">Offline</option>
                                <option value="disconnected">Disconnected</option>
                            </select>
                        </div>
                        <div class="col-md-1">
                            <button class="btn btn-sm btn-outline-secondary w-100"
                                    onclick="UISP._browseClearFilters()" title="Clear filters">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <!-- Sortable table -->
                <div style="overflow-y:auto;max-height:62vh;">
                    <table class="table table-hover table-sm mb-0" style="font-size:0.85rem;">
                        <thead class="sticky-top" id="browse-thead" style="background:#161b22;z-index:1;">
                            <tr>
                                <th style="width:28px;padding:8px 6px;"></th>
                                <th data-sort="name" onclick="UISP.browseSortBy('name')" style="cursor:pointer;padding:8px 6px;">
                                    Device Name <i class="fa-solid fa-sort ms-1 opacity-25" id="bsort-name"></i>
                                </th>
                                <th data-sort="ip" onclick="UISP.browseSortBy('ip')" style="cursor:pointer;padding:8px 6px;">
                                    IP Address <i class="fa-solid fa-sort ms-1 opacity-25" id="bsort-ip"></i>
                                </th>
                                <th data-sort="site" onclick="UISP.browseSortBy('site')" style="cursor:pointer;padding:8px 6px;">
                                    Site <i class="fa-solid fa-sort ms-1 opacity-25" id="bsort-site"></i>
                                </th>
                                <th data-sort="type" onclick="UISP.browseSortBy('type')" style="cursor:pointer;padding:8px 6px;">
                                    Model / Type <i class="fa-solid fa-sort ms-1 opacity-25" id="bsort-type"></i>
                                </th>
                                <th data-sort="status" onclick="UISP.browseSortBy('status')" style="cursor:pointer;padding:8px 6px;">
                                    Status <i class="fa-solid fa-sort ms-1 opacity-25" id="bsort-status"></i>
                                </th>
                                <th style="padding:8px 6px;">Last Seen</th>
                            </tr>
                        </thead>
                        <tbody id="browse-tbody">
                            <tr><td colspan="7" class="text-center text-muted py-4">No devices loaded</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2">
                <span class="text-muted small me-auto">Click any row to view device details</span>
                <button class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- ── Reassign Device Site Modal ────────────────────────────────────────── -->
<div class="modal fade" id="reassignSiteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="fa-solid fa-right-left me-2"></i>Move Device to Site</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="reassign-alert" class="alert alert-danger alert-sm py-2 d-none" style="font-size:.82rem"></div>
                <p class="small text-muted mb-2">Select the destination site for <strong id="reassign-device-name"></strong>:</p>
                <input type="text" id="reassign-site-search" class="form-control form-control-sm mb-1"
                       placeholder="Search sites…" autocomplete="off"
                       oninput="UISP._renderReassignSiteList(this.value)">
                <div class="d-flex justify-content-between mb-1 px-1">
                    <span id="reassign-site-count" class="text-muted" style="font-size:.75rem"></span>
                    <span id="reassign-site-selected-name" class="text-info fw-semibold" style="font-size:.75rem"></span>
                </div>
                <div id="reassign-site-list" class="site-picker-list"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-warning" id="btn-reassign-site" onclick="UISP.reassignDeviceSite()">
                    <i class="fa-solid fa-right-left me-1"></i>Move Device
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── Add Device Wizard ──────────────────────────────────────────────────── -->
<div class="modal fade" id="addDeviceWizard" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title"><i class="fa-solid fa-circle-plus me-2 text-success"></i>Add Device</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <!-- Step indicator injected by JS -->
            <div id="aw-step-bar" class="px-4 pt-2 pb-0"></div>
            <div class="modal-body pt-2">
                <div id="aw-alert" class="alert alert-danger alert-sm py-2 d-none mb-3" style="font-size:.82rem"></div>

                <!-- Step 1: Choose device type -->
                <div id="aw-step-1">
                    <p class="text-muted small mb-3">What type of device are you adding?</p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="aw-type-card" id="aw-card-ubnt" onclick="UISP._awSetType('ubnt')">
                                <i class="fa-solid fa-tower-broadcast fa-2x mb-2 text-primary"></i>
                                <div class="fw-semibold">Ubiquiti Device</div>
                                <div class="text-muted small mt-1">Connects via HTTPS/SSH with device credentials</div>
                                <div class="text-muted" style="font-size:.75rem;margin-top:.4rem">airMax · airFiber · Wave · LTU · EdgeRouter…</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="aw-type-card" id="aw-card-other" onclick="UISP._awSetType('other')">
                                <i class="fa-solid fa-box fa-2x mb-2 text-secondary"></i>
                                <div class="fw-semibold">Other / Blackbox</div>
                                <div class="text-muted small mt-1">Manual entry — optional ping/SNMP monitoring</div>
                                <div class="text-muted" style="font-size:.75rem;margin-top:.4rem">MikroTik · Cisco · Generic · Custom…</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Connection details -->
                <div id="aw-step-2" class="d-none">
                    <!-- UBNT form -->
                    <div id="aw-form-ubnt" class="d-none">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">IP Address <span class="text-danger">*</span></label>
                                <input type="text" id="aw-ubnt-ip" class="form-control form-control-sm" placeholder="e.g. 192.168.1.20">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">Device Role</label>
                                <select id="aw-ubnt-role" class="form-select form-select-sm">
                                    <option value="ap">Access Point (AP)</option>
                                    <option value="station">Station / CPE</option>
                                    <option value="router">Router</option>
                                    <option value="gateway">Gateway</option>
                                    <option value="switch">Switch</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">Username <span class="text-danger">*</span></label>
                                <input type="text" id="aw-ubnt-user" class="form-control form-control-sm" value="ubnt">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">Password <span class="text-danger">*</span></label>
                                <div class="input-group input-group-sm">
                                    <input type="password" id="aw-ubnt-pass" class="form-control form-control-sm" placeholder="Device password">
                                    <button class="btn btn-outline-secondary" type="button" onclick="UISP._awTogglePw('aw-ubnt-pass')"><i class="fa-solid fa-eye"></i></button>
                                </div>
                            </div>
                            <div class="col-12">
                                <a class="small text-muted" href="#" data-bs-toggle="collapse" data-bs-target="#aw-ubnt-advanced">
                                    <i class="fa-solid fa-chevron-right me-1" style="font-size:.7em"></i>Advanced options
                                </a>
                                <div class="collapse" id="aw-ubnt-advanced">
                                    <div class="row g-2 mt-1">
                                        <div class="col-md-4">
                                            <label class="form-label small text-muted mb-1">HTTPS Port</label>
                                            <input type="number" id="aw-ubnt-https" class="form-control form-control-sm" value="443">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small text-muted mb-1">SSH Port</label>
                                            <input type="number" id="aw-ubnt-ssh" class="form-control form-control-sm" value="22">
                                        </div>
                                        <div class="col-md-4 d-flex align-items-end pb-1">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="aw-ubnt-replace-bb">
                                                <label class="form-check-label small text-muted" for="aw-ubnt-replace-bb">Replace existing blackbox</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Other/Blackbox form -->
                    <div id="aw-form-other" class="d-none">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">Device Name / Hostname <span class="text-danger">*</span></label>
                                <input type="text" id="aw-other-name" class="form-control form-control-sm" placeholder="e.g. Mikrotik-Tower1">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">IP Address</label>
                                <input type="text" id="aw-other-ip" class="form-control form-control-sm" placeholder="e.g. 10.1.2.3 (optional)">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">Device Role</label>
                                <select id="aw-other-role" class="form-select form-select-sm">
                                    <option value="router">Router</option>
                                    <option value="switch">Switch</option>
                                    <option value="ap">Access Point</option>
                                    <option value="station">Station / CPE</option>
                                    <option value="gateway">Gateway</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">SNMP Community</label>
                                <input type="text" id="aw-other-snmp" class="form-control form-control-sm" value="public">
                            </div>
                            <div class="col-md-6 d-flex align-items-center">
                                <div class="form-check mt-3">
                                    <input class="form-check-input" type="checkbox" id="aw-other-ping" checked>
                                    <label class="form-check-label small text-muted" for="aw-other-ping">Enable ping monitoring</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label small text-muted mb-1">Note</label>
                                <textarea id="aw-other-note" class="form-control form-control-sm" rows="2" placeholder="Optional note"></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 3: Connecting / polling -->
                <div id="aw-step-3" class="d-none">
                    <div id="aw-connecting" class="text-center py-4">
                        <div class="spinner-border text-primary mb-3" style="width:2.5rem;height:2.5rem"></div>
                        <div id="aw-connect-msg" class="fw-semibold fs-6">Submitting to UISP…</div>
                        <div id="aw-connect-sub" class="text-muted small mt-1"></div>
                        <div id="aw-poll-indicator" class="text-muted small mt-3 d-none">
                            Polling for device · <span id="aw-poll-count">0</span>s elapsed
                        </div>
                    </div>
                    <div id="aw-connect-error" class="d-none">
                        <div class="alert alert-danger" id="aw-connect-error-msg" style="font-size:.88rem"></div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-sm btn-outline-secondary" onclick="UISP._awGoStep(2)">
                                <i class="fa-solid fa-arrow-left me-1"></i>Back to form
                            </button>
                        </div>
                    </div>
                    <div id="aw-connect-found" class="d-none">
                        <div class="alert alert-success d-flex align-items-center gap-2 mb-3" style="font-size:.88rem">
                            <i class="fa-solid fa-circle-check fa-lg"></i>
                            <span>Device found on UISP — <strong id="aw-found-name"></strong></span>
                        </div>
                        <div id="aw-found-card" class="ncc-card p-3 small mb-0"></div>
                    </div>
                </div>

                <!-- Step 4: Site assignment -->
                <div id="aw-step-4" class="d-none">
                    <div id="aw-step4-device-summary" class="ncc-card p-2 small mb-3"></div>
                    <label class="form-label small text-muted mb-1">Assign to site:</label>
                    <input type="text" id="aw-site-search" class="form-control form-control-sm mb-1"
                           placeholder="Search sites…" autocomplete="off"
                           oninput="UISP._awFilterSites(this.value)">
                    <div class="d-flex justify-content-between mb-1 px-1">
                        <span id="aw-site-count" class="text-muted" style="font-size:.75rem"></span>
                        <span id="aw-site-selected-name" class="text-info fw-semibold" style="font-size:.75rem"></span>
                    </div>
                    <div id="aw-site-list" class="site-picker-list mb-3"></div>
                    <!-- Inline create site -->
                    <div>
                        <a href="#" class="small text-muted" data-bs-toggle="collapse" data-bs-target="#aw-create-site-form" onclick="return false;">
                            <i class="fa-solid fa-plus me-1"></i>Create a new site instead
                        </a>
                        <div class="collapse mt-2" id="aw-create-site-form">
                            <div class="row g-2 p-2" style="background:rgba(255,255,255,.03);border-radius:.375rem;border:1px solid #2d3139">
                                <div class="col-md-8">
                                    <input type="text" id="aw-new-site-name" class="form-control form-control-sm" placeholder="Site name *">
                                </div>
                                <div class="col-md-4">
                                    <select id="aw-new-site-type" class="form-select form-select-sm">
                                        <option value="endpoint">Subscriber / Endpoint</option>
                                        <option value="site">Hub / Aggregation</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <button class="btn btn-sm btn-outline-success" onclick="UISP._awCreateSite()">
                                        <i class="fa-solid fa-plus me-1"></i>Create &amp; Select Site
                                    </button>
                                    <span id="aw-create-site-status" class="small ms-2"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 5: Done -->
                <div id="aw-step-5" class="d-none text-center py-3">
                    <i class="fa-solid fa-circle-check text-success d-block mb-3" style="font-size:3rem"></i>
                    <h5 class="fw-bold mb-1">Device Added Successfully!</h5>
                    <div id="aw-done-detail" class="text-muted small mb-3"></div>
                    <div id="aw-done-actions" class="d-flex gap-2 justify-content-center flex-wrap"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button id="aw-btn-cancel" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button id="aw-btn-skip" class="btn btn-sm btn-outline-secondary d-none" onclick="UISP._awSkipSite()">Skip (assign later)</button>
                <button id="aw-btn-back" class="btn btn-sm btn-outline-secondary d-none" onclick="UISP._awBack()"><i class="fa-solid fa-arrow-left me-1"></i>Back</button>
                <button id="aw-btn-next" class="btn btn-sm btn-primary d-none" onclick="UISP._awNext()">Next <i class="fa-solid fa-arrow-right ms-1"></i></button>
                <button id="aw-btn-connect" class="btn btn-sm btn-success d-none" onclick="UISP._awConnect()"><i class="fa-solid fa-plug me-1"></i>Connect Device</button>
                <button id="aw-btn-authorize" class="btn btn-sm btn-primary d-none" onclick="UISP._awAuthorize()"><i class="fa-solid fa-check me-1"></i>Authorize &amp; Add to Site</button>
                <button id="aw-btn-done" class="btn btn-sm btn-success d-none" data-bs-dismiss="modal"><i class="fa-solid fa-check me-1"></i>Done</button>
            </div>
        </div>
    </div>
</div>

<script>
const UISP = {

    // ── State ────────────────────────────────────────────────────────────────
    servers:         [],
    activeServerId:  null,
    devices:         [],        // Full device list from UISP
    filteredDevices: [],        // After search/filter
    sites:           [],        // Site list for filter dropdown
    siteMap:         {},        // id → name lookup
    selectedDeviceId:       null,
    selectedDeviceType:     null,  // identification.type from the device list ('airMax','airFiber','wave',…)
    selectedDeviceSiteType: null,  // identification.site.type ('endpoint' = subscriber site)
    selectedDeviceDetail:   null,  // Full device detail (from get_device) for the selected device
    activeTab:              'overview',
    stationsLoaded:         false,
    fiberLoaded:            false,
    serviceLoaded:          false,

    // Modal state
    _returnToManage: false,

    // Browse-all modal state
    _browseSortCol: 'name',
    _browseSortDir: 'asc',

    // Historical data state
    histPreset:      '24h',
    histMetricGroup: 'wireless',
    histData:        null,      // Raw parsed metric series {name → [{x,y}]}
    histChart:       null,      // Chart.js instance
    hiddenSeries:    new Set(), // Toggle off per-series key

    // localStorage settings key
    LS: 'ncc_uisp',

    // Debounce timers
    _searchTimer:   null,
    _browseTimer:   null,
    // Auto-refresh polling interval handle
    _pollTimer:     null,

    // ── Bootstrap modals ─────────────────────────────────────────────────────
    _modal(id) {
        return bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
    },

    // ── Init ─────────────────────────────────────────────────────────────────
    async init() {
        this.loadSettings();
        await this.loadServers();
        this._resetCustomRange();

        // Debounced search: replace oninput instant calls with 150ms delay so
        // typing doesn't trigger a filter pass on every keystroke.
        document.getElementById('device-search').addEventListener('input', () => {
            clearTimeout(this._searchTimer);
            this._searchTimer = setTimeout(() => this.applySearch(), 150);
        });
        document.getElementById('browse-search')?.addEventListener('input', () => {
            clearTimeout(this._browseTimer);
            this._browseTimer = setTimeout(() => this._renderBrowseTable(), 150);
        });

        // When the add/edit server modal closes, re-open the manage modal if that's
        // where the user came from (fixes z-index stacking issue).
        document.getElementById('serverModal').addEventListener('hidden.bs.modal', () => {
            if (this._returnToManage) {
                this._returnToManage = false;
                setTimeout(() => this.openManageServersModal(), 50);
            }
        });

        // Auto-refresh: every 60s check if device data is stale and refresh silently.
        this._pollTimer = setInterval(() => this._pollDevices(), 60000);

        // Pause all background work when the tab is hidden — zero CPU/battery cost.
        // Resume and poll immediately when the user returns to the tab.
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                clearInterval(this._pollTimer);
                this._pollTimer = null;
            } else {
                this._pollDevices();
                this._pollTimer = setInterval(() => this._pollDevices(), 60000);
            }
        });
    },

    // Called by setInterval — silently refreshes device data from PHP disk cache
    // when the metadata hint is older than 50% of its TTL. PHP always serves the
    // disk cache (never calls UISP API), so this is a fast background operation.
    async _pollDevices() {
        if (!this.activeServerId || !this.devices.length) return;
        const meta = this._devCacheGet();
        if (!meta) return;
        const ttlMs = (meta.ttl || 1800) * 1000;
        const ageMs = Date.now() - (meta.fetchedAt || 0);
        if (ageMs > ttlMs * 0.5) await this._bgRefreshDevices();
    },

    loadSettings() {
        // URL params take precedence over localStorage (deep-link from Site Explorer)
        const params = new URLSearchParams(location.search);
        if (params.get('server_id')) this._pendingServerId = parseInt(params.get('server_id')) || null;
        if (params.get('device_id')) this._pendingDeviceId = params.get('device_id');

        try {
            const s = JSON.parse(localStorage.getItem(this.LS + '_settings') || '{}');
            if (s.serverId)    this.activeServerId  = s.serverId;
            if (s.preset)      this.histPreset      = s.preset;
            if (s.metricGroup) this.histMetricGroup = s.metricGroup;
        } catch(e) { /* ignore */ }

        // URL server_id overrides stored preference
        if (this._pendingServerId) this.activeServerId = this._pendingServerId;
    },

    saveSettings() {
        localStorage.setItem(this.LS + '_settings', JSON.stringify({
            serverId:    this.activeServerId,
            preset:      this.histPreset,
            metricGroup: this.histMetricGroup,
        }));
    },

    _resetCustomRange() {
        const now   = new Date();
        const start = new Date(now - 24*3600*1000);
        document.getElementById('hist-end').value   = this._toLocalDT(now);
        document.getElementById('hist-start').value = this._toLocalDT(start);
    },

    _toLocalDT(d) {
        const pad = n => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    },

    // ── Server management ─────────────────────────────────────────────────────
    async loadServers() {
        try {
            const data = await NCC.api('/api/uisp.php?action=list_servers');
            this.servers = data.servers || [];
            this._renderServerSelect();
            this._renderManageList();

            // Auto-select previously used server and load its device list.
            // Uses sessionStorage first (instant), then disk cache, then UISP.
            if (this.activeServerId && this.servers.find(s => s.id === this.activeServerId)) {
                document.getElementById('server-select').value = this.activeServerId;
                await this.setActiveServer(this.activeServerId, true);
            }
        } catch(e) {
            NCC.toast('Failed to load server list: ' + e.message, 'error');
        }
    },

    _renderServerSelect() {
        const sel = document.getElementById('server-select');
        const cur = sel.value;
        sel.innerHTML = '<option value="">— Select a server —</option>' +
            this.servers.map(s =>
                `<option value="${this.escape(s.id)}" ${s.id == cur ? 'selected' : ''}>${this.escape(s.label)}</option>`
            ).join('');
    },

    _renderManageList() {
        const el = document.getElementById('manage-servers-list');
        if (!this.servers.length) {
            el.innerHTML = '<div class="text-muted small p-3 text-center">No servers configured. Click "Add Server" above.</div>';
            return;
        }
        el.innerHTML = this.servers.map(s => `
            <div class="d-flex align-items-center gap-2 px-3 py-2 border-bottom manage-server-row">
                <div class="flex-grow-1">
                    <div class="fw-bold small">${this.escape(s.label)}</div>
                    <div class="text-muted" style="font-size:0.75rem;">${this.escape(s.api_url)}</div>
                </div>
                <div class="d-flex gap-1">
                    <button class="btn btn-xs btn-outline-info" onclick="UISP.testServer(${s.id})" title="Test connection">
                        <i class="fa-solid fa-plug"></i>
                    </button>
                    <button class="btn btn-xs btn-outline-secondary" onclick="UISP.openEditServerModal(${s.id})" title="Edit">
                        <i class="fa-solid fa-pen"></i>
                    </button>
                    <button class="btn btn-xs btn-outline-danger" onclick="UISP.deleteServer(${s.id})" title="Delete">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </div>
            </div>
        `).join('');
    },

    openAddServerModal() {
        document.getElementById('serverModalTitle').textContent = 'Add UISP Server';
        document.getElementById('sm-id').value     = '';
        document.getElementById('sm-label').value  = '';
        document.getElementById('sm-url').value    = '';
        document.getElementById('sm-key').value    = '';
        document.getElementById('sm-crm-key').value = '';
        document.getElementById('sm-verify-ssl').checked = false;
        document.getElementById('sm-timeout-quick').value = 0;
        document.getElementById('sm-timeout-large').value = 0;
        document.getElementById('sm-cache-ttl').value = '0';
        document.getElementById('sm-key-label').innerHTML = 'API Key <span class="text-danger">*</span>';
        document.getElementById('sm-key-edit-note').classList.add('d-none');
        document.getElementById('sm-crm-key-configured').classList.add('d-none');
        document.getElementById('sm-crm-key-clear-wrap').classList.add('d-none');
        document.getElementById('sm-test-result').classList.add('d-none');
        this._crmKeyClear = false;
        this._modal('serverModal').show();
    },

    openEditServerModal(id) {
        const s = this.servers.find(x => x.id === id);
        if (!s) return;

        const fill = () => {
            document.getElementById('serverModalTitle').textContent = 'Edit UISP Server';
            document.getElementById('sm-id').value    = s.id;
            document.getElementById('sm-label').value = s.label;
            document.getElementById('sm-url').value   = s.api_url;
            document.getElementById('sm-key').value   = '';
            document.getElementById('sm-crm-key').value = '';
            document.getElementById('sm-verify-ssl').checked = s.verify_ssl;
            document.getElementById('sm-timeout-quick').value = s.timeout_quick || 0;
            document.getElementById('sm-timeout-large').value = s.timeout_large || 0;
            document.getElementById('sm-cache-ttl').value = String(s.cache_ttl_devices || 0);
            document.getElementById('sm-key-label').innerHTML = 'API Key';
            document.getElementById('sm-key-edit-note').classList.remove('d-none');
            document.getElementById('sm-crm-key-configured').classList.toggle('d-none', !s.has_crm_key);
            document.getElementById('sm-crm-key-clear-wrap').classList.toggle('d-none', !s.has_crm_key);
            document.getElementById('sm-test-result').classList.add('d-none');
            this._crmKeyClear = false;
            this._modal('serverModal').show();
        };

        // If manage modal is currently open, hide it first to avoid z-index stacking.
        // We'll re-open it when the edit modal closes.
        const manageEl = document.getElementById('manageServersModal');
        const manageInst = bootstrap.Modal.getInstance(manageEl);
        if (manageInst && manageEl.classList.contains('show')) {
            this._returnToManage = true;
            manageEl.addEventListener('hidden.bs.modal', fill, { once: true });
            manageInst.hide();
        } else {
            this._returnToManage = false;
            fill();
        }
    },

    toggleKeyVisibility() {
        const inp = document.getElementById('sm-key');
        const eye = document.getElementById('sm-key-eye');
        if (inp.type === 'password') { inp.type = 'text';     eye.className = 'fa-solid fa-eye-slash'; }
        else                         { inp.type = 'password'; eye.className = 'fa-solid fa-eye'; }
    },

    toggleCrmKeyVisibility() {
        const inp = document.getElementById('sm-crm-key');
        const eye = document.getElementById('sm-crm-key-eye');
        if (inp.type === 'password') { inp.type = 'text';     eye.className = 'fa-solid fa-eye-slash'; }
        else                         { inp.type = 'password'; eye.className = 'fa-solid fa-eye'; }
    },

    clearCrmKey() {
        this._crmKeyClear = true;
        document.getElementById('sm-crm-key').value = '';
        document.getElementById('sm-crm-key-configured').classList.add('d-none');
        document.getElementById('sm-crm-key-clear-wrap').classList.add('d-none');
        NCC.toast('CRM key will be removed when you save.', 'info');
    },

    async saveServer() {
        const id            = document.getElementById('sm-id').value;
        const label         = document.getElementById('sm-label').value.trim();
        const api_url       = document.getElementById('sm-url').value.trim();
        const api_key       = document.getElementById('sm-key').value.trim();
        const crm_api_key   = this._crmKeyClear ? '-' : document.getElementById('sm-crm-key').value.trim();
        const verify_ssl    = document.getElementById('sm-verify-ssl').checked;
        const timeout_quick     = parseInt(document.getElementById('sm-timeout-quick').value) || 0;
        const timeout_large     = parseInt(document.getElementById('sm-timeout-large').value) || 0;
        const cache_ttl_devices = parseInt(document.getElementById('sm-cache-ttl').value) || 0;

        if (!label)   { NCC.toast('Label is required.', 'warn'); return; }
        if (!api_url) { NCC.toast('API URL is required.', 'warn'); return; }
        if (!id && !api_key) { NCC.toast('API key is required.', 'warn'); return; }

        try {
            const action = id ? 'update_server' : 'add_server';
            const payload = { label, api_url, api_key, crm_api_key, verify_ssl, timeout_quick, timeout_large, cache_ttl_devices };
            if (id) payload.id = parseInt(id);

            await NCC.api('/api/uisp.php?action=' + action, 'POST', payload);
            this._modal('serverModal').hide();
            NCC.toast(id ? 'Server updated.' : 'Server added.', 'success');
            await this.loadServers();
        } catch(e) {
            NCC.toast(e.message, 'error');
        }
    },

    async deleteServer(id) {
        const s = this.servers.find(x => x.id === id);
        if (!confirm(`Delete server "${s?.label || id}"? This cannot be undone.`)) return;
        try {
            await NCC.api('/api/uisp.php?action=delete_server', 'POST', { id });
            this._devCacheClear(id); // remove persisted device list for this server
            if (this.activeServerId === id) {
                this.activeServerId = null;
                this.devices = [];
                this.filteredDevices = [];
                this._renderDeviceList();
            }
            NCC.toast('Server deleted.', 'success');
            await this.loadServers();
        } catch(e) {
            NCC.toast(e.message, 'error');
        }
    },

    async testServer(id) {
        const res     = document.getElementById('sm-test-result');
        const testBtn = document.getElementById('btn-sm-test');
        const diagBtn = document.getElementById('btn-sm-diagnose');

        // Show loading state
        if (res) {
            res.className = 'small mt-2';
            res.innerHTML = '<span class="spinner-border spinner-border-sm me-1 text-primary"></span>Testing connection…';
            res.classList.remove('d-none');
        }
        if (testBtn) { testBtn.disabled = true; testBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Testing…'; }
        if (diagBtn) diagBtn.disabled = true;

        try {
            await NCC.api('/api/uisp.php?action=test_server', 'POST', { id });
            if (res) {
                res.className = 'small mt-2 text-success';
                res.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i>Connection successful.';
            }
            NCC.toast('Connection successful!', 'success');
        } catch(e) {
            if (res) {
                res.className = 'small mt-2 text-danger';
                res.innerHTML = `<i class="fa-solid fa-circle-xmark me-1"></i>${this.escape(e.message)}`;
            }
            NCC.toast('Test failed: ' + e.message, 'error');
        } finally {
            if (testBtn) { testBtn.disabled = false; testBtn.innerHTML = '<i class="fa-solid fa-plug me-1"></i>Test'; }
            if (diagBtn) diagBtn.disabled = false;
        }
    },

    async testServerFromModal() {
        const id = document.getElementById('sm-id').value;
        if (id) {
            await this.testServer(parseInt(id));
        } else {
            NCC.toast('Save the server first, then test the connection.', 'info');
        }
    },

    // Diagnose URL — probes multiple UISP API path formats and shows which one works
    async runDiagnose(fromModal = false) {
        const id = fromModal
            ? parseInt(document.getElementById('sm-id').value || '0')
            : this.activeServerId;

        if (!id) { NCC.toast('Save the server first.', 'warn'); return; }

        const res = document.getElementById('sm-test-result');
        if (res) {
            res.className = 'small mt-2';
            res.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Probing URL formats…';
        }

        try {
            const data = await NCC.api('/api/uisp.php?action=diagnose', 'POST', { id });

            let html = `<div class="mb-1 text-muted" style="font-size:0.75rem;">Probing from: <code>${this.escape(data.current_url)}</code></div>`;
            html += '<table style="font-size:0.75rem;width:100%;border-collapse:collapse;">';
            for (const r of data.results) {
                const icon  = r.ok ? '✓' : (r.status === 401 ? '🔑' : '✗');
                const color = r.ok ? '#28a745' : (r.status === 401 ? '#ffc107' : '#6c757d');
                html += `<tr style="border-bottom:1px solid #2d3139;">
                    <td style="padding:3px 6px;color:${color};font-weight:bold;">${icon}</td>
                    <td style="padding:3px 6px;"><code style="font-size:0.72rem;">${this.escape(r.base_url)}</code></td>
                    <td style="padding:3px 6px;color:${color};">${this.escape(r.note)}</td>
                </tr>`;
            }
            html += '</table>';

            if (data.recommended) {
                html += `<div class="mt-2">
                    <span class="text-success fw-bold">Working URL found: </span>
                    <code style="font-size:0.75rem;">${this.escape(data.recommended)}</code>
                    ${data.recommended !== data.current_url
                        ? `<button class="btn btn-xs btn-success ms-2" onclick="UISP.applyDiagnosedUrl(${id}, ${this.js(data.recommended)})">Apply & Save</button>`
                        : '<span class="text-muted ms-1">(already set)</span>'}
                </div>`;
            } else {
                html += `<div class="mt-2 text-danger">No working URL found. Check that UISP is reachable from this server and the API key is valid.</div>`;
            }

            if (res) {
                res.className = 'small mt-2';
                res.innerHTML = html;
            } else {
                // Called from the device list error area — open the manage modal with results
                this.openEditServerModal(id);
                setTimeout(() => {
                    const r2 = document.getElementById('sm-test-result');
                    if (r2) { r2.className = 'small mt-2'; r2.innerHTML = html; }
                }, 200);
            }

        } catch(e) {
            const msg = `Diagnose failed: ${e.message}`;
            if (res) { res.className = 'small mt-2 text-danger'; res.textContent = msg; }
            NCC.toast(msg, 'error');
        }
    },

    async applyDiagnosedUrl(id, url) {
        try {
            await NCC.api('/api/uisp.php?action=apply_url', 'POST', { id, api_url: url });
            NCC.toast('URL updated and cache cleared.', 'success');
            await this.loadServers();
            // If this is the active server, reload
            if (id === this.activeServerId) await this.loadDevices(true);
        } catch(e) {
            NCC.toast('Failed to apply URL: ' + e.message, 'error');
        }
    },

    openManageServersModal() {
        this._renderManageList();
        this._modal('manageServersModal').show();
    },

    // ── Persistent device hint (localStorage) ─────────────────────────────────
    // We store only a small metadata record (count + timestamps), NOT the full
    // device array. 34k devices × ~300 bytes ≈ 10 MB, which reliably exceeds the
    // browser's 5 MB localStorage quota and fails silently — leaving the cache
    // perpetually empty and forcing a PHP round-trip every single page load.
    //
    // Architecture after this fix:
    //   localStorage  → "is the PHP disk cache warm?" hint + device count for UI
    //   PHP disk cache → actual source of truth, always served on page load
    //   cron (30 min)  → the only thing that calls UISP API for device lists
    //
    // This guarantees fast loads (<10s from disk) even after overnight sessions,
    // because PHP now serves the disk cache regardless of TTL (see uisp.php).

    _devMetaKey() { return `ncc_uisp_${this.activeServerId}_meta`; },

    _devCacheGet() {
        if (!this.activeServerId) return null;
        try {
            const raw = localStorage.getItem(this._devMetaKey());
            if (!raw) return null;
            const d = JSON.parse(raw);
            return (d && d.cachedAt && d.fetchedAt) ? d : null;
        } catch(e) { return null; }
    },

    _devCacheSet(devices, sites, cachedAt, ttl) {
        if (!this.activeServerId) return;
        try {
            // Metadata only — never store the full device array in localStorage.
            localStorage.setItem(this._devMetaKey(), JSON.stringify({
                deviceCount: Array.isArray(devices) ? devices.length : 0,
                siteCount:   Array.isArray(sites)   ? sites.length   : 0,
                cachedAt:    cachedAt || null,
                fetchedAt:   Date.now(),
                ttl:         ttl || 1800,
            }));
        } catch(e) { /* storage unavailable — PHP disk cache is the fallback */ }
    },

    _devCacheClear(serverId) {
        try { localStorage.removeItem(`ncc_uisp_${serverId || this.activeServerId}_meta`); } catch(e) {}
        // Also clear the old _devices key if it exists from a previous version.
        try { localStorage.removeItem(`ncc_uisp_${serverId || this.activeServerId}_devices`); } catch(e) {}
    },

    // ── sessionStorage helpers (ephemeral per-session cache) ──────────────────
    // Used for stats queries and device-detail — short-lived, query-specific.
    // Key scheme: ncc_uisp_{serverId}_stats_{deviceId}_{hash} | _device_{id}

    _ssKey(suffix) { return `ncc_uisp_${this.activeServerId}_${suffix}`; },

    _ssGet(suffix) {
        try {
            const raw = sessionStorage.getItem(this._ssKey(suffix));
            return raw ? JSON.parse(raw) : null;
        } catch(e) { return null; }
    },

    _ssSet(suffix, value) {
        try { sessionStorage.setItem(this._ssKey(suffix), JSON.stringify(value)); } catch(e) {}
    },

    _ssClear(suffix) {
        try { sessionStorage.removeItem(this._ssKey(suffix)); } catch(e) {}
    },

    // Simple string hash for stats cache keys (avoids long keys from timestamps)
    _strHash(str) {
        let h = 0;
        for (let i = 0; i < str.length; i++) { h = Math.imul(31, h) + str.charCodeAt(i) | 0; }
        return (h >>> 0).toString(36);
    },

    // ── Server selection & device loading ────────────────────────────────────
    async setActiveServer(id, loadDevicesNow = true) {
        id = id ? parseInt(id) : null;
        this.activeServerId = id;
        this.saveSettings();

        const s = this.servers.find(x => x.id === id);
        const metaUrl = document.getElementById('server-meta-url');
        const metaEl  = document.getElementById('server-meta');
        const badge      = document.getElementById('devices-count-badge');
        const btnRef     = document.getElementById('btn-refresh-devices');
        const btnBrowse  = document.getElementById('btn-browse-devices');
        const btnAddDev  = document.getElementById('btn-add-device');
        const ageBadge   = document.getElementById('cache-age-badge');

        if (!s) {
            metaEl.classList.add('d-none');
            badge.classList.add('d-none');
            btnRef.classList.add('d-none');
            btnBrowse.classList.add('d-none');
            btnAddDev?.classList.add('d-none');
            ageBadge.classList.add('d-none');
            document.getElementById('server-status-badge').innerHTML = '';
            this.devices = [];
            this.filteredDevices = [];
            this._renderDeviceList();
            return;
        }

        metaUrl.textContent = s.api_url;
        metaEl.classList.remove('d-none');
        badge.classList.remove('d-none');
        btnRef.classList.remove('d-none');
        btnBrowse.classList.remove('d-none');
        btnAddDev?.classList.remove('d-none');

        if (loadDevicesNow) {
            await this.loadDevices(false);
        }
    },

    async loadDevices(forceRefresh = false) {
        if (!this.activeServerId) {
            NCC.toast('Select a UISP server first.', 'warn');
            return;
        }

        // ── Layer 1: localStorage metadata hint ───────────────────────────────
        // We no longer store the full device list in localStorage (10 MB > 5 MB quota).
        // The metadata record tells us the PHP disk cache was warm last time, so we can
        // show a "Loading N devices from cache…" message instead of a blank spinner.
        // Either way, we always fetch from PHP — which now serves the disk cache
        // regardless of TTL (only the cron calls UISP API for device lists).
        if (!forceRefresh) {
            const meta = this._devCacheGet();
            if (meta && meta.deviceCount > 0) {
                // Show a friendly count while the disk cache loads.
                const hint = document.getElementById('devices-total');
                if (hint) hint.textContent = meta.deviceCount.toLocaleString();
                const loadingText = document.getElementById('devices-loading-text');
                if (loadingText) loadingText.textContent =
                    `Loading ${meta.deviceCount.toLocaleString()} devices from cache…`;
            }
        }

        // ── Layer 2: PHP disk cache (fast, ~5s) then UISP API (slow, first load only) ──
        // PHP guarantees disk cache is served if it exists, so this is virtually
        // always a fast disk read — not a live UISP API call.
        const spinner = document.getElementById('devices-spinner');
        spinner.classList.remove('d-none');

        try {
            const url = forceRefresh
                ? `/api/uisp.php?action=list_devices&server_id=${this.activeServerId}&force=1`
                : `/api/uisp.php?action=list_devices&server_id=${this.activeServerId}`;

            const [devData, siteData] = await Promise.all([
                NCC.api(url),
                NCC.api(`/api/uisp.php?action=list_sites&server_id=${this.activeServerId}`)
                    .catch(() => ({ sites: [], cached_at: null })),
            ]);

            const cachedAt = devData.cached_at || null;

            // Persist metadata hint to localStorage (tiny — always fits within quota).
            this._devCacheSet(
                devData.devices || [],
                siteData.sites  || [],
                cachedAt,
                devData.ttl || 1800,
            );

            this._applyDeviceData(devData.devices || [], siteData.sites || [], cachedAt, devData.stale_error || null);

        } catch(e) {
            // On error, keep showing whatever is already in the device list — never blank it
            if (!this.devices.length) this._showDeviceLoadError(e.message);
            else NCC.toast('Device refresh failed: ' + e.message, 'warn');
        } finally {
            spinner.classList.add('d-none');
        }
    },

    _showDeviceLoadError(msg) {
        document.getElementById('server-status-badge').innerHTML =
            `<span class="badge bg-danger"><i class="fa-solid fa-circle-xmark me-1"></i>Error</span>`;
        document.getElementById('device-load-error-msg').textContent = msg;
        document.getElementById('device-load-error').classList.remove('d-none');
        document.getElementById('device-list').innerHTML =
            '<div class="text-center text-muted py-3 small">No devices loaded — see error above</div>';
        // Also log to toast briefly
        NCC.toast(msg.length > 120 ? msg.slice(0, 117) + '…' : msg, 'error');
    },

    _clearDeviceLoadError() {
        document.getElementById('device-load-error').classList.add('d-none');
        document.getElementById('device-load-error-msg').textContent = '';
    },

    // Applies loaded device+site data and updates all UI elements
    _applyDeviceData(devices, sites, cachedAt, staleError = null) {
        this._clearDeviceLoadError();
        this.devices = devices;
        this.sites   = sites;

        // Build site lookup map — O(sites), typically small
        this.siteMap = {};
        for (const site of this.sites) {
            const sid   = site.identification?.id   || site.id;
            const sname = site.identification?.name || site.name || sid;
            if (sid) this.siteMap[sid] = sname;
        }

        // Show count and search prompt immediately — visible in the current frame
        document.getElementById('devices-total').textContent = this.devices.length;
        document.getElementById('devices-count-badge').classList.remove('d-none');
        this._updateCacheAgeBadge(cachedAt, staleError);
        document.getElementById('server-status-badge').innerHTML =
            `<span class="badge bg-success"><i class="fa-solid fa-circle-check me-1"></i>${this.devices.length} devices</span>`;
        this.applySearch();

        // Defer the filter dropdown build — iterating 34k devices to collect unique
        // site names blocks the main thread. Yield first so the UI above renders,
        // then populate the dropdowns in the next task.
        setTimeout(() => this._populateSiteFilter(), 0);

        // Deep-link: auto-select a device passed via ?device_id= URL param
        if (this._pendingDeviceId) {
            const pid = this._pendingDeviceId;
            delete this._pendingDeviceId;
            const exists = devices.find(d => (d.identification?.id || d.id) === pid);
            if (exists) setTimeout(() => this.selectDevice(pid), 50);
        }
    },

    // Updates the "From cache · Xm ago" badge (green/yellow/orange/red based on age)
    _updateCacheAgeBadge(cachedAt, staleError = null) {
        const badge   = document.getElementById('cache-age-badge');
        const ageText = document.getElementById('cache-age-text');
        if (!cachedAt) { badge.classList.add('d-none'); return; }

        const ageS = Math.floor(Date.now() / 1000) - cachedAt;
        let label;
        if (ageS < 60)        label = 'just cached';
        else if (ageS < 3600) label = `cached ${Math.floor(ageS / 60)}m ago`;
        else                  label = `cached ${Math.floor(ageS / 3600)}h ago`;

        ageText.textContent = label;
        // Green <30m, yellow <2h, grey older
        // Green < 30m · Yellow < 2h · Orange < 8h · Red ≥ 8h (or any UISP error)
        const colorClass = staleError || ageS >= 28800 ? 'text-danger'
                         : ageS >= 7200  ? 'text-warning'
                         : ageS >= 1800  ? 'text-secondary'
                         : 'text-success';
        badge.className = 'small d-flex align-items-center gap-1 ' + colorClass;
        if (staleError) badge.title = 'UISP unreachable — showing cached data. Check NCC app logs.';
    },

    // Silent background refresh — called by the auto-poll or when sessionStorage is stale.
    // Never touches the visible device list — users keep seeing their current data.
    async _bgRefreshDevices() {
        if (!this.activeServerId) return;
        try {
            const [devData, siteData] = await Promise.all([
                NCC.api(`/api/uisp.php?action=list_devices&server_id=${this.activeServerId}`),
                NCC.api(`/api/uisp.php?action=list_sites&server_id=${this.activeServerId}`)
                    .catch(() => ({ sites: [] })),
            ]);
            this._devCacheSet(
                devData.devices || [],
                siteData.sites  || [],
                devData.cached_at || null,
                devData.ttl || 1800,
            );
            // Silently update the cache-age badge and device count
            this._updateCacheAgeBadge(devData.cached_at || null, devData.stale_error || null);
            if (devData.devices?.length) {
                document.getElementById('devices-total').textContent =
                    devData.devices.length.toLocaleString();
            }
        } catch(e) { /* silent — user is already looking at stale-but-valid data */ }
    },

    // Force refresh: fetches fresh from UISP (bypassing disk TTL), then updates
    // sessionStorage. We fetch-THEN-update rather than delete-then-fetch so the
    // disk cache is never left empty if the user navigates away mid-request.
    async forceRefresh() {
        if (!this.activeServerId) return;
        const btn = document.getElementById('btn-refresh-devices');
        btn.disabled = true;
        const spinner = document.getElementById('devices-spinner');
        spinner.classList.remove('d-none');
        try {
            const [devData, siteData] = await Promise.all([
                NCC.api(`/api/uisp.php?action=list_devices&server_id=${this.activeServerId}&force=1`),
                NCC.api(`/api/uisp.php?action=list_sites&server_id=${this.activeServerId}&force=1`)
                    .catch(() => ({ sites: [], cached_at: null })),
            ]);
            // Disk cache is now fresh — update localStorage metadata hint to match.
            this._devCacheSet(
                devData.devices || [],
                siteData.sites  || [],
                devData.cached_at || null,
                devData.ttl || 1800,
            );
            this._applyDeviceData(devData.devices || [], siteData.sites || [], devData.cached_at || null);
            if (devData.stale_error) {
                // UISP was down — PHP fell back to stale cache and returned it with an error flag
                NCC.toast('UISP unreachable — showing cached data. Error: ' + devData.stale_error, 'warn');
            }
        } catch(e) {
            NCC.toast('Refresh failed: ' + e.message + ' — Check NCC app logs for details.', 'error');
        } finally {
            btn.disabled = false;
            spinner.classList.add('d-none');
        }
    },

    _populateSiteFilter() {
        // Build a unique sorted site list from loaded devices
        const seen = new Set();
        const siteNames = [];
        for (const d of this.devices) {
            const sn = this._deviceSiteName(d);
            if (sn && !seen.has(sn)) { seen.add(sn); siteNames.push(sn); }
        }
        siteNames.sort((a, b) => a.localeCompare(b));

        const opts = '<option value="">All Sites</option>' +
            siteNames.map(n => `<option value="${this.escape(n)}">${this.escape(n)}</option>`).join('');

        // Populate both main filter and browse modal filter
        for (const selId of ['site-filter', 'browse-site']) {
            const sel = document.getElementById(selId);
            if (!sel) continue;
            const cur = sel.value;
            sel.innerHTML = opts;
            // Restore previous selection if it still exists
            if (cur) sel.value = cur;
        }
    },

    // ── Search / filter ───────────────────────────────────────────────────────
    applySearch() {
        const q      = document.getElementById('device-search').value.trim().toLowerCase();
        const site   = document.getElementById('site-filter').value.toLowerCase();
        const type   = document.getElementById('type-filter').value.toLowerCase();
        const status = document.getElementById('status-filter').value.toLowerCase();

        // If no server loaded, leave the "select a server" placeholder untouched
        if (!this.activeServerId) {
            this._renderDeviceList();
            return;
        }

        const hasFilter = q || site || type || status;

        if (!hasFilter) {
            // No active filter — show prompt to search or browse
            this.filteredDevices = [];
            document.getElementById('list-count').textContent = '0';
            document.getElementById('device-list').innerHTML =
                `<div class="text-center text-muted py-5 px-3 small" id="device-list-empty">
                    <i class="fa-solid fa-magnifying-glass fa-2x mb-3 d-block opacity-25"></i>
                    <div class="mb-1">Search to find devices, or</div>
                    <button class="btn btn-sm btn-outline-info mt-1" onclick="UISP.openBrowseModal()">
                        <i class="fa-solid fa-table-list me-1"></i>Browse All ${this.devices.length} Devices
                    </button>
                </div>`;
            return;
        }

        this.filteredDevices = this.devices.filter(d => {
            const name = (d.identification?.name || d.identification?.hostname || '').toLowerCase();
            const ip   = (d.ipAddress || d.identification?.ipAddress || '').toLowerCase();
            const sn   = this._deviceSiteName(d).toLowerCase();
            const dt   = (d.identification?.type || '').toLowerCase();
            const st   = (d.overview?.status || '').toLowerCase();

            if (q && !name.includes(q) && !ip.includes(q) && !sn.includes(q)) return false;
            if (site   && !sn.includes(site))  return false;
            if (type   && !dt.includes(type))  return false;
            if (status && !st.includes(status)) return false;
            return true;
        });

        document.getElementById('list-count').textContent = this.filteredDevices.length;
        this._renderDeviceList();
    },

    clearSearch() {
        document.getElementById('device-search').value = '';
        document.getElementById('site-filter').value   = '';
        document.getElementById('type-filter').value   = '';
        document.getElementById('status-filter').value = '';
        this.applySearch();
    },

    // ── Browse All Devices modal ───────────────────────────────────────────────
    openBrowseModal() {
        this._renderBrowseTable();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('browseModal')).show();
    },

    _renderBrowseTable() {
        const q      = (document.getElementById('browse-search')?.value  || '').trim().toLowerCase();
        const site   = (document.getElementById('browse-site')?.value    || '').toLowerCase();
        const type   = (document.getElementById('browse-type')?.value    || '').toLowerCase();
        const status = (document.getElementById('browse-status')?.value  || '').toLowerCase();

        // Filter
        let rows = this.devices.filter(d => {
            const name = (d.identification?.name || d.identification?.hostname || '').toLowerCase();
            const ip   = (d.ipAddress || d.identification?.ipAddress || '').toLowerCase();
            const sn   = this._deviceSiteName(d).toLowerCase();
            const dt   = (d.identification?.type || '').toLowerCase();
            const st   = (d.overview?.status || '').toLowerCase();

            if (q && !name.includes(q) && !ip.includes(q) && !sn.includes(q)) return false;
            if (site   && !sn.includes(site))  return false;
            if (type   && !dt.includes(type))  return false;
            if (status && !st.includes(status)) return false;
            return true;
        });

        // Sort
        const col = this._browseSortCol;
        const dir = this._browseSortDir === 'asc' ? 1 : -1;
        rows.sort((a, b) => {
            let av = '', bv = '';
            if (col === 'name')   { av = a.identification?.name || a.identification?.hostname || ''; bv = b.identification?.name || b.identification?.hostname || ''; }
            if (col === 'ip')     { av = a.ipAddress || a.identification?.ipAddress || ''; bv = b.ipAddress || b.identification?.ipAddress || ''; }
            if (col === 'site')   { av = this._deviceSiteName(a); bv = this._deviceSiteName(b); }
            if (col === 'type')   { av = a.identification?.type || a.identification?.model || ''; bv = b.identification?.type || b.identification?.model || ''; }
            if (col === 'status') { av = a.overview?.status || ''; bv = b.overview?.status || ''; }
            return dir * av.localeCompare(bv, undefined, { sensitivity: 'base' });
        });

        // Update sort icons
        for (const c of ['name','ip','site','type','status']) {
            const el = document.getElementById(`bsort-${c}`);
            if (!el) continue;
            if (c === col) {
                el.className = `fa-solid ${this._browseSortDir === 'asc' ? 'fa-sort-up' : 'fa-sort-down'} ms-1 text-primary`;
            } else {
                el.className = 'fa-solid fa-sort ms-1 opacity-25';
            }
        }

        const totalRows = rows.length;
        document.getElementById('browse-count').textContent = totalRows;

        if (!totalRows) {
            document.getElementById('browse-tbody').innerHTML =
                '<tr><td colspan="7" class="text-center text-muted py-4 small">No devices match the current filter.</td></tr>';
            return;
        }

        // Cap at 200 rendered rows — prevents DOM bloat with large result sets.
        // Users are expected to use search/filter to narrow down before browsing.
        const CAP = 200;
        const visible = rows.slice(0, CAP);
        const overflow = totalRows > CAP
            ? `<tr><td colspan="7" class="text-center py-2" style="font-size:.78rem;color:#8b949e;background:#1a1d23">
                 Showing ${CAP} of ${totalRows.toLocaleString()} — refine your search to see more
               </td></tr>` : '';

        document.getElementById('browse-tbody').innerHTML = visible.map(d => {
            const id      = d.identification?.id || '';
            const name    = d.identification?.name || d.identification?.hostname || id;
            const ip      = d.ipAddress || d.identification?.ipAddress || '—';
            const site    = this._deviceSiteName(d) || '—';
            const model   = d.identification?.model || d.identification?.type || '—';
            const status  = d.overview?.status || 'unknown';
            const lastSeen = d.overview?.lastSeen ? this._fmtRelTime(d.overview.lastSeen) : '—';
            const isActive = status === 'active';
            const dotColor = isActive ? '#28a745' : status === 'disconnected' ? '#ffc107' : '#dc3545';

            return `<tr onclick="UISP.browseSelectDevice(${this.js(id)})" style="cursor:pointer;">
                <td style="padding:6px;"><span class="status-dot" style="background:${dotColor};display:inline-block;"></span></td>
                <td style="padding:6px;" class="fw-medium">${this.escape(name)}</td>
                <td style="padding:6px;"><code style="font-size:0.8rem;">${this.escape(ip)}</code></td>
                <td style="padding:6px;">${this.escape(site)}</td>
                <td style="padding:6px;">${this.escape(model)}</td>
                <td style="padding:6px;"><span class="badge ${isActive ? 'bg-success' : 'bg-secondary'}" style="font-weight:400;">${this.escape(status)}</span></td>
                <td style="padding:6px;" class="text-muted">${lastSeen}</td>
            </tr>`;
        }).join('') + overflow;
    },

    browseSortBy(col) {
        if (this._browseSortCol === col) {
            this._browseSortDir = this._browseSortDir === 'asc' ? 'desc' : 'asc';
        } else {
            this._browseSortCol = col;
            this._browseSortDir = 'asc';
        }
        this._renderBrowseTable();
    },

    _browseClearFilters() {
        document.getElementById('browse-search').value = '';
        document.getElementById('browse-site').value   = '';
        document.getElementById('browse-type').value   = '';
        document.getElementById('browse-status').value = '';
        this._renderBrowseTable();
    },

    browseSelectDevice(id) {
        bootstrap.Modal.getInstance(document.getElementById('browseModal'))?.hide();
        // Find the device name and put it in the search box so the user can see it
        const d = this.devices.find(x => (x.identification?.id || '') === id);
        if (d) {
            const name = d.identification?.name || d.identification?.hostname || id;
            document.getElementById('device-search').value = name;
            this.applySearch();
        }
        // Select the device in the detail panel
        this.selectDevice(id);
    },

    // ── Device list — virtual scroll ──────────────────────────────────────────
    // Renders only the rows currently visible in the scroll viewport + a buffer,
    // keeping DOM node count at ~30 regardless of how many devices are loaded.
    // With 34k devices the naive approach creates 34k DOM nodes (hundreds of MB);
    // virtual scroll keeps memory flat no matter how large the list grows.
    _vl: { rowH: 60, buf: 8, pending: false, bound: false, inited: false },

    _renderDeviceList() {
        const el = document.getElementById('device-list');

        if (!this.activeServerId) {
            el.innerHTML = '<div class="text-center text-muted py-5 px-3">' +
                '<i class="fa-solid fa-tower-broadcast fa-2x mb-2 d-block opacity-25"></i>' +
                'Select a UISP server above to load devices</div>';
            document.getElementById('list-count').textContent = '0';
            this._vl.inited = false;
            return;
        }

        if (!this.filteredDevices.length) {
            el.innerHTML = '<div class="text-center text-muted py-4 px-3 small">' +
                (this.devices.length ? 'No devices match the current filter.' : 'No devices found on this server.') +
                '</div>';
            document.getElementById('list-count').textContent = '0';
            this._vl.inited = false;
            return;
        }

        document.getElementById('list-count').textContent = this.filteredDevices.length;

        // Set up the virtual list container once; reuse on subsequent renders.
        if (!this._vl.inited) {
            el.innerHTML = '<div id="dlv-inner" style="box-sizing:border-box"></div>';
            if (!this._vl.bound) {
                el.addEventListener('scroll', () => this._vlistRender(), { passive: true });
                this._vl.bound = true;
            }
            this._vl.inited = true;
        }
        // Reset scroll position whenever the filtered set changes.
        el.scrollTop = 0;
        this._vlistRender();
    },

    // Renders only the visible slice of filteredDevices.
    // Called on scroll (passive) and throttled to one render per animation frame.
    _vlistRender() {
        if (this._vl.pending) return;
        this._vl.pending = true;
        requestAnimationFrame(() => {
            this._vl.pending = false;
            const container = document.getElementById('device-list');
            const inner     = document.getElementById('dlv-inner');
            if (!container || !inner || !this.filteredDevices.length) return;

            const { rowH, buf } = this._vl;
            const total   = this.filteredDevices.length;
            const scrollT = container.scrollTop;
            const viewH   = container.clientHeight || 600;

            const start = Math.max(0, Math.floor(scrollT / rowH) - buf);
            const end   = Math.min(total, Math.ceil((scrollT + viewH) / rowH) + buf);

            inner.style.paddingTop    = (start * rowH) + 'px';
            inner.style.paddingBottom = (Math.max(0, total - end) * rowH) + 'px';

            inner.innerHTML = this.filteredDevices.slice(start, end).map(d => {
                const id       = d.identification?.id || '';
                const name     = d.identification?.name || d.identification?.hostname || id;
                const ip       = d.ipAddress || d.identification?.ipAddress || '—';
                const model    = d.identification?.model || d.identification?.type || '';
                const site     = this._deviceSiteName(d);
                const status   = d.overview?.status || 'unknown';
                const uptime   = d.overview?.uptime;
                const lastSeen = d.overview?.lastSeen;
                const isActive = status === 'active';
                const isSel    = id === this.selectedDeviceId;

                return `<div class="device-row px-3 py-2 border-bottom d-flex align-items-start gap-2${isSel ? ' device-row-selected' : ''}"
                             onclick="UISP.selectDevice(${this.js(id)})"
                             style="cursor:pointer;min-height:${this._vl.rowH}px;box-sizing:border-box" id="drow-${this.escape(id)}">
                    <div class="mt-1 flex-shrink-0">
                        <span class="status-dot" style="background:${isActive ? '#28a745' : status === 'disconnected' ? '#ffc107' : '#dc3545'}"></span>
                    </div>
                    <div class="flex-grow-1 min-width-0">
                        <div class="fw-bold text-truncate" style="font-size:0.85rem">${this.escape(name)}</div>
                        <div class="text-muted d-flex flex-wrap gap-2" style="font-size:0.75rem">
                            <span><i class="fa-solid fa-network-wired me-1 opacity-50"></i>${this.escape(ip)}</span>
                            ${site  ? `<span><i class="fa-solid fa-location-dot me-1 opacity-50"></i>${this.escape(site)}</span>` : ''}
                            ${model ? `<span class="opacity-75">${this.escape(model)}</span>` : ''}
                        </div>
                    </div>
                    <div class="flex-shrink-0 text-end" style="font-size:0.7rem">
                        ${lastSeen ? `<div class="text-muted">${this._fmtRelTime(lastSeen)}</div>` : ''}
                        ${uptime   ? `<div class="text-muted">${this._fmtUptime(uptime)}</div>`   : ''}
                    </div>
                </div>`;
            }).join('');
        });
    },

    _deviceSiteName(d) {
        // Try different UISP API versions for site name
        if (d.identification?.site?.name) return d.identification.site.name;
        if (d.site?.name) return d.site.name;
        const sid = d.identification?.site?.id || d.site?.id;
        if (sid && this.siteMap[sid]) return this.siteMap[sid];
        return '';
    },

    // ── Device selection & overview ───────────────────────────────────────────
    async selectDevice(deviceId) {
        // Deselect previous row highlight
        if (this.selectedDeviceId) {
            document.getElementById(`drow-${this.selectedDeviceId}`)?.classList.remove('device-row-selected');
        }

        this.selectedDeviceId = deviceId;
        document.getElementById(`drow-${deviceId}`)?.classList.add('device-row-selected');

        // Show detail panel
        document.getElementById('no-device-msg').classList.add('d-none');
        document.getElementById('device-content').classList.remove('d-none');

        // Reset history state
        this.histData  = null;
        this._histShowState('idle');

        // Look up device type from already-loaded list so get_device/get_stations
        // can use the correct model-specific endpoint.
        const listEntry = this.devices.find(x => (x.identification?.id || '') === deviceId);
        this.selectedDeviceType     = (listEntry?.identification?.type        || '').toLowerCase() || null;
        this.selectedDeviceSiteType = (listEntry?.identification?.site?.type  || '').toLowerCase() || null;

        // Reset wireless stats state
        this.stationsLoaded       = false;
        this.selectedDeviceDetail = null;
        document.getElementById('ws-loading').classList.add('d-none');
        document.getElementById('ws-none').classList.add('d-none');
        document.getElementById('ws-error').classList.add('d-none');
        document.getElementById('ws-table-wrap').classList.add('d-none');
        document.getElementById('ws-count-badge').textContent = '— stations';
        document.getElementById('ws-count-badge').className = 'badge bg-secondary';
        document.getElementById('ws-cache-time').textContent = '';

        // Reset fiber stats state
        this.fiberLoaded = false;
        document.getElementById('fs-content').innerHTML = '';
        document.getElementById('fs-error').classList.add('d-none');
        document.getElementById('fs-loading').classList.add('d-none');

        // Reset service package state
        this.serviceLoaded = false;
        document.getElementById('sp-content').innerHTML = '';
        document.getElementById('sp-error').classList.add('d-none');
        document.getElementById('sp-loading').classList.add('d-none');

        // Show/hide tabs based on device type
        this._updateTabVisibility();

        // Switch to overview tab
        this.switchTab('overview');
        await this._loadDeviceOverview(deviceId);
    },

    async _loadDeviceOverview(deviceId) {
        document.getElementById('overview-content').innerHTML = '';
        document.getElementById('overview-loading').classList.remove('d-none');

        try {
            // Check sessionStorage first (5-min shadow of the PHP device-detail cache)
            const ssKey = `detail_${deviceId}`;
            const ss    = this._ssGet(ssKey);
            let device;

            if (ss && ss.device && (Date.now() - (ss.fetchedAt || 0)) < 300000) {
                device = ss.device;
            } else {
                const data = await NCC.api(
                    `/api/uisp.php?action=get_device&server_id=${this.activeServerId}&device_id=${encodeURIComponent(deviceId)}`
                );
                device = data.device;
                this._ssSet(ssKey, { device, fetchedAt: Date.now() });
            }

            const d = device;
            this.selectedDeviceDetail = d; // share with Wireless Stats tab

            // Update detail panel header
            const name = d.identification?.name || d.identification?.hostname || deviceId;
            const status = d.overview?.status || 'unknown';
            const isActive = status === 'active';

            document.getElementById('detail-header-title').innerHTML =
                `<span class="status-dot me-2" style="background:${isActive ? '#28a745' : '#dc3545'}"></span>
                 <i class="fa-solid fa-microchip me-2"></i>${this.escape(name)}`;

            document.getElementById('detail-header-badges').innerHTML =
                `<span class="badge ${isActive ? 'bg-success' : 'bg-danger'} ms-1">${this.escape(status)}</span>`;

            this._renderOverview(d);
            // Load backups asynchronously — don't block overview rendering
            this._loadBackups(deviceId);

        } catch(e) {
            document.getElementById('overview-content').innerHTML =
                `<div class="alert alert-warning small py-2"><i class="fa-solid fa-triangle-exclamation me-1"></i>${this.escape(e.message)}</div>`;
        } finally {
            document.getElementById('overview-loading').classList.add('d-none');
        }
    },

    _renderOverview(d) {
        const ident    = d.identification  || {};
        const overview = d.overview        || {};
        const wireless = d.wireless        || {};
        const ethernet = d.ethernet        || {};
        const meta     = d.meta            || {};

        const rows = [];

        const row = (label, value, code = false) => {
            if (value === undefined || value === null || value === '') return '';
            return `<tr>
                <td class="text-muted" style="width:40%;white-space:nowrap;">${label}</td>
                <td>${code ? `<code>${this.escape(String(value))}</code>` : this.escape(String(value))}</td>
            </tr>`;
        };

        const ip = d.ipAddress || ident.ipAddress || '';

        let html = '<div class="row g-3">';

        // ── Identity card ──
        html += `<div class="col-md-6"><div class="ncc-card h-100">
            <div class="ncc-card-header"><span><i class="fa-solid fa-id-card me-2"></i>Identity</span></div>
            <div class="ncc-card-body p-0"><table class="table table-sm small mb-0 overview-table">
                ${row('Name',           ident.name || ident.hostname)}
                ${row('IP Address',     ip, true)}
                ${row('MAC Address',    ident.mac, true)}
                ${row('Model',          ident.model)}
                ${row('Device Type',    ident.type)}
                ${row('Platform',       ident.platform)}
                ${row('Firmware',       ident.firmwareVersion, true)}
                ${(() => {
                    const siteName = this._deviceSiteName(d);
                    const siteId   = d.identification?.site?.id || d.site?.id;
                    const devId    = d.identification?.id || d.id || '';
                    if (!siteName && !devId) return '';
                    const explorerLink = siteId
                        ? ` <a href="/uispSites.php?server_id=${this.activeServerId}&site_id=${encodeURIComponent(siteId)}" class="ms-1 text-muted" title="Open in Site Explorer" style="font-size:.75em"><i class="fa-solid fa-map-location-dot"></i></a>`
                        : '';
                    const devNameRaw = d.identification?.name || d.identification?.hostname || devId;
                    const reassignBtn = devId
                        ? ` <button class="btn btn-xs btn-outline-secondary ms-1 py-0 px-1" style="font-size:.7em;line-height:1.4" title="Move to different site" onclick="UISP.openReassignSiteModal(${this.js(devId)}, ${this.js(devNameRaw)})"><i class="fa-solid fa-right-left"></i></button>`
                        : '';
                    const displayName = siteName ? this.escape(siteName) : '<span class="text-muted fst-italic">Unassigned</span>';
                    return `<tr><td class="text-muted">Site</td><td>${displayName}${explorerLink}${reassignBtn}</td></tr>`;
                })()}
                ${row('Device ID',      ident.id, true)}
            </table></div></div></div>`;

        // ── Status / Overview card ──
        const lastSeen = overview.lastSeen ? new Date(overview.lastSeen).toLocaleString() : '';
        html += `<div class="col-md-6"><div class="ncc-card h-100">
            <div class="ncc-card-header"><span><i class="fa-solid fa-circle-info me-2"></i>Status</span></div>
            <div class="ncc-card-body p-0"><table class="table table-sm small mb-0 overview-table">
                ${row('Status',         overview.status)}
                ${row('Uptime',         overview.uptime     ? this._fmtUptime(overview.uptime) : '')}
                ${row('CPU',            overview.cpu        !== undefined ? overview.cpu + '%' : '')}
                ${row('RAM',            overview.ram        !== undefined ? overview.ram + '%' : '')}
                ${row('Last Seen',      lastSeen)}
                ${row('TX',            overview.tx         !== undefined ? this._fmtBps(overview.tx) : '')}
                ${row('RX',            overview.rx         !== undefined ? this._fmtBps(overview.rx) : '')}
            </table></div></div></div>`;

        // ── Wireless card (if wireless device) ──
        const w = wireless;
        if (w && Object.keys(w).length > 0) {
            html += `<div class="col-md-6"><div class="ncc-card h-100">
                <div class="ncc-card-header"><span><i class="fa-solid fa-wifi me-2"></i>Wireless</span></div>
                <div class="ncc-card-body p-0"><table class="table table-sm small mb-0 overview-table">
                    ${row('Mode',           w.mode)}
                    ${row('Frequency',      w.frequency !== undefined ? w.frequency + ' MHz' : '')}
                    ${row('Channel Width',  w.channelWidth !== undefined ? w.channelWidth + ' MHz' : '')}
                    ${row('SSID',           w.ssid)}
                    ${row('Security',       w.security)}
                    ${row('Signal',         w.signal    !== undefined ? w.signal + ' dBm' : '')}
                    ${row('Noise Floor',    w.noiseFloor !== undefined ? w.noiseFloor + ' dBm' : '')}
                    ${row('TX Capacity',    w.txCapacity !== undefined ? w.txCapacity.toFixed(1) + ' Mbps' : '')}
                    ${row('RX Capacity',    w.rxCapacity !== undefined ? w.rxCapacity.toFixed(1) + ' Mbps' : '')}
                    ${row('CCQ',            w.ccq !== undefined ? w.ccq + '%' : '')}
                    ${row('TX Power',       w.txPower !== undefined ? w.txPower + ' dBm' : '')}
                    ${row('SSID',           w.ssid)}
                    ${row('Encryption',     w.encryption)}
                    ${row('AP MAC',         w.apMac, true)}
                    ${row('Distance',       w.distance !== undefined ? w.distance + ' m' : '')}
                    ${row('Clients',        w.stationsCount !== undefined ? w.stationsCount : '')}
                </table></div></div></div>`;
        }

        // ── Ethernet / interfaces ──
        if (d.interfaces && d.interfaces.length > 0) {
            const ifRows = d.interfaces.map(iface =>
                row(iface.identification?.name || iface.name || '?',
                    `${iface.status?.plugged ? '🟢 connected' : '⚫ disconnected'}${iface.status?.speed ? ' · ' + iface.status.speed + ' Mbps' : ''}`
                )
            ).join('');
            if (ifRows) {
                html += `<div class="col-md-6"><div class="ncc-card h-100">
                    <div class="ncc-card-header"><span><i class="fa-solid fa-ethernet me-2"></i>Interfaces</span></div>
                    <div class="ncc-card-body p-0"><table class="table table-sm small mb-0 overview-table">${ifRows}</table></div>
                </div></div>`;
            }
        }

        html += '</div>';

        // Backup section container — populated asynchronously after this render
        html += `<div id="device-backups-section" class="mt-3"></div>`;

        document.getElementById('overview-loading').classList.add('d-none');
        document.getElementById('overview-content').innerHTML = html;
    },

    // ── Device config backups ─────────────────────────────────────────────────

    async _loadBackups(deviceId, force = false) {
        const section = document.getElementById('device-backups-section');
        if (!section) return;

        section.innerHTML =
            `<div class="d-flex align-items-center gap-2 mb-2">
                <span class="fw-semibold small text-muted">
                    <i class="fa-solid fa-box-archive me-1"></i>Configuration Backups
                </span>
                <span class="spinner-border spinner-border-sm text-secondary ms-1" style="width:.7rem;height:.7rem;border-width:2px"></span>
            </div>`;

        try {
            const url = `/api/uisp.php?action=get_backups&server_id=${this.activeServerId}`
                      + `&device_id=${encodeURIComponent(deviceId)}`
                      + (force ? '&force=1' : '');
            const data = await NCC.api(url);
            // Guard: user may have switched devices while this was in-flight
            if (deviceId !== this.selectedDeviceId) return;
            this._renderBackups(data.backups || [], deviceId);
        } catch(e) {
            if (deviceId !== this.selectedDeviceId) return;
            const sec = document.getElementById('device-backups-section');
            if (sec) sec.innerHTML =
                `<div class="d-flex align-items-center gap-2 mb-1">
                    <span class="fw-semibold small text-muted"><i class="fa-solid fa-box-archive me-1"></i>Configuration Backups</span>
                </div>
                <div class="alert alert-warning py-2 small mb-0">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i>${this.escape(e.message)}
                </div>`;
        }
    },

    _renderBackups(backups, deviceId) {
        const section = document.getElementById('device-backups-section');
        if (!section) return;

        const fmtFw = fw => fw ? `${fw.major}.${fw.minor}.${fw.patch}` : '—';
        const fmtTs = iso => {
            const d = new Date(iso);
            return isNaN(d) ? iso : d.toLocaleString(undefined, {
                month:'short', day:'numeric', year:'numeric',
                hour:'2-digit', minute:'2-digit'
            });
        };
        const typeBadge = t => t === 'cfg'
            ? `<span class="badge bg-secondary fw-normal" title="Manually uploaded config file">cfg</span>`
            : `<span class="badge bg-primary fw-normal" title="Auto-backup from device">auto</span>`;

        let html =
            `<div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                <span class="fw-semibold small text-muted">
                    <i class="fa-solid fa-box-archive me-1"></i>Configuration Backups
                    <span class="badge bg-secondary ms-1 fw-normal">${backups.length}</span>
                </span>
                <div class="ms-auto d-flex gap-1 align-items-center flex-wrap">
                    <button class="btn btn-xs btn-outline-success" onclick="UISP.createBackup()"
                            id="btn-create-backup" title="Trigger a new backup on this device">
                        <i class="fa-solid fa-plus me-1"></i>Create Backup
                    </button>
                    <label class="btn btn-xs btn-outline-secondary mb-0" title="Upload a backup file to UISP's archive">
                        <i class="fa-solid fa-upload me-1"></i>Upload
                        <input type="file" id="backup-upload-input" style="display:none"
                               onchange="UISP.uploadBackup(this)">
                    </label>
                    <button class="btn btn-xs btn-outline-secondary"
                            onclick="UISP._loadBackups(UISP.selectedDeviceId, true)"
                            title="Refresh backup list">
                        <i class="fa-solid fa-rotate-right"></i>
                    </button>
                </div>
            </div>`;

        if (!backups.length) {
            html += `<div class="text-muted small py-2">
                <i class="fa-solid fa-inbox me-1 opacity-50"></i>No backups stored for this device.
            </div>`;
            section.innerHTML = html;
            return;
        }

        html += `<div class="table-responsive">
            <table class="table table-sm table-hover small mb-0" style="font-size:0.8rem;">
                <thead class="text-muted">
                    <tr>
                        <th>Date / Time</th>
                        <th>Firmware</th>
                        <th>Type</th>
                        <th>Note</th>
                        <th style="width:60px"></th>
                    </tr>
                </thead>
                <tbody>`;

        for (const b of backups) {
            const pinIcon = b.pinned
                ? `<i class="fa-solid fa-thumbtack text-warning ms-1" title="Pinned"></i>` : '';
            const note = b.note ? `<span class="text-muted">${this.escape(b.note)}</span>` : '—';
            const dlUrl = `/api/uisp.php?action=download_backup`
                + `&server_id=${this.activeServerId}`
                + `&device_id=${encodeURIComponent(deviceId)}`
                + `&backup_id=${encodeURIComponent(b.id)}`
                + `&filename=${encodeURIComponent(b.filename || 'backup')}`
                + `&extension=${encodeURIComponent(b.extension || 'tar.gz')}`;

            html += `<tr>
                <td class="text-nowrap">${this.escape(fmtTs(b.timestamp))}${pinIcon}</td>
                <td class="text-muted">${this.escape(fmtFw(b.firmwareVersion))}</td>
                <td>${typeBadge(b.type)}</td>
                <td>${note}</td>
                <td>
                    <a href="${dlUrl}" class="btn btn-xs btn-outline-primary" download
                       title="Download ${this.escape(b.filename + '.' + (b.extension || 'tar.gz'))}">
                        <i class="fa-solid fa-download"></i>
                    </a>
                </td>
            </tr>`;
        }

        html += `</tbody></table></div>`;
        section.innerHTML = html;
    },

    async createBackup() {
        const btn = document.getElementById('btn-create-backup');
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Creating…'; }
        try {
            await NCC.api('/api/uisp.php?action=create_backup', 'POST', {
                server_id: this.activeServerId,
                device_id: this.selectedDeviceId,
            });
            NCC.toast('Backup created.', 'success');
            await this._loadBackups(this.selectedDeviceId, true);
        } catch(e) {
            NCC.toast('Create backup failed: ' + e.message, 'error');
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-plus me-1"></i>Create Backup'; }
        }
    },

    async uploadBackup(input) {
        if (!input.files?.length) return;
        const file = input.files[0];
        input.value = ''; // reset so same file can be re-selected

        const fd = new FormData();
        fd.append('server_id', this.activeServerId);
        fd.append('device_id', this.selectedDeviceId);
        fd.append('file', file);

        NCC.toast('Uploading backup…', 'info');
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content
                      || window._NCC_CSRF || '';
            const resp = await fetch('/api/uisp.php?action=upload_backup', {
                method: 'POST',
                headers: { 'X-CSRF-Token': csrf },
                body: fd,
            });
            const data = await resp.json();
            if (!resp.ok || data.error) throw new Error(data.error || `HTTP ${resp.status}`);
            NCC.toast('Backup uploaded.', 'success');
            await this._loadBackups(this.selectedDeviceId, true);
        } catch(e) {
            NCC.toast('Upload failed: ' + e.message, 'error');
        }
    },

    // ── Tab switching ─────────────────────────────────────────────────────────
    switchTab(tab) {
        this.activeTab = tab;

        document.querySelectorAll('#detail-tabs .nav-link').forEach(a => {
            a.classList.toggle('active', a.dataset.tab === tab);
        });

        document.getElementById('tab-overview').classList.toggle('d-none', tab !== 'overview');
        document.getElementById('tab-wireless').classList.toggle('d-none', tab !== 'wireless');
        document.getElementById('tab-fiber').classList.toggle('d-none',    tab !== 'fiber');
        document.getElementById('tab-service').classList.toggle('d-none',  tab !== 'service');
        document.getElementById('tab-history').classList.toggle('d-none',  tab !== 'history');

        // Lazy-load on first open for this device
        if (tab === 'wireless' && !this.stationsLoaded) this.loadStations();
        if (tab === 'fiber'    && !this.fiberLoaded)    this.loadFiberStats();
        if (tab === 'service'  && !this.serviceLoaded)  this.loadServicePackage();
    },

    // Show/hide Wireless and Fiber tabs based on device type.
    // Also manages which Historical Data metric group buttons are available and
    // resets histMetricGroup if the current selection is invalid for this device type.
    _updateTabVisibility() {
        const type = (this.selectedDeviceType || '').toLowerCase();
        const WIRELESS    = new Set(['airmax', 'airfiber', 'wave', 'ltu', 'uap']);
        const FIBER       = new Set(['olt', 'onu', 'gpon']);
        // OLT aggregate stats have no signal/remoteSignal — optical power is per-ONU only
        const FIBER_OPTIC = new Set(['onu', 'gpon']);
        const NO_EXTRA    = new Set(['blackbox', 'epower', 'eswitch', 'toughswitch', 'router', 'switch']);

        // Unknown type → show wireless (graceful default; wireless tab handles no-data case)
        const showWireless = !NO_EXTRA.has(type) && !FIBER.has(type);
        const showFiber    = FIBER.has(type);
        const showOpticalMg = FIBER_OPTIC.has(type); // Optical Power metric group (ONU/GPON only)

        // ── Tab nav items ───────────────────────────────────────────────────
        const wLi  = document.querySelector('#detail-tabs [data-tab="wireless"]')?.closest('li');
        const fLi  = document.querySelector('#detail-tabs [data-tab="fiber"]')?.closest('li');
        const spLi = document.querySelector('#detail-tabs [data-tab="service"]')?.closest('li');
        if (wLi)  wLi.classList.toggle('d-none', !showWireless);
        if (fLi)  fLi.classList.toggle('d-none', !showFiber);
        // Service Package tab: shown only for subscriber (endpoint) sites
        if (spLi) spLi.classList.toggle('d-none', this.selectedDeviceSiteType !== 'endpoint');

        // ── Historical data metric group buttons ────────────────────────────
        const signalBtn  = document.querySelector('#metric-group-buttons [data-mg="wireless"]');
        const fiberMgBtn = document.querySelector('#metric-group-buttons [data-mg="fiber"]');
        if (signalBtn)  signalBtn.classList.toggle('d-none', !showWireless);
        if (fiberMgBtn) fiberMgBtn.classList.toggle('d-none', !showOpticalMg);

        // Auto-reset histMetricGroup if the selected group is no longer valid
        if (!showWireless && this.histMetricGroup === 'wireless') {
            this.setMetricGroup(showOpticalMg ? 'fiber' : 'traffic');
        } else if (!showOpticalMg && this.histMetricGroup === 'fiber') {
            this.setMetricGroup(showWireless ? 'wireless' : 'traffic');
        }
    },

    // ── Service Package tab ───────────────────────────────────────────────────

    async loadServicePackage(force = false) {
        const deviceId = this.selectedDeviceId;
        const siteId   = this.devices.find(x => x.identification?.id === deviceId)
                                     ?.identification?.site?.id;
        if (!siteId) {
            document.getElementById('sp-error').textContent =
                'Site ID not available — try Force Refresh to reload device list.';
            document.getElementById('sp-error').classList.remove('d-none');
            return;
        }

        document.getElementById('sp-loading').classList.remove('d-none');
        document.getElementById('sp-error').classList.add('d-none');
        document.getElementById('sp-content').innerHTML = '';

        const params = new URLSearchParams({
            server_id: this.activeServerId,
            site_id:   siteId,
            ...(force ? { force: '1' } : {}),
        });

        try {
            const [siteData, plansData] = await Promise.all([
                NCC.api(`/api/uisp.php?action=get_site_service&${params}`),
                NCC.api(`/api/uisp.php?action=get_service_plans&server_id=${this.activeServerId}${force ? '&force=1' : ''}`),
            ]);
            if (deviceId !== this.selectedDeviceId) return; // device changed mid-flight
            this.serviceLoaded = true;
            document.getElementById('sp-loading').classList.add('d-none');
            this._renderServicePackage(siteData, plansData, siteId);
        } catch(e) {
            if (deviceId !== this.selectedDeviceId) return;
            document.getElementById('sp-loading').classList.add('d-none');
            document.getElementById('sp-error').textContent = e.message;
            document.getElementById('sp-error').classList.remove('d-none');
        }
    },

    _renderServicePackage(site, plans, siteId) {
        const q    = site.qos   || {};
        const ucrm = site.ucrm  || {};
        const client  = ucrm.client  || {};
        const service = ucrm.service || {};

        const fmtMbps  = bps => bps != null ? (bps / 1_000_000).toFixed(1) : '—';
        const fmtBurst = b   => b   != null ? Math.round(b / 1024) + ' kB'  : '—';
        const statusLabels = { 0:'Prepared', 1:'Active', 2:'Ended', 3:'Suspended', 4:'Prepared (blocked)', 5:'Obsolete' };
        const statusBadge  = s => {
            const label = statusLabels[s] ?? `Status ${s}`;
            const cls   = s === 1 ? 'success' : s === 3 ? 'warning' : 'secondary';
            return `<span class="badge bg-${cls} fw-normal">${this.escape(label)}</span>`;
        };

        // Current service plan (match by tariffId from ucrm)
        const currentPlanId = String(service.tariffId ?? '');
        const currentPlan   = (plans.plans || []).find(p => String(p.id) === currentPlanId);

        // ── Current service card ──────────────────────────────────────────────
        let html = `<div class="row g-3">`;

        // Service info (left card)
        html += `
        <div class="col-md-6">
            <div class="ncc-card h-100">
                <div class="ncc-card-title">
                    <i class="fa-solid fa-user me-1 opacity-75"></i>Current Service
                </div>
                <table class="table table-sm small mb-0">
                    <tbody>
                        <tr><td class="text-muted" style="width:40%">Client</td>
                            <td>${this.escape(client.name || '—')}
                                ${client.id ? `<span class="text-muted ms-1">#${this.escape(String(client.id))}</span>` : ''}</td></tr>
                        <tr><td class="text-muted">Plan</td>
                            <td>${this.escape(service.name || (currentPlan?.name || '—'))}</td></tr>
                        <tr><td class="text-muted">Status</td>
                            <td>${service.status != null ? statusBadge(service.status) : '—'}</td></tr>
                        <tr><td class="text-muted">TS Override</td>
                            <td>${service.trafficShapingOverrideEnabled
                                ? '<span class="badge bg-warning fw-normal">Active</span>'
                                : '<span class="text-muted">Off</span>'}</td></tr>
                        ${currentPlan?.downloadSpeed != null ? `
                        <tr><td class="text-muted">Plan DL</td>
                            <td>${this.escape(String(currentPlan.downloadSpeed))} Mbps</td></tr>
                        <tr><td class="text-muted">Plan UL</td>
                            <td>${this.escape(String(currentPlan.uploadSpeed))} Mbps</td></tr>` : ''}
                    </tbody>
                </table>
            </div>
        </div>`;

        // QoS info (right card)
        html += `
        <div class="col-md-6">
            <div class="ncc-card h-100">
                <div class="ncc-card-title">
                    <i class="fa-solid fa-gauge-high me-1 opacity-75"></i>Active QoS
                    ${q.enabled === true  ? '<span class="badge bg-success ms-2 fw-normal">Enabled</span>'
                     : q.enabled === false ? '<span class="badge bg-secondary ms-2 fw-normal">Disabled</span>'
                     : ''}
                </div>
                <table class="table table-sm small mb-0">
                    <tbody>
                        <tr><td class="text-muted" style="width:50%">Download</td>
                            <td>${fmtMbps(q.downloadSpeed)} Mbps</td></tr>
                        <tr><td class="text-muted">Upload</td>
                            <td>${fmtMbps(q.uploadSpeed)} Mbps</td></tr>
                        <tr><td class="text-muted">DL Burst</td>
                            <td>${fmtBurst(q.downloadBurstSize)}</td></tr>
                        <tr><td class="text-muted">UL Burst</td>
                            <td>${fmtBurst(q.uploadBurstSize)}</td></tr>
                        ${q.aggregation != null ? `
                        <tr><td class="text-muted">Aggregation</td>
                            <td>${this.escape(String(q.aggregation))}</td></tr>` : ''}
                    </tbody>
                </table>
            </div>
        </div>`;

        html += `</div>`;  // /row

        // ── Change Service Plan ───────────────────────────────────────────────
        html += `<div class="ncc-card mt-3">
            <div class="ncc-card-title">
                <i class="fa-solid fa-arrow-right-arrow-left me-1 opacity-75"></i>Change Service Plan
            </div>`;

        if (!plans.has_crm_key) {
            html += `<div class="alert alert-warning py-2 small mb-2">
                <i class="fa-solid fa-key me-1"></i>
                Configure a <strong>CRM API key</strong> in server settings to enable plan changes.
                Plans available for reference only.
            </div>`;
        }

        // Plan select — one option per enabled period so period ID is embedded in the DOM.
        // Plans with multiple enabled periods (e.g. monthly / yearly) get one row each.
        const planOpts = (plans.plans || []).flatMap(p => {
            const speedInfo = p.downloadSpeed != null
                ? ` — ${this.escape(String(p.downloadSpeed))}↓ / ${this.escape(String(p.uploadSpeed))}↑ Mbps` : '';
            if (!p.periods || !p.periods.length) {
                // NMS fallback or no periods — period ID unknown, disable apply
                const sel = String(p.id) === currentPlanId ? ' selected' : '';
                return [`<option value="${this.escape(String(p.id))}" data-period-id=""${sel}>${this.escape(p.name)}${speedInfo}</option>`];
            }
            return p.periods.map(per => {
                const periodLabel = p.periods.length > 1
                    ? ` — ${per.period} month${per.period !== 1 ? 's' : ''}${per.price != null ? ` — $${parseFloat(per.price).toFixed(2)}` : ''}`
                    : (per.price != null ? ` — $${parseFloat(per.price).toFixed(2)}` : '');
                const sel = String(p.id) === currentPlanId ? ' selected' : '';
                return `<option value="${this.escape(String(p.id))}" data-period-id="${this.escape(String(per.id))}"${sel}>${this.escape(p.name)}${speedInfo}${periodLabel}</option>`;
            });
        }).join('');

        html += `<div class="d-flex gap-2 align-items-end flex-wrap">
            <div style="min-width:220px;flex:1">
                <label class="form-label small text-muted mb-1">Service Plan</label>
                <select id="sp-plan-select" class="form-select form-select-sm">${planOpts}</select>
            </div>
            <button class="btn btn-sm btn-primary" id="btn-apply-plan"
                    onclick="UISP.applyPlanChange(${this.js(siteId)}, ${this.js(String(service.id || ''))})"
                    ${!plans.has_crm_key || !service.id ? 'disabled' : ''}
                    title="${!plans.has_crm_key ? 'CRM API key required' : !service.id ? 'No CRM service linked to this site' : 'Apply plan change via CRM'}">
                <i class="fa-solid fa-check me-1"></i>Apply Plan
            </button>
        </div>`;

        if (!service.id && plans.has_crm_key) {
            html += `<div class="form-text text-muted mt-1">
                <i class="fa-solid fa-circle-info me-1"></i>No CRM service is linked to this site yet.
            </div>`;
        }

        html += `</div>`;  // /card Change Plan

        document.getElementById('sp-content').innerHTML = html;
    },

    async applyPlanChange(siteId, serviceId) {
        const btn  = document.getElementById('btn-apply-plan');
        const sel  = document.getElementById('sp-plan-select');
        if (!sel) return;
        const opt      = sel.options[sel.selectedIndex];
        const planId   = sel.value;
        const periodId = opt?.dataset?.periodId || '';
        const planName = opt?.text || planId;

        if (!planId) { NCC.toast('Select a plan first.', 'warn'); return; }
        if (!periodId) { NCC.toast('No period ID available for this plan. CRM key may be required.', 'warn'); return; }

        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Applying…'; }
        try {
            const result = await NCC.api('/api/uisp.php?action=update_service_plan', 'POST', {
                server_id: this.activeServerId,
                service_id: serviceId,
                period_id: periodId,
                site_id: siteId,
            });
            if (result?.delete_warning) {
                NCC.toast(`Plan changed to "${planName}" but the old service could not be deleted — please remove it manually in UISP CRM.`, 'warn');
            } else {
                NCC.toast(`Plan changed to "${planName}". QoS will update automatically.`, 'success');
            }
            this.serviceLoaded = false;
            await this.loadServicePackage(true);
        } catch(e) {
            NCC.toast('Plan change failed: ' + e.message, 'error');
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-check me-1"></i>Apply Plan'; }
        }
    },

    // ── Site picker fuzzy search (shared by Reassign Site modal) ─────────────

    _fuzzyScore(query, str) {
        const s = str.toLowerCase();
        if (s === query)          return 100;
        if (s.startsWith(query)) return 80;
        if (s.includes(query))   return 60;
        let qi = 0;
        for (let i = 0; i < s.length && qi < query.length; i++) {
            if (s[i] === query[qi]) qi++;
        }
        return qi === query.length ? 20 : 0;
    },

    _fuzzyFilterSites(sites, query) {
        const q = query.trim().toLowerCase();
        if (!q) return sites;
        return sites
            .map(s => ({ s, score: this._fuzzyScore(q, s.name || s.id || '') }))
            .filter(x => x.score > 0)
            .sort((a, b) => b.score - a.score || (a.s.name||'').localeCompare(b.s.name||''))
            .map(x => x.s);
    },

    _renderReassignSiteList(query) {
        const results = this._fuzzyFilterSites(this._reassignSitePool || [], query);
        const listEl  = document.getElementById('reassign-site-list');
        const countEl = document.getElementById('reassign-site-count');
        if (countEl) countEl.textContent = results.length + ' site' + (results.length !== 1 ? 's' : '');
        if (!results.length) {
            listEl.innerHTML = '<div class="text-muted small text-center py-3">No sites match.</div>';
            return;
        }
        listEl.innerHTML = results.map(s =>
            `<div class="site-picker-item${this._reassignSelectedSiteId === s.id ? ' selected' : ''}"
                  data-sid="${this.escape(s.id)}"
                  onclick="UISP._selectReassignSite(${this.js(s.id)}, this.closest('.site-picker-list'))"
            >${this.escape(s.name || s.id)}</div>`
        ).join('');
    },

    _selectReassignSite(id, listEl) {
        this._reassignSelectedSiteId = id;
        listEl?.querySelectorAll('.site-picker-item').forEach(el => {
            el.classList.toggle('selected', el.dataset.sid === id);
        });
        const picked = listEl ? [...listEl.querySelectorAll('.site-picker-item')].find(el => el.dataset.sid === id) : null;
        const name = picked?.textContent || '';
        const nameEl = document.getElementById('reassign-site-selected-name');
        if (nameEl) nameEl.textContent = name ? '✓ ' + name : '';
    },

    openReassignSiteModal(deviceId, deviceName) {
        this._reassignDeviceId       = deviceId;
        this._reassignSelectedSiteId = '';
        document.getElementById('reassign-device-name').textContent = deviceName || deviceId;
        document.getElementById('reassign-alert').classList.add('d-none');
        document.getElementById('reassign-site-search').value = '';
        const nameEl = document.getElementById('reassign-site-selected-name');
        if (nameEl) nameEl.textContent = '';

        this._reassignSitePool = [...(this.sites || [])]
            .map(s => ({ id: s.identification?.id || s.id || '', name: s.identification?.name || s.name || '' }))
            .filter(s => s.id)
            .sort((a, b) => a.name.localeCompare(b.name));

        this._renderReassignSiteList('');

        const btn = document.getElementById('btn-reassign-site');
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-right-left me-1"></i>Move Device';
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('reassignSiteModal'));
        modal.show();
        document.getElementById('reassignSiteModal').addEventListener('shown.bs.modal', () => {
            document.getElementById('reassign-site-search')?.focus();
        }, { once: true });
    },

    async reassignDeviceSite() {
        const deviceId = this._reassignDeviceId;
        const siteId   = this._reassignSelectedSiteId;
        const alertEl  = document.getElementById('reassign-alert');
        const btn      = document.getElementById('btn-reassign-site');

        if (!siteId) { alertEl.textContent = 'Please select a destination site.'; alertEl.classList.remove('d-none'); return; }
        alertEl.classList.add('d-none');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Moving…';

        try {
            await NCC.api('/api/uisp.php?action=assign_device_site', 'POST', {
                server_id: this.activeServerId,
                device_id: deviceId,
                site_id:   siteId,
            });
            bootstrap.Modal.getInstance(document.getElementById('reassignSiteModal'))?.hide();
            NCC.toast('Device moved successfully.', 'success');
            // Reload device detail to reflect new site
            this.deviceDetailLoaded = false;
            await this.selectDevice(deviceId);
        } catch(e) {
            alertEl.textContent = e.message;
            alertEl.classList.remove('d-none');
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-right-left me-1"></i>Move Device';
        }
    },

    // ── Add Device Wizard ──────────────────────────────────────────────────────

    openAddDeviceWizard() {
        this._aw = {
            step: 1,
            deviceType: null,
            foundDevice: null,
            selectedSiteId: '',
            pollTimer: null,
            pollSeconds: 0,
            sitePool: [],
        };
        this._awRenderStepBar(1);
        this._awGoStep(1);
        const btn  = document.getElementById('aw-btn-next');
        if (btn) btn.disabled = true;
        const wizEl = document.getElementById('addDeviceWizard');
        wizEl.addEventListener('hidden.bs.modal', () => {
            this._awStopPolling();
        }, { once: true });
        bootstrap.Modal.getOrCreateInstance(wizEl).show();
    },

    _awRenderStepBar(current) {
        const steps = ['Device Type', 'Details', 'Connecting', 'Assign Site', 'Done'];
        const bar = document.getElementById('aw-step-bar');
        if (!bar) return;
        let html = '<div class="aw-step-bar">';
        steps.forEach((label, i) => {
            const n = i + 1;
            const cls = n < current ? 'done' : (n === current ? 'active' : '');
            const icon = n < current ? '<i class="fa-solid fa-check" style="font-size:.65rem"></i>' : n;
            if (i > 0) html += `<div class="aw-step-connector${n <= current ? ' done' : ''}"></div>`;
            html += `<div class="aw-step-node ${cls}"><div class="aw-step-circle">${icon}</div><span>${label}</span></div>`;
        });
        html += '</div>';
        bar.innerHTML = html;
    },

    _awGoStep(n) {
        this._aw.step = n;
        this._awRenderStepBar(n);
        for (let i = 1; i <= 5; i++) {
            document.getElementById(`aw-step-${i}`)?.classList.toggle('d-none', i !== n);
        }
        document.getElementById('aw-alert')?.classList.add('d-none');

        // Button visibility per step
        const show = (id) => document.getElementById(id)?.classList.remove('d-none');
        const hide = (id) => document.getElementById(id)?.classList.add('d-none');
        ['aw-btn-back','aw-btn-next','aw-btn-connect','aw-btn-authorize','aw-btn-skip','aw-btn-done'].forEach(hide);
        show('aw-btn-cancel');

        if (n === 1) {
            // no extra buttons — wait for type selection
        } else if (n === 2) {
            show('aw-btn-back');
            show('aw-btn-connect');
        } else if (n === 3) {
            hide('aw-btn-cancel'); // hide during connecting — show abort as cancel later if needed
        } else if (n === 4) {
            show('aw-btn-skip');
            show('aw-btn-authorize');
            this._awInitSitePicker();
            // Focus search
            setTimeout(() => document.getElementById('aw-site-search')?.focus(), 100);
        } else if (n === 5) {
            hide('aw-btn-cancel');
            show('aw-btn-done');
        }
    },

    _awSetType(type) {
        this._aw.deviceType = type;
        document.getElementById('aw-card-ubnt')?.classList.toggle('selected', type === 'ubnt');
        document.getElementById('aw-card-other')?.classList.toggle('selected', type === 'other');
        // Auto-advance to step 2
        setTimeout(() => this._awGoStep(2), 180);
        // Show correct sub-form
        document.getElementById('aw-form-ubnt')?.classList.toggle('d-none', type !== 'ubnt');
        document.getElementById('aw-form-other')?.classList.toggle('d-none', type !== 'other');
    },

    _awBack() {
        if (this._aw.step === 2) this._awGoStep(1);
    },

    _awTogglePw(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.type = el.type === 'password' ? 'text' : 'password';
    },

    async _awConnect() {
        const alertEl = document.getElementById('aw-alert');
        alertEl.classList.add('d-none');

        let items;
        if (this._aw.deviceType === 'ubnt') {
            const ip   = document.getElementById('aw-ubnt-ip')?.value.trim();
            const user = document.getElementById('aw-ubnt-user')?.value.trim();
            const pass = document.getElementById('aw-ubnt-pass')?.value;
            const role = document.getElementById('aw-ubnt-role')?.value || 'ap';
            const https_port = parseInt(document.getElementById('aw-ubnt-https')?.value) || 443;
            const ssh_port   = parseInt(document.getElementById('aw-ubnt-ssh')?.value) || 22;
            const replace_bb = document.getElementById('aw-ubnt-replace-bb')?.checked || false;

            if (!ip)   { alertEl.textContent = 'IP address is required.'; alertEl.classList.remove('d-none'); return; }
            if (!user) { alertEl.textContent = 'Username is required.'; alertEl.classList.remove('d-none'); return; }
            if (!pass) { alertEl.textContent = 'Password is required.'; alertEl.classList.remove('d-none'); return; }

            items = [{ ip, ubntDevice: true, deviceRole: role, username: user, password: pass,
                       httpsPort: https_port, sshPort: ssh_port, replaceExistingBlackBox: replace_bb }];
            this._aw.pollIp = ip;
        } else {
            const name = document.getElementById('aw-other-name')?.value.trim();
            const ip   = document.getElementById('aw-other-ip')?.value.trim();
            const role = document.getElementById('aw-other-role')?.value || 'router';
            const snmp = document.getElementById('aw-other-snmp')?.value.trim() || 'public';
            const ping = document.getElementById('aw-other-ping')?.checked ?? true;
            const note = document.getElementById('aw-other-note')?.value.trim() || null;

            if (!name) { alertEl.textContent = 'Device name is required.'; alertEl.classList.remove('d-none'); return; }
            if (!ip)   { alertEl.textContent = 'IP address is required for Other devices (used to locate the device after import).'; alertEl.classList.remove('d-none'); return; }

            items = [{ ip, ubntDevice: false, deviceRole: role, hostname: name,
                       snmpCommunity: snmp, note }];
            this._aw.pollIp = ip;
        }

        this._awGoStep(3);
        document.getElementById('aw-connecting').classList.remove('d-none');
        document.getElementById('aw-connect-error').classList.add('d-none');
        document.getElementById('aw-connect-found').classList.add('d-none');
        document.getElementById('aw-connect-msg').textContent = 'Submitting to UISP\u2026';
        document.getElementById('aw-connect-sub').textContent = '';
        document.getElementById('aw-poll-indicator').classList.add('d-none');

        try {
            await NCC.api('/api/uisp.php?action=start_device_import', 'POST', {
                server_id: this.activeServerId,
                items,
            });
        } catch(e) {
            this._awShowConnectError(e.message);
            return;
        }

        // Import started — now poll for the device
        document.getElementById('aw-connect-msg').textContent =
            this._aw.deviceType === 'ubnt'
                ? 'Connecting to Ubiquiti device\u2026'
                : 'Creating blackbox device\u2026';
        document.getElementById('aw-connect-sub').textContent = `Polling for device at ${this._aw.pollIp}`;
        document.getElementById('aw-poll-indicator').classList.remove('d-none');

        this._aw.pollSeconds = 0;
        this._awPoll();
    },

    _awPoll() {
        this._aw.pollTimer = setInterval(async () => {
            this._aw.pollSeconds += 3;
            document.getElementById('aw-poll-count').textContent = this._aw.pollSeconds;

            if (this._aw.pollSeconds > 90) {
                this._awStopPolling();
                const errMsg = this._aw.deviceType === 'ubnt'
                    ? `Device at ${this._aw.pollIp} not found after 90s. Verify the IP is reachable from the UISP server and credentials are correct. The import may still complete — check the UISP device list.`
                    : `Device at ${this._aw.pollIp} not found after 90s. Check UISP for import errors.`;
                this._awShowConnectError(errMsg);
                return;
            }

            try {
                const data = await NCC.api(
                    `/api/uisp.php?action=poll_device_by_ip&server_id=${this.activeServerId}&ip=${encodeURIComponent(this._aw.pollIp)}`
                );
                if (data.found && data.device) {
                    this._awStopPolling();
                    this._aw.foundDevice = data.device;
                    this._awShowFound(data.device);
                }
            } catch(e) {
                // Network/auth errors — stop polling
                this._awStopPolling();
                this._awShowConnectError('Poll error: ' + e.message);
            }
        }, 3000);
    },

    _awStopPolling() {
        if (this._aw.pollTimer) { clearInterval(this._aw.pollTimer); this._aw.pollTimer = null; }
    },

    _awShowConnectError(msg) {
        document.getElementById('aw-connecting').classList.add('d-none');
        document.getElementById('aw-connect-found').classList.add('d-none');
        const errEl = document.getElementById('aw-connect-error');
        errEl.classList.remove('d-none');
        document.getElementById('aw-connect-error-msg').textContent = msg;
        // Re-show cancel button
        document.getElementById('aw-btn-cancel').classList.remove('d-none');
    },

    _awShowFound(device) {
        const ident = device.identification || {};
        const name  = ident.name || ident.hostname || '(unnamed)';
        const type  = ident.type || 'unknown';
        const ip    = device.ipAddress || this._aw.pollIp;
        const auth  = ident.authorized ? 'Yes' : 'Pending';
        const model = ident.model || '';

        document.getElementById('aw-connecting').classList.add('d-none');
        document.getElementById('aw-connect-error').classList.add('d-none');
        const foundEl = document.getElementById('aw-connect-found');
        foundEl.classList.remove('d-none');
        document.getElementById('aw-found-name').textContent = name;
        document.getElementById('aw-found-card').innerHTML = `
            <table class="table table-sm small mb-0 overview-table">
                <tr><td class="text-muted">Name</td><td>${this.escape(name)}</td></tr>
                <tr><td class="text-muted">Type</td><td>${this.escape(type)}${model ? ' \xb7 ' + this.escape(model) : ''}</td></tr>
                <tr><td class="text-muted">IP</td><td><code>${this.escape(ip)}</code></td></tr>
                <tr><td class="text-muted">Authorized</td><td>${auth}</td></tr>
            </table>`;

        // Re-show cancel and add "Next" to go to site step
        document.getElementById('aw-btn-cancel').classList.remove('d-none');
        const nextBtn = document.getElementById('aw-btn-next');
        nextBtn.textContent = '';
        nextBtn.innerHTML = 'Assign to Site <i class="fa-solid fa-arrow-right ms-1"></i>';
        nextBtn.classList.remove('d-none');
        nextBtn.onclick = () => this._awGoStep(4);
    },

    _awInitSitePicker() {
        const device = this._aw.foundDevice;
        const ident  = device?.identification || {};
        const name   = ident.name || ident.hostname || '?';
        const type   = ident.type || 'unknown';
        const ip     = device?.ipAddress || this._aw.pollIp || '';

        document.getElementById('aw-step4-device-summary').innerHTML = `
            <div class="d-flex align-items-center gap-3">
                <i class="fa-solid fa-microchip text-muted"></i>
                <div><span class="fw-semibold">${this.escape(name)}</span>
                <span class="text-muted small ms-2">${this.escape(type)}</span>
                ${ip ? `<code class="small ms-2">${this.escape(ip)}</code>` : ''}</div>
            </div>`;

        this._aw.selectedSiteId = '';
        document.getElementById('aw-site-search').value = '';
        document.getElementById('aw-site-selected-name').textContent = '';
        document.getElementById('aw-create-site-status').textContent = '';

        // Collapse the create-site form if open
        const colEl = document.getElementById('aw-create-site-form');
        if (colEl) bootstrap.Collapse.getInstance(colEl)?.hide();
        document.getElementById('aw-new-site-name').value = '';

        this._aw.sitePool = [...(this.sites || [])]
            .map(s => ({ id: s.identification?.id || s.id || '', name: s.identification?.name || s.name || '' }))
            .filter(s => s.id)
            .sort((a, b) => a.name.localeCompare(b.name));
        this._awFilterSites('');
    },

    _awFilterSites(query) {
        const results  = this._fuzzyFilterSites(this._aw.sitePool || [], query);
        const listEl   = document.getElementById('aw-site-list');
        const countEl  = document.getElementById('aw-site-count');
        if (countEl) countEl.textContent = results.length + ' site' + (results.length !== 1 ? 's' : '');
        if (!results.length) {
            listEl.innerHTML = '<div class="text-muted small text-center py-3">No sites match.</div>';
            return;
        }
        listEl.innerHTML = results.map(s =>
            `<div class="site-picker-item${this._aw.selectedSiteId === s.id ? ' selected' : ''}"
                  data-sid="${this.escape(s.id)}"
                  onclick="UISP._awSelectSite(${this.js(s.id)}, this.closest('.site-picker-list'))"
            >${this.escape(s.name || s.id)}</div>`
        ).join('');
    },

    _awSelectSite(id, listEl) {
        this._aw.selectedSiteId = id;
        listEl?.querySelectorAll('.site-picker-item').forEach(el => {
            el.classList.toggle('selected', el.dataset.sid === id);
        });
        const picked = listEl ? [...listEl.querySelectorAll('.site-picker-item')].find(el => el.dataset.sid === id) : null;
        const name = picked?.textContent || '';
        const nameEl = document.getElementById('aw-site-selected-name');
        if (nameEl) nameEl.textContent = name ? '\u2713 ' + name : '';
    },

    async _awCreateSite() {
        const name    = document.getElementById('aw-new-site-name')?.value.trim();
        const type    = document.getElementById('aw-new-site-type')?.value || 'endpoint';
        const statusEl = document.getElementById('aw-create-site-status');
        if (!name) { statusEl.textContent = 'Site name is required.'; statusEl.className = 'small ms-2 text-danger'; return; }
        statusEl.textContent = 'Creating\u2026'; statusEl.className = 'small ms-2 text-muted';
        try {
            const result = await NCC.api('/api/uisp.php?action=create_site', 'POST', {
                server_id: this.activeServerId,
                name, type,
            });
            const newSite = result.site;
            const sid  = newSite?.id || newSite?.identification?.id || '';
            const sname = newSite?.name || newSite?.identification?.name || name;
            if (!sid) throw new Error('Site created but no ID returned.');
            // Add to site pools
            this._aw.sitePool.push({ id: sid, name: sname });
            this._aw.sitePool.sort((a, b) => a.name.localeCompare(b.name));
            // Also add to global sites list so it persists across the session
            this.sites.push(newSite);
            this.siteMap[sid] = sname;
            // Select it
            this._aw.selectedSiteId = sid;
            this._awFilterSites(document.getElementById('aw-site-search')?.value || '');
            document.getElementById('aw-site-selected-name').textContent = '\u2713 ' + sname;
            statusEl.textContent = `"${sname}" created and selected!`;
            statusEl.className = 'small ms-2 text-success';
            // Collapse the form
            bootstrap.Collapse.getInstance(document.getElementById('aw-create-site-form'))?.hide();
        } catch(e) {
            statusEl.textContent = e.message;
            statusEl.className = 'small ms-2 text-danger';
        }
    },

    async _awAuthorize() {
        const siteId   = this._aw.selectedSiteId;
        const deviceId = this._aw.foundDevice?.identification?.id;
        const alertEl  = document.getElementById('aw-alert');
        const btn      = document.getElementById('aw-btn-authorize');

        if (!siteId) { alertEl.textContent = 'Please select or create a site first.'; alertEl.classList.remove('d-none'); return; }
        if (!deviceId) { alertEl.textContent = 'Device ID not found — try closing and retrying.'; alertEl.classList.remove('d-none'); return; }
        alertEl.classList.add('d-none');

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Authorizing\u2026';

        try {
            await NCC.api('/api/uisp.php?action=assign_device_site', 'POST', {
                server_id:    this.activeServerId,
                device_id:    deviceId,
                site_id:      siteId,
                skip_unassign: true,
            });
            this._awShowDone(siteId);
        } catch(e) {
            alertEl.textContent = 'Authorization failed: ' + e.message;
            alertEl.classList.remove('d-none');
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-check me-1"></i>Authorize &amp; Add to Site';
        }
    },

    _awSkipSite() {
        this._awShowDone(null);
    },

    _awShowDone(siteId) {
        const device = this._aw.foundDevice;
        const ident  = device?.identification || {};
        const name   = ident.name || ident.hostname || 'Device';
        const siteName = siteId ? (this.siteMap[siteId] || 'selected site') : null;
        const devId  = ident.id || '';

        this._awGoStep(5);

        document.getElementById('aw-done-detail').textContent = siteName
            ? `"${name}" has been authorized and assigned to "${siteName}".`
            : `"${name}" has been added to UISP without a site assignment.`;

        const actionsEl = document.getElementById('aw-done-actions');
        const dashLink = devId
            ? `<a href="/uispDashboard.php?server_id=${this.activeServerId}&device_id=${encodeURIComponent(devId)}" class="btn btn-sm btn-outline-primary">
                   <i class="fa-solid fa-gauge-high me-1"></i>View in Dashboard
               </a>`
            : '';
        const addAnotherBtn = `<button class="btn btn-sm btn-outline-success" onclick="UISP.openAddDeviceWizard()">
            <i class="fa-solid fa-plus me-1"></i>Add Another Device
        </button>`;
        actionsEl.innerHTML = dashLink + addAnotherBtn;
    },

    // ── Wireless Stats tab ────────────────────────────────────────────────────

    // Normalise the type-specific wireless config sub-object into a common shape
    // so _renderApSummary can work identically for airMax, airFiber, and Wave.
    _getWirelessConfig(device) {
        const type = (device?.identification?.type || '').toLowerCase();
        if (type === 'airmax' && device?.airmax)   return device.airmax;
        if (type === 'airfiber' && device?.airfiber) return device.airfiber;
        if (type === 'wave') {
            // Wave stores wireless config across overview + attributes (no sub-object)
            const ov = device?.overview   || {};
            const at = device?.attributes || {};
            return {
                wirelessMode:         ov.wirelessMode,
                frequency:            ov.frequency,
                channelWidth:         ov.channelWidth,
                ssid:                 at.ssid,
                transmitPower:        ov.transmitPower,
                noiseFloor:           null, // not exposed by Wave API
                remoteSignal:         ov.signal,
                stationsCount:        ov.stationsCount,
                transmitChains:       null,
                receiveChains:        null,
                tddFraming:           null,
                polling:              null,
                downlinkCapacity:     ov.downlinkCapacity,
                uplinkCapacity:       ov.uplinkCapacity,
                downlinkUtilization:  ov.downlinkUtilization,
                uplinkUtilization:    ov.uplinkUtilization,
            };
        }
        // Fallback: try known sub-objects (handles devices fetched via /detail)
        return device?.airmax || device?.airfiber || {};
    },

    _renderApSummary(device) {
        const el = document.getElementById('ws-ap-summary');
        if (!el) return;
        const am = this._getWirelessConfig(device);
        const ov = device?.overview || {};
        if (!am.frequency && !am.ssid && !am.wirelessMode) { el.innerHTML = ''; return; }

        const pill = (icon, label, val) =>
            val != null && val !== ''
                ? `<span class="badge bg-secondary me-1 mb-1 fw-normal" style="font-size:.78rem">
                     <i class="fa-solid ${icon} me-1 opacity-75"></i>${label}: <span class="text-white">${this.escape(String(val))}</span>
                   </span>`
                : '';

        // Determine mode — IMPORTANT: check station prefix FIRST since mode values
        // like "sta-ptmp" contain "ptmp" and would otherwise be misclassified as APs.
        const mode   = (am.wirelessMode || '').toLowerCase();
        const isSta  = mode.startsWith('sta');                         // sta, sta-ptmp, sta-ptp
        const isPtmp = !isSta && mode.includes('ptmp');                // ap-ptmp only
        const isPtp  = !isSta && mode.includes('ptp') && !isPtmp;     // ap-ptp only
        const isAp   = !isSta && mode.startsWith('ap');               // any other ap-* mode

        let modeBadge, modeDesc;
        if (isSta && mode.includes('ptmp')) {
            modeBadge = '<span class="badge bg-warning text-dark me-2" style="font-size:.82rem"><i class="fa-solid fa-satellite-dish me-1"></i>Station / CPE (PTMP)</span>';
            modeDesc  = 'Client radio — connected to a Point-to-Multipoint AP';
        } else if (isSta && mode.includes('ptp')) {
            modeBadge = '<span class="badge bg-warning text-dark me-2" style="font-size:.82rem"><i class="fa-solid fa-satellite-dish me-1"></i>Station (PTP)</span>';
            modeDesc  = 'Client radio — Point-to-Point station side';
        } else if (isSta) {
            modeBadge = '<span class="badge bg-warning text-dark me-2" style="font-size:.82rem"><i class="fa-solid fa-satellite-dish me-1"></i>Station / CPE</span>';
            modeDesc  = 'Client radio — connected to an AP';
        } else if (isPtmp) {
            modeBadge = '<span class="badge bg-primary me-2" style="font-size:.82rem"><i class="fa-solid fa-tower-broadcast me-1"></i>PTMP AP</span>';
            modeDesc  = 'Point-to-Multipoint Access Point';
        } else if (isPtp) {
            modeBadge = '<span class="badge bg-info me-2" style="font-size:.82rem"><i class="fa-solid fa-arrows-left-right me-1"></i>PTP AP</span>';
            modeDesc  = 'Point-to-Point — AP side';
        } else if (isAp) {
            modeBadge = '<span class="badge bg-primary me-2" style="font-size:.82rem"><i class="fa-solid fa-tower-broadcast me-1"></i>AP</span>';
            modeDesc  = 'Access Point';
        } else if (mode) {
            modeBadge = `<span class="badge bg-secondary me-2" style="font-size:.82rem">${this.escape(am.wirelessMode)}</span>`;
            modeDesc  = '';
        } else {
            modeBadge = '';
            modeDesc  = '';
        }

        // Capacity: Wave stores it normalised in the config object; others in overview
        const fmtMbps = bps => bps ? (bps / 1e6).toFixed(0) + ' Mbps' : null;
        const dlCap  = fmtMbps(am.downlinkCapacity  ?? ov.downlinkCapacity);
        const ulCap  = fmtMbps(am.uplinkCapacity    ?? ov.uplinkCapacity);
        const dlUtil = (am.downlinkUtilization  ?? ov.downlinkUtilization)  != null
                     ? ((am.downlinkUtilization ?? ov.downlinkUtilization) * 100).toFixed(1) + '%' : null;
        const ulUtil = (am.uplinkUtilization    ?? ov.uplinkUtilization)    != null
                     ? ((am.uplinkUtilization   ?? ov.uplinkUtilization)   * 100).toFixed(1) + '%' : null;

        // Format frequency: Wave uses MHz directly (64800 = 60 GHz band); show as GHz if ≥10000
        const fmtFreq = hz => hz >= 10000 ? (hz / 1000).toFixed(1) + ' GHz' : hz + ' MHz';
        const freqStr = am.frequency
            ? fmtFreq(am.frequency) + (am.channelWidth ? ' / ' + am.channelWidth + ' MHz ch' : '')
            : null;

        const html =
            `<div class="p-2 rounded mb-1" style="background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08)">` +
            `<div class="d-flex align-items-center gap-1 mb-2">` +
            modeBadge +
            `<span class="small text-muted fw-semibold"><i class="fa-solid fa-tower-broadcast me-1"></i>Radio Summary` +
            (modeDesc ? ` <span class="fw-normal opacity-75">— ${this.escape(modeDesc)}</span>` : '') +
            `</span></div>` +
            `<div>` +
            pill('fa-broadcast-tower', 'Freq / Ch',         freqStr) +
            pill('fa-wifi',            'SSID',               am.ssid) +
            pill('fa-bolt',            'TX Power',           am.transmitPower != null ? am.transmitPower + ' dBm' : null) +
            pill('fa-volume-low',      'Noise Floor',        am.noiseFloor    != null ? am.noiseFloor    + ' dBm' : null) +
            pill('fa-signal',          'Avg Remote Signal',  am.remoteSignal  != null ? am.remoteSignal  + ' dBm' : null) +
            pill('fa-microchip',       'MIMO',               am.transmitChains ? am.transmitChains + '×' + am.receiveChains : null) +
            pill('fa-clock-rotate-left','TDD',               am.tddFraming) +
            pill('fa-check-circle',    'Polling',            am.polling?.enabled != null ? (am.polling.enabled ? 'On' : 'Off') : null) +
            (dlCap ? pill('fa-arrow-down', 'DL Cap',  dlCap + (dlUtil ? ' (' + dlUtil + ' util)' : '')) : '') +
            (ulCap ? pill('fa-arrow-up',   'UL Cap',  ulCap + (ulUtil ? ' (' + ulUtil + ' util)' : '')) : '') +
            `</div></div>`;

        el.innerHTML = html;
    },

    async loadStations(force = false) {
        if (!this.selectedDeviceId || !this.activeServerId) return;

        const loading  = document.getElementById('ws-loading');
        const noneEl   = document.getElementById('ws-none');
        const errEl    = document.getElementById('ws-error');
        const wrap     = document.getElementById('ws-table-wrap');
        const badge    = document.getElementById('ws-count-badge');
        const cacheEl  = document.getElementById('ws-cache-time');

        // Render AP summary immediately from already-loaded device detail (no extra request)
        this._renderApSummary(this.selectedDeviceDetail);

        loading.classList.remove('d-none');
        noneEl.classList.add('d-none');
        errEl.classList.add('d-none');
        wrap.classList.add('d-none');

        try {
            const typeParam = this.selectedDeviceType ? `&device_type=${encodeURIComponent(this.selectedDeviceType)}` : '';
            const url  = `/api/uisp.php?action=get_stations&server_id=${this.activeServerId}`
                       + `&device_id=${encodeURIComponent(this.selectedDeviceId)}`
                       + typeParam
                       + (force ? '&force=1' : '');
            const data = await NCC.api(url);

            this.stationsLoaded = true;
            loading.classList.add('d-none');

            const stations = Array.isArray(data.stations) ? data.stations : [];

            // Determine mode from loaded device detail so labels are accurate.
            // Pull from the correct sub-object for each device type.
            const wCfg     = this._getWirelessConfig(this.selectedDeviceDetail);
            const wMode    = (wCfg?.wirelessMode || '').toLowerCase();
            const isSta    = wMode.startsWith('sta'); // covers sta, sta-ptmp, sta-ptp
            const labelEl  = document.getElementById('ws-section-label');
            if (labelEl) {
                labelEl.innerHTML = isSta
                    ? '<i class="fa-solid fa-plug me-1"></i>AP Uplink'
                    : '<i class="fa-solid fa-satellite-dish me-1"></i>Connected Stations';
            }
            if (isSta) {
                badge.textContent = stations.length > 0 ? 'Connected to AP' : 'No AP link';
                noneEl.querySelector ? null : null; // ensure element exists
                noneEl.innerHTML = '<i class="fa-solid fa-link-slash fa-2x mb-2 d-block opacity-25"></i>'
                    + 'This device is in station mode but no uplink AP data was returned.';
            } else {
                badge.textContent = `${stations.length} station${stations.length !== 1 ? 's' : ''} connected`;
                noneEl.innerHTML  = '<i class="fa-solid fa-link-slash fa-2x mb-2 d-block opacity-25"></i>'
                    + 'No stations connected — device may not be in AP mode or no clients are associated';
            }
            badge.className = `badge ${stations.length > 0 ? 'bg-success' : 'bg-secondary'}`;

            if (data.cached_at) {
                const ageS = Math.floor(Date.now() / 1000) - data.cached_at;
                const aged = ageS < 60 ? `${ageS}s` : ageS < 3600 ? `${Math.round(ageS/60)}m` : `${Math.round(ageS/3600)}h`;
                cacheEl.textContent = `· ${aged} ago${data.from_cache ? ' (cached)' : ''}`;
            }

            if (stations.length === 0) {
                noneEl.classList.remove('d-none');
            } else {
                this._renderStations(stations);
                wrap.classList.remove('d-none');
            }
        } catch(e) {
            loading.classList.add('d-none');
            errEl.textContent = 'Failed to load station data: ' + e.message;
            errEl.classList.remove('d-none');
        }
    },

    _renderStations(stations) {
        // Station objects from /devices/airmaxes/{id}/stations are flat — all
        // fields are top-level. deviceIdentification holds the linked UISP device
        // record (name, model, firmware, IP) which is more reliable than the raw
        // station fields which can be null for unclaimed/unmanaged CPEs.
        const sigCls  = v => v >= -70 ? 'text-success' : v >= -80 ? 'text-warning' : 'text-danger';
        const snrCls  = v => v >= 25  ? 'text-success' : v >= 15  ? 'text-warning' : 'text-danger';
        const fmtCap  = bps => (bps != null && bps > 0) ? (bps / 1e6).toFixed(1) + ' Mbps' : '—';
        const fmtDist = m => {
            if (m == null) return '—';
            return m >= 1000 ? (m / 1000).toFixed(2) + ' km' : Math.round(m) + ' m';
        };
        const fmtUptime = s => {
            if (!s) return '';
            s = parseInt(s);
            const d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60);
            return d > 0 ? `${d}d ${h}h` : h > 0 ? `${h}h ${m}m` : `${m}m`;
        };

        document.getElementById('ws-tbody').innerHTML = stations.map(s => {
            const devId   = s.deviceIdentification || {};
            const name    = this.escape(s.name || devId.name || s.mac || '—');
            const model   = this.escape(devId.modelName || devId.model || s.modelName || s.model || '—');
            const fw      = this.escape(devId.firmwareVersion || s.firmware?.version || '');
            const ip      = this.escape(s.ipAddress || devId.ip || '—');
            const uptime  = fmtUptime(s.uptime);

            // rxSignal = signal received BY the AP from this station
            const sig     = s.rxSignal   != null ? s.rxSignal   : null;
            const noise   = s.noiseFloor != null ? s.noiseFloor : null;
            const snr     = (sig != null && noise != null) ? (sig - noise) : null;
            const dist    = s.distance   != null ? s.distance   : null;
            // downlinkCapacity = AP→station modulation ceiling; uplinkCapacity = station→AP
            const txCap   = s.downlinkCapacity != null ? s.downlinkCapacity : null;
            const rxCap   = s.uplinkCapacity   != null ? s.uplinkCapacity   : null;
            const txMod   = this.escape(s.txModulation || '');
            const rxMod   = this.escape(s.rxModulation || '');

            const nameCell  = uptime
                ? `<td class="fw-medium" title="Uptime: ${uptime}">${name} <i class="fa-solid fa-clock fa-xs opacity-50 ms-1"></i></td>`
                : `<td class="fw-medium">${name}</td>`;
            const modelCell = fw
                ? `<td class="text-muted" title="Firmware: ${fw}">${model} <i class="fa-solid fa-code-branch fa-xs opacity-50 ms-1"></i></td>`
                : `<td class="text-muted">${model}</td>`;
            const txCapCell = txMod
                ? `<td class="text-info" title="${txMod}">${fmtCap(txCap)}</td>`
                : `<td class="text-info">${fmtCap(txCap)}</td>`;
            const rxCapCell = rxMod
                ? `<td class="text-info" title="${rxMod}">${fmtCap(rxCap)}</td>`
                : `<td class="text-info">${fmtCap(rxCap)}</td>`;

            return `<tr>
                ${nameCell}
                <td class="text-muted" style="font-family:monospace;font-size:.8em">${ip}</td>
                ${modelCell}
                <td class="${sig  != null ? sigCls(sig) : ''}">${sig  != null ? this.escape(String(sig))  + ' dBm' : '—'}</td>
                <td class="text-muted">${noise != null ? this.escape(String(noise)) + ' dBm' : '—'}</td>
                <td class="${snr  != null ? snrCls(snr) : ''}">${snr  != null ? this.escape(String(snr))  + ' dB'  : '—'}</td>
                <td>${this.escape(fmtDist(dist))}</td>
                ${txCapCell}
                ${rxCapCell}
            </tr>`;
        }).join('');
    },

    // ── Fiber Stats tab ───────────────────────────────────────────────────────

    async loadFiberStats(force = false) {
        if (!this.selectedDeviceId || !this.activeServerId) return;

        const loading = document.getElementById('fs-loading');
        const errEl   = document.getElementById('fs-error');

        loading.classList.remove('d-none');
        errEl.classList.add('d-none');
        document.getElementById('fs-content').innerHTML = '';

        try {
            // Ensure full device detail is available (usually already fetched by Overview tab)
            let device = this.selectedDeviceDetail;
            if (!device) {
                const data = await NCC.api(
                    `/api/uisp.php?action=get_device&server_id=${this.activeServerId}&device_id=${encodeURIComponent(this.selectedDeviceId)}`
                );
                device = data.device;
                this.selectedDeviceDetail = device;
            }

            const type = (this.selectedDeviceType || '').toLowerCase();

            if (type === 'onu') {
                this._renderFiberOnu(device);
            } else if (type === 'olt' || type === 'gpon') {
                const url = `/api/uisp.php?action=get_onus&server_id=${this.activeServerId}&device_id=${encodeURIComponent(this.selectedDeviceId)}`;
                const onuData = await NCC.api(url);
                this._renderFiberOlt(device, onuData.onus || []);
            }

            this.fiberLoaded = true;
        } catch(e) {
            errEl.textContent = 'Failed to load fiber data: ' + e.message;
            errEl.classList.remove('d-none');
        } finally {
            loading.classList.add('d-none');
        }
    },

    _renderFiberOnu(device) {
        const onu = device.onu || {};
        const ov  = device.overview || {};

        // Optical RX power thresholds (approximate ITU G.984 / typical GPON ranges)
        const rxCls  = v => v >= -22 ? 'text-success' : v >= -27 ? 'text-warning' : 'text-danger';
        const expCls = v => v >= 70  ? 'text-success' : v >= 40  ? 'text-warning' : 'text-danger';
        const fmtConn = s => {
            if (!s) return '—';
            s = parseInt(s);
            const d = Math.floor(s/86400), h = Math.floor((s%86400)/3600), m = Math.floor((s%3600)/60);
            return d > 0 ? `${d}d ${h}h` : h > 0 ? `${h}h ${m}m` : `${m}m`;
        };

        const row = (label, val, cls = '') =>
            (val !== null && val !== undefined && val !== '')
                ? `<tr><td class="text-muted" style="width:45%;white-space:nowrap">${this.escape(label)}</td>
                   <td class="${this.escape(cls)}">${this.escape(String(val))}</td></tr>`
                : '';

        const rxPow = onu.receivePower ?? ov.signal ?? null;
        const txPow = onu.transmitPower ?? null;
        const exp   = onu.experience ?? null;

        let html = '<div class="row g-3">';

        // Optical levels card
        html += `<div class="col-md-6"><div class="ncc-card h-100">
            <div class="ncc-card-header"><span><i class="fa-solid fa-circle-dot me-2 text-info"></i>Optical Levels</span></div>
            <div class="ncc-card-body p-0"><table class="table table-sm small mb-0 overview-table">
                ${rxPow != null ? `<tr><td class="text-muted" style="width:45%">RX Power</td>
                    <td class="${rxCls(rxPow)}">${this.escape(String(rxPow))} dBm</td></tr>` : ''}
                ${txPow != null ? `<tr><td class="text-muted">TX Power</td>
                    <td>${this.escape(String(txPow))} dBm</td></tr>` : ''}
                ${ov.biasCurrent != null ? row('Bias Current', ov.biasCurrent + ' μA') : ''}
                ${ov.voltage     != null ? row('Voltage',      ov.voltage     + ' V')  : ''}
                ${exp != null ? `<tr><td class="text-muted">Experience Score</td>
                    <td class="${expCls(exp)}">${this.escape(String(exp))}/100</td></tr>` : ''}
            </table></div></div></div>`;

        // Connection info card
        html += `<div class="col-md-6"><div class="ncc-card h-100">
            <div class="ncc-card-header"><span><i class="fa-solid fa-plug me-2 text-success"></i>Connection Info</span></div>
            <div class="ncc-card-body p-0"><table class="table table-sm small mb-0 overview-table">
                ${row('PON Port',        onu.port)}
                ${row('Mode',           onu.mode)}
                ${row('WAN Address',    onu.wanAddress)}
                ${row('Connection Time', fmtConn(onu.connectionTime))}
                ${onu.isPartOfOlt != null ? row('Managed by OLT', onu.isPartOfOlt ? 'Yes' : 'No') : ''}
                ${ov.uptime != null ? row('Uptime', this._fmtUptime(ov.uptime)) : ''}
            </table></div></div></div>`;

        if (rxPow == null && txPow == null) {
            html += `<div class="col-12"><div class="alert alert-warning small py-2 mb-0">
                <i class="fa-solid fa-triangle-exclamation me-1"></i>
                Optical level data not available — the ONU may be offline or the UISP API did not return power readings.
            </div></div>`;
        }

        html += '</div>';
        document.getElementById('fs-content').innerHTML = html;
    },

    _renderFiberOlt(device, onus) {
        const ov = device.overview || {};

        let html = '';

        // Summary bar
        html += `<div class="mb-3 d-flex gap-2 flex-wrap align-items-center">
            <span class="badge bg-secondary fw-normal fs-6">
                <i class="fa-solid fa-sitemap me-1"></i>${onus.length} ONU${onus.length !== 1 ? 's' : ''} in device list
            </span>`;
        if (ov.stationsCount != null) {
            html += `<span class="badge bg-info text-dark fw-normal fs-6">
                <i class="fa-solid fa-circle-check me-1"></i>${this.escape(String(ov.stationsCount))} connected per UISP
            </span>`;
        }
        html += `</div>`;

        if (!onus.length) {
            html += `<div class="text-muted text-center py-4">
                <i class="fa-solid fa-circle-xmark fa-2x mb-2 d-block opacity-25"></i>
                <div class="mb-1">No ONUs found in the device list.</div>
                <div class="small">Use <strong>Force Refresh</strong> to update the device list — the OLT parent link
                is stored in the cache and may not be present in older cached data.</div>
            </div>`;
            document.getElementById('fs-content').innerHTML = html;
            return;
        }

        // Sort by name
        onus.sort((a, b) => {
            const an = (a.identification?.name || a.identification?.hostname || '').toLowerCase();
            const bn = (b.identification?.name || b.identification?.hostname || '').toLowerCase();
            return an.localeCompare(bn);
        });

        html += `<div class="table-responsive">
            <table class="table table-dark table-sm table-hover table-bordered small mb-0">
                <thead class="text-muted">
                    <tr>
                        <th style="width:22px"></th>
                        <th>Device Name</th>
                        <th>IP Address</th>
                        <th>Model</th>
                        <th>Site</th>
                        <th>Last Seen</th>
                    </tr>
                </thead>
                <tbody>`;

        for (const d of onus) {
            const id       = d.identification?.id || '';
            const name     = d.identification?.name || d.identification?.hostname || id;
            const ip       = d.ipAddress || d.identification?.ipAddress || '—';
            const model    = d.identification?.model || d.identification?.type || '—';
            const status   = d.overview?.status || 'unknown';
            const isActive = status === 'active';
            const dotColor = isActive ? '#28a745' : status === 'disconnected' ? '#ffc107' : '#dc3545';
            const site     = this._deviceSiteName(d);
            const lastSeen = d.overview?.lastSeen ? this._fmtRelTime(d.overview.lastSeen) : '—';

            html += `<tr onclick="UISP.selectDevice(${this.js(id)})" style="cursor:pointer"
                         title="Click to view this ONU's fiber stats">
                <td><span class="status-dot" style="background:${dotColor}"></span></td>
                <td class="fw-medium">${this.escape(name)}</td>
                <td style="font-family:monospace;font-size:.8em">${this.escape(ip)}</td>
                <td class="text-muted">${this.escape(model)}</td>
                <td class="text-muted">${this.escape(site)}</td>
                <td class="text-muted">${this.escape(lastSeen)}</td>
            </tr>`;
        }

        html += `</tbody></table></div>
            <div class="text-muted small mt-2">
                <i class="fa-solid fa-info-circle me-1"></i>Click any ONU to view its optical levels and connection details.
            </div>`;

        document.getElementById('fs-content').innerHTML = html;
    },

    // ── Historical data ───────────────────────────────────────────────────────
    setPreset(preset) {
        this.histPreset = preset;
        this.saveSettings();

        // Update button styles
        document.querySelectorAll('#preset-buttons button').forEach(btn => {
            const isActive = btn.dataset.preset === preset;
            btn.className = isActive ? 'btn btn-xs btn-primary' : 'btn btn-xs btn-outline-secondary';
        });

        // Show/hide custom range
        document.getElementById('custom-range-row').classList.toggle('d-none', preset !== 'custom');
    },

    setMetricGroup(group) {
        this.histMetricGroup = group;
        this.saveSettings();
        this.hiddenSeries.clear();

        document.querySelectorAll('#metric-group-buttons button').forEach(btn => {
            const isActive = btn.dataset.mg === group;
            btn.classList.toggle('btn-primary', isActive);
            btn.classList.toggle('btn-outline-secondary', !isActive);
            // Never touch d-none — visibility is managed by _updateTabVisibility()
        });

        // Re-render chart with new group if data already loaded
        if (this.histData) this._renderHistChart();
    },

    _getTimeRange() {
        const now  = Date.now();
        const HOUR = 3600000;
        const DAY  = 86400000;

        let start, end = now;
        switch (this.histPreset) {
            case '1h':   start = now - HOUR;       break;
            case '6h':   start = now - 6*HOUR;     break;
            case '24h':  start = now - DAY;         break;
            case '7d':   start = now - 7*DAY;       break;
            case '30d':  start = now - 30*DAY;      break;
            case '3mo':  start = now - 91*DAY;      break;
            case '1y':   start = now - 365*DAY;     break;
            case 'custom': {
                const s = document.getElementById('hist-start').value;
                const e = document.getElementById('hist-end').value;
                if (!s || !e) throw new Error('Select both start and end times for custom range.');
                start = new Date(s).getTime();
                end   = new Date(e).getTime();
                if (isNaN(start) || isNaN(end)) throw new Error('Invalid date/time values.');
                if (start >= end) throw new Error('Start must be before end.');
                break;
            }
            default:     start = now - DAY;
        }
        return { start, end };
    },

    _autoInterval(start, end) {
        // Map the requested range to the finest-granularity UISP statistics bucket
        // whose retention window covers the full range.  Observed retention per bucket:
        //   hour    → ~5-min samples,  ~1h  retention  (use only for the 1h preset)
        //   day     → ~1-hour samples, ~48h retention
        //   week    → ~3-hour samples, multi-week retention
        //   month   → ~4-5 day samples, ~1-month retention
        //   quarter → longer retention  (~3+ months)
        //   year    → longest retention (~1+ year)
        // Using 'hour' for 6h hits its 1h cap → gaps.  Using 'month' for 3mo/1y hits
        // its ~1-month cap → data only in the last quarter of the chart.
        const rangeH = (end - start) / 3600000;
        if (rangeH <= 1)    return 'hour';    // ≤1h    — finest resolution
        if (rangeH <= 48)   return 'day';     // ≤48h   — hourly resolution
        if (rangeH <= 336)  return 'week';    // ≤14d   — 3-hour resolution
        if (rangeH <= 744)  return 'month';   // ≤31d   — 4-5 day resolution
        if (rangeH <= 2184) return 'quarter'; // ≤90d   — quarterly bucket
        return 'year';                         // >90d   — yearly bucket
    },

    async loadHistoricalData() {
        if (!this.selectedDeviceId) {
            NCC.toast('Select a device first.', 'warn');
            return;
        }

        let range;
        try {
            range = this._getTimeRange();
        } catch(e) {
            NCC.toast(e.message, 'warn');
            return;
        }

        const intervalSel = document.getElementById('hist-interval').value;
        const interval = intervalSel === 'auto' ? this._autoInterval(range.start, range.end) : intervalSel;

        // Build a stable cache key for this exact query
        const statsParamStr = `${interval}:${range.start}:${range.end}`;
        const statsSSKey    = `stats_${this.selectedDeviceId}_${this._strHash(statsParamStr)}`;

        // Determine whether this window is fully historical (ends > 1h ago)
        const isHistorical = range.end < Date.now() - 3600000;
        // Historical stats: cache for session lifetime; recent stats: 5 min
        const statsSSTTL = isHistorical ? Infinity : 300000;

        this._histShowState('loading');
        document.getElementById('hist-loading-text').textContent =
            isHistorical ? 'Loading from cache (historical)…' : 'Fetching from UISP…';

        try {
            // Check sessionStorage — avoid re-fetching the same stats query twice
            const ss = this._ssGet(statsSSKey);
            let raw;
            if (ss && ss.statistics !== undefined && (Date.now() - (ss.fetchedAt || 0)) < statsSSTTL) {
                raw = ss.statistics;
                document.getElementById('hist-loading-text').textContent = 'Loaded from cache';
            } else {
                const url = `/api/uisp.php?action=get_statistics` +
                    `&server_id=${this.activeServerId}` +
                    `&device_id=${encodeURIComponent(this.selectedDeviceId)}` +
                    `&interval=${interval}` +
                    `&start=${range.start}` +
                    `&end=${range.end}`;

                const data = await NCC.api(url);
                raw = data.statistics;
                // Cache in sessionStorage — large for historical, short for live
                this._ssSet(statsSSKey, { statistics: raw, fetchedAt: Date.now() });
            }

            // Parse the response into series
            this.histData  = this._parseStats(raw);
            this.histRange = range;

            if (!Object.keys(this.histData).length) {
                const hint = this._statsDebugSummary(raw);
                this._histShowState('error',
                    'No statistics data found for this device and time range. ' +
                    'Try a different preset or check that the device has been online recently. ' +
                    `(Response: ${hint})`);
                return;
            }

            this.hiddenSeries.clear();
            this._histShowState('chart');
            this._renderHistChart();

        } catch(e) {
            this._histShowState('error', e.message);
        }
    },

    // Flexible parser — handles several UISP API response formats
    _parseStats(raw) {
        const result = {};
        if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return result;

        // UISP NMS format: each metric is {avg:[{x:ts_ms,y:val},...], max:[...], sum:[...]}
        // We store avg (or sum for byte totals) under the plain key, max under key.max.
        // Points with missing y are kept as null so Chart.js renders gaps correctly.
        const extractMetric = (container, baseKey) => {
            if (!container || typeof container !== 'object' || Array.isArray(container)) return false;
            let found = false;
            for (const [subKey, arr] of Object.entries(container)) {
                if (!Array.isArray(arr) || arr.length === 0) continue;
                const points = arr.map(p => ({ x: p.x, y: p.y ?? null }))
                                  .filter(p => typeof p.x === 'number');
                if (!points.some(p => p.y !== null)) continue;
                // avg  → plain key (rate, bytes/s — preferred for display)
                // sum  → plain key only if no avg yet (cumulative total fallback)
                // max  → key.max (secondary)
                // else → key.subKey
                let seriesKey;
                if (subKey === 'avg') {
                    seriesKey = baseKey; // avg always wins
                } else if (subKey === 'sum') {
                    seriesKey = result[baseKey] === undefined ? baseKey : `${baseKey}.sum`;
                } else if (subKey === 'max') {
                    seriesKey = `${baseKey}.max`;
                } else {
                    seriesKey = `${baseKey}.${subKey}`;
                }
                result[seriesKey] = points;
                found = true;
            }
            return found;
        };

        // ── Interface metrics ─────────────────────────────────────────────
        // interfaces[i].{receive,transmit,txBytes,rxBytes,txMcs,rxMcs,...}
        if (Array.isArray(raw.interfaces)) {
            for (const iface of raw.interfaces) {
                const ifName = iface.name || iface.id || 'iface';
                for (const [k, v] of Object.entries(iface)) {
                    if (k === 'id' || k === 'name' || k === 'priority') continue;
                    extractMetric(v, `iface.${ifName}.${k}`);
                }
            }
        }

        // ── Top-level metrics (signal, cpu, ping, airTime, etc.) ─────────
        // 'output' is doubly-nested {current:{avg,max}, voltage:{avg,max}} — handled separately below
        const SKIP = new Set(['period','interval','interfaces', 'output',
                              'wirelessActiveInterfaceIds','events','stations','psu','frequency']);
        for (const [k, v] of Object.entries(raw)) {
            if (SKIP.has(k)) continue;
            extractMetric(v, k);
        }

        // ── Doubly-nested: output.current, output.voltage (ONU/fiber optical stats) ──
        if (raw.output && typeof raw.output === 'object' && !Array.isArray(raw.output)) {
            for (const [subKey, subVal] of Object.entries(raw.output)) {
                extractMetric(subVal, `output.${subKey}`);
            }
        }

        return result;
    },

    // Return a brief structural summary for error messages
    _statsDebugSummary(raw) {
        if (!raw) return 'null/empty response';
        if (Array.isArray(raw)) return `array[${raw.length}]`;
        const keys = Object.keys(raw);
        return `keys: [${keys.slice(0, 10).join(', ')}${keys.length > 10 ? '…' : ''}]`;
    },

    // Metric group definitions: which series keys to show and their chart config.
    // Keys match what _parseStats produces from the UISP NMS flat response format
    // (signal, remoteSignal, uplinkCapacity, etc.) as well as the older nested
    // format (wireless.signal, etc.) for backwards compatibility.
    _metricGroups: {
        wireless: {
            title: 'Wireless Signal',
            yLabel: 'dBm',
            series: [
                // NMS flat format (current)
                { key: 'signal',          label: 'Local Signal (dBm)',    color: '#00d4ff', unit: 'dBm', yAxis: 'y' },
                { key: 'remoteSignal',    label: 'Remote Signal (dBm)',   color: '#339af0', unit: 'dBm', yAxis: 'y' },
                { key: 'localChain0',     label: 'Local Chain 0 (dBm)',   color: '#63e6be', unit: 'dBm', yAxis: 'y' },
                { key: 'localChain1',     label: 'Local Chain 1 (dBm)',   color: '#51cf66', unit: 'dBm', yAxis: 'y' },
                { key: 'remoteChain0',    label: 'Remote Chain 0 (dBm)',  color: '#ffd43b', unit: 'dBm', yAxis: 'y' },
                { key: 'remoteChain1',    label: 'Remote Chain 1 (dBm)',  color: '#ff922b', unit: 'dBm', yAxis: 'y' },
                { key: 'signal60g',       label: 'Signal 60GHz (dBm)',    color: '#a9e34b', unit: 'dBm', yAxis: 'y' },
                { key: 'remoteSignal60g', label: 'Remote 60GHz (dBm)',    color: '#845ef7', unit: 'dBm', yAxis: 'y' },
                // Older nested format
                { key: 'wireless.signal',      label: 'Signal (dBm)',     color: '#00d4ff', unit: 'dBm', yAxis: 'y' },
                { key: 'wireless.noiseFloor',  label: 'Noise Floor (dBm)',color: '#ff6b6b', unit: 'dBm', yAxis: 'y' },
                { key: 'wireless.signal0',     label: 'Signal Chain 0',   color: '#74c0fc', unit: 'dBm', yAxis: 'y' },
                { key: 'wireless.signal1',     label: 'Signal Chain 1',   color: '#63e6be', unit: 'dBm', yAxis: 'y' },
            ],
        },
        capacity: {
            title: 'Link Capacity / Score',
            yLabel: 'Mbps / %',
            series: [
                // NMS flat format — capacity values are in bps from UISP; scale to Mbps.
                // Score/utilization values are 0.0–1.0 fractions; scale to %.
                { key: 'uplinkCapacity',      label: 'Uplink Cap (Mbps)',    color: '#51cf66', unit: 'Mbps', yAxis: 'y',  scale: 1e-6 },
                { key: 'downlinkCapacity',    label: 'Downlink Cap (Mbps)',  color: '#339af0', unit: 'Mbps', yAxis: 'y',  scale: 1e-6 },
                { key: 'linkScore',           label: 'Link Score (%)',       color: '#ffd43b', unit: '%',    yAxis: 'y2', scale: 100 },
                { key: 'uplinkScore',         label: 'Uplink Score (%)',     color: '#a9e34b', unit: '%',    yAxis: 'y2', scale: 100 },
                { key: 'downlinkScore',       label: 'Downlink Score (%)',   color: '#ff922b', unit: '%',    yAxis: 'y2', scale: 100 },
                { key: 'uplinkUtilization',   label: 'Uplink Util (%)',      color: '#63e6be', unit: '%',    yAxis: 'y2', scale: 100 },
                { key: 'downlinkUtilization', label: 'Downlink Util (%)',    color: '#845ef7', unit: '%',    yAxis: 'y2', scale: 100 },
                { key: 'airTime',             label: 'Air Time (%)',         color: '#ff6b6b', unit: '%',    yAxis: 'y2', scale: 100 },
                // Older nested format
                { key: 'wireless.txCapacity', label: 'TX Cap (Mbps)',        color: '#51cf66', unit: 'Mbps', yAxis: 'y',  scale: 1e-6 },
                { key: 'wireless.rxCapacity', label: 'RX Cap (Mbps)',        color: '#339af0', unit: 'Mbps', yAxis: 'y',  scale: 1e-6 },
                { key: 'wireless.ccq',        label: 'CCQ (%)',              color: '#845ef7', unit: '%',    yAxis: 'y2', scale: 100 },
            ],
        },
        system: {
            title: 'System (CPU / RAM)',
            yLabel: '%',
            series: [
                { key: 'cpu',   label: 'CPU (%)',    color: '#ff922b', unit: '%', yAxis: 'y' },
                { key: 'ram',   label: 'RAM (%)',    color: '#845ef7', unit: '%', yAxis: 'y' },
            ],
        },
        traffic: {
            // Combined Traffic + Capacity: data-port interfaces in Mbps overlaid with
            // link capacity lines so utilisation is visible at a glance.
            // Bridge/management/loopback interfaces are filtered out automatically.
            title: 'Traffic + Capacity',
            yLabel: 'Mbps',
            series: [
                // Placeholder — _getActiveSeries() builds these dynamically
                { key: '_iface_tx', label: 'TX', color: '#51cf66', unit: 'Mbps', yAxis: 'y', dynamic: 'tx' },
                { key: '_iface_rx', label: 'RX', color: '#339af0', unit: 'Mbps', yAxis: 'y', dynamic: 'rx' },
            ],
        },
        ping: {
            title: 'Ping / Latency',
            yLabel: 'ms',
            series: [
                // UISP NMS: ping = latency avg series stored under plain 'ping' key
                { key: 'ping',         label: 'Latency (ms)',    color: '#ff922b', unit: 'ms', yAxis: 'y' },
                { key: 'ping.max',     label: 'Latency Max (ms)',color: '#ff6b6b', unit: 'ms', yAxis: 'y' },
                // legacy nested format
                { key: 'ping.latency', label: 'Latency (ms)',    color: '#ff922b', unit: 'ms', yAxis: 'y' },
                { key: 'latency',      label: 'Latency (ms)',    color: '#ff922b', unit: 'ms', yAxis: 'y' },
            ],
        },
        fiber: {
            // ONU/OLT/GPON optical power levels.
            // signal = ONU RX power (what ONU receives from OLT, typically -10 to -27 dBm)
            // remoteSignal = ONU TX power as seen by OLT (typically -2 to +3 dBm for GPON)
            // output.current = laser bias current (mA), right axis
            title: 'Optical Power',
            yLabel: 'dBm',
            y2Label: 'mA',
            series: [
                { key: 'signal',          label: 'RX Power (dBm)',    color: '#00d4ff', unit: 'dBm', yAxis: 'y'  },
                { key: 'remoteSignal',    label: 'TX Power (dBm)',    color: '#51cf66', unit: 'dBm', yAxis: 'y'  },
                { key: 'output.current',  label: 'Bias Current (mA)', color: '#ffd43b', unit: 'mA',  yAxis: 'y2' },
            ],
        },
    },

    _getActiveSeries() {
        const group   = this._metricGroups[this.histMetricGroup];
        if (!group) return [];

        const available = Object.keys(this.histData);

        if (this.histMetricGroup === 'traffic') {
            // Combined Traffic + Capacity:
            //   • Capacity lines (uplinkCapacity / downlinkCapacity) in Mbps on left axis
            //   • Per-interface TX/RX in Mbps on left axis  ← same axis = easy comparison
            //   • Bridge, management, loopback interfaces are excluded
            //
            // All values are pre-scaled to Mbps so both traffic and capacity share the same
            // left y-axis with a simple "X Mbps" display (no unit conversion at render time).

            // Exclude loopback, any bridge (br-*, br null, br0, …), null, management interfaces
            const IFACE_EXCLUDE = /^(lo$|br[- ]|br$|null$|management|mgmt)/i;

            // ── Capacity series (bps → Mbps) ──────────────────────────────────
            const capColors = { uplinkCapacity: '#51cf66', downlinkCapacity: '#339af0',
                                'wireless.txCapacity': '#51cf66', 'wireless.rxCapacity': '#339af0' };
            const series = [];
            for (const [capKey, capColor] of Object.entries(capColors)) {
                if (!available.includes(capKey)) continue;
                const label = capKey.includes('uplink') || capKey.includes('tx') ? 'Uplink Cap (Mbps)' : 'Downlink Cap (Mbps)';
                series.push({ key: capKey, label, color: capColor,
                              unit: 'Mbps', yAxis: 'y', scale: 1e-6,
                              borderDash: [6, 3] }); // dashed so caps are visually distinct
            }

            // ── Interface traffic series (B/s → Mbps) ─────────────────────────
            const ifaces = {};
            for (const key of available) {
                const m = key.match(/^iface\.(.+?)\.(transmit|receive|txBytes|rxBytes)$/i);
                if (!m) continue;
                const [, name, type] = m;
                if (IFACE_EXCLUDE.test(name)) continue; // skip bridges/mgmt/loopback
                if (!ifaces[name]) ifaces[name] = {};
                ifaces[name][type] = key;
            }
            const trafficColors = ['#ffd43b','#ff922b','#845ef7','#ff6b6b','#63e6be','#a9e34b','#74c0fc','#f783ac'];
            let ci = 0;
            for (const [name, dirs] of Object.entries(ifaces)) {
                // Prefer rate (transmit/receive) over cumulative totals (txBytes/rxBytes)
                const txKey = dirs.transmit || dirs.txBytes;
                const rxKey = dirs.receive  || dirs.rxBytes;
                // scale: B/s × 8 (bits) ÷ 1e6 (Mbps) = 8e-6
                if (txKey) series.push({ key: txKey, label: `${name} TX`, color: trafficColors[ci++ % trafficColors.length], unit: 'Mbps', yAxis: 'y', scale: 8e-6 });
                if (rxKey) series.push({ key: rxKey, label: `${name} RX`, color: trafficColors[ci++ % trafficColors.length], unit: 'Mbps', yAxis: 'y', scale: 8e-6 });
            }
            return series.filter(s => available.includes(s.key));
        }

        // Standard group: de-dup by first matching key
        const seen = new Set();
        return group.series.filter(s => {
            if (!available.includes(s.key)) return false;
            const normalKey = s.label;
            if (seen.has(normalKey)) return false;
            seen.add(normalKey);
            return true;
        });
    },

    _renderHistChart() {
        const group    = this._metricGroups[this.histMetricGroup] || { title: '', series: [] };
        const seriesDefs = this._getActiveSeries();

        if (!seriesDefs.length) {
            this._histShowState('error',
                `No ${this.histMetricGroup} data available for this device. ` +
                'Try a different metric group or time range.');
            return;
        }

        const datasets = seriesDefs
            .filter(s => !this.hiddenSeries.has(s.key))
            .map(s => {
                const scale = s.scale || 1;
                return {
                    label:           s.label,
                    data:            (this.histData[s.key] || []).map(p => ({
                        x: p.x,
                        y: p.y !== null ? p.y * scale : null,
                    })),
                    borderColor:     s.color,
                    backgroundColor: s.color + '22',
                    borderWidth:     1.5,
                    borderDash:      s.borderDash || [],
                    pointRadius:     0,
                    tension:         0.2,
                    fill:            false,
                    spanGaps:        true,  // connect across null/missing data points
                    yAxisID:         s.yAxis || 'y',
                    _seriesKey:      s.key,
                    _unit:           s.unit,
                };
            });

        // Destroy existing chart
        if (this.histChart) {
            this.histChart.destroy();
            this.histChart = null;
        }

        const ctx = document.getElementById('hist-chart').getContext('2d');
        this.histChart = new Chart(ctx, {
            type: 'line',
            data: { datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#1a1d23',
                        borderColor: '#2d3139',
                        borderWidth: 1,
                        titleColor: '#c9d1d9',
                        bodyColor: '#8b949e',
                        callbacks: {
                            label: ctx => {
                                const unit = ctx.dataset._unit || '';
                                const v    = ctx.parsed.y;
                                if (v === null || v === undefined) return ` ${ctx.dataset.label}: —`;
                                // 'Bps' = raw bytes/s (standalone traffic group, no scale applied)
                                if (unit === 'Bps' || unit === 'B/s')
                                    return ` ${ctx.dataset.label}: ${this._fmtBps(v * 8)}`;
                                // 'Mbps' = already in Mbps (scale was applied when building data)
                                if (unit === 'Mbps')
                                    return ` ${ctx.dataset.label}: ${v.toFixed(2)} Mbps`;
                                return ` ${ctx.dataset.label}: ${v.toFixed(2)} ${unit}`;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        type: 'time',
                        // Always show the full requested time window, even if UISP returned
                        // less data. Prevents the chart from mis-representing the range.
                        min:  this.histRange ? this.histRange.start : undefined,
                        max:  this.histRange ? this.histRange.end   : undefined,
                        time: { tooltipFormat: 'MMM d, HH:mm' },
                        ticks: { color: '#6c757d', maxTicksLimit: 8 },
                        grid:  { color: '#2d3139' },
                    },
                    y: {
                        position: 'left',
                        ticks: {
                            color: '#6c757d',
                            callback: v => {
                                // 'Bps' series = raw bytes/s in data, multiply ×8 for bits/s display
                                const hasRawBps = seriesDefs.some(s => (s.unit === 'Bps' || s.unit === 'B/s') && (s.yAxis || 'y') === 'y');
                                if (hasRawBps) return this._fmtBps(v * 8);
                                // 'Mbps' series = already scaled, just suffix
                                const hasMbps = seriesDefs.some(s => s.unit === 'Mbps' && (s.yAxis || 'y') === 'y');
                                if (hasMbps) return v.toFixed(1) + ' Mbps';
                                return v;
                            },
                        },
                        grid: { color: '#2d3139' },
                    },
                    y2: {
                        position: 'right',
                        ticks: {
                            color: '#6c757d',
                            callback: v => {
                                const hasPercent = seriesDefs.some(s => s.unit === '%'  && s.yAxis === 'y2');
                                if (hasPercent) return v.toFixed(0) + '%';
                                const hasMa      = seriesDefs.some(s => s.unit === 'mA' && s.yAxis === 'y2');
                                if (hasMa)      return v.toFixed(1) + ' mA';
                                return v;
                            },
                        },
                        grid:  { drawOnChartArea: false },
                    },
                },
            },
        });

        // Title + range
        const range = this.histRange;
        const rangeStr = range
            ? `${new Date(range.start).toLocaleString()} → ${new Date(range.end).toLocaleString()}`
            : '';
        document.getElementById('hist-chart-title').textContent = group.title;
        document.getElementById('hist-chart-range').textContent = rangeStr;
        // Reset loading text for next fetch
        document.getElementById('hist-loading-text').textContent = 'Fetching historical data from UISP…';

        // Legend / toggles
        this._renderHistLegend(seriesDefs);

        // Summary table
        this._renderHistTable(seriesDefs);
    },

    _renderHistLegend(seriesDefs) {
        const el = document.getElementById('hist-legend');
        el.innerHTML = seriesDefs.map(s => {
            const hidden = this.hiddenSeries.has(s.key);
            return `<button class="btn btn-xs legend-btn ${hidden ? 'opacity-50' : ''}"
                           style="border-color:${s.color};color:${s.color};background:${s.color}18;"
                           onclick="UISP.toggleSeries(${this.js(s.key)})">
                <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${s.color};margin-right:4px;"></span>
                ${this.escape(s.label)}
            </button>`;
        }).join('');
    },

    toggleSeries(key) {
        if (this.hiddenSeries.has(key)) {
            this.hiddenSeries.delete(key);
        } else {
            this.hiddenSeries.add(key);
        }
        if (this.histData) this._renderHistChart();
    },

    _renderHistTable(seriesDefs) {
        const visibleSeries = seriesDefs.filter(s => !this.hiddenSeries.has(s.key));

        if (!visibleSeries.length) {
            document.getElementById('hist-summary-area').classList.add('d-none');
            return;
        }
        document.getElementById('hist-summary-area').classList.remove('d-none');

        // Build stats: min, max, avg per series (apply same scale as chart)
        const stats = visibleSeries.map(s => {
            const scale = s.scale || 1;
            const vals = (this.histData[s.key] || []).map(p => p.y).filter(v => v !== null)
                                                     .map(v => v * scale);
            if (!vals.length) return { ...s, min: '—', max: '—', avg: '—', last: '—', count: 0 };
            const min = Math.min(...vals);
            const max = Math.max(...vals);
            const avg = vals.reduce((a, b) => a + b, 0) / vals.length;
            const last = vals[vals.length - 1];
            const fmt = v => {
                if (s.unit === 'Bps' || s.unit === 'B/s') return this._fmtBps(v * 8);
                if (s.unit === 'Mbps') return v.toFixed(2) + ' Mbps';
                return v.toFixed(2) + ' ' + s.unit;
            };
            return { ...s, min: fmt(min), max: fmt(max), avg: fmt(avg), last: fmt(last), count: vals.length };
        });

        document.getElementById('hist-table-head').innerHTML =
            `<tr><th>Metric</th><th>Min</th><th>Max</th><th>Avg</th><th>Last</th><th>Points</th></tr>`;

        document.getElementById('hist-table-body').innerHTML = stats.map(s =>
            `<tr>
                <td><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${s.color};margin-right:6px;"></span>${this.escape(s.label)}</td>
                <td>${s.min}</td><td>${s.max}</td><td>${s.avg}</td><td>${s.last}</td>
                <td class="text-muted">${s.count}</td>
            </tr>`
        ).join('');
    },

    _histShowState(state, msg = '') {
        document.getElementById('hist-idle').classList.toggle('d-none',        state !== 'idle');
        document.getElementById('hist-loading').classList.toggle('d-none',     state !== 'loading');
        document.getElementById('hist-chart-area').classList.toggle('d-none',  state !== 'chart');

        const errEl = document.getElementById('hist-error');
        errEl.classList.toggle('d-none', state !== 'error');
        if (state === 'error') errEl.textContent = msg;
    },

    // ── Export ────────────────────────────────────────────────────────────────
    exportHistCSV() {
        if (!this.histData) return;
        const seriesDefs = this._getActiveSeries().filter(s => !this.hiddenSeries.has(s.key));
        if (!seriesDefs.length) return;

        // Collect all timestamps
        const tsSet = new Set();
        for (const s of seriesDefs) {
            (this.histData[s.key] || []).forEach(p => tsSet.add(p.x));
        }
        const timestamps = [...tsSet].sort((a, b) => a - b);

        // Build lookup maps
        const maps = seriesDefs.map(s => {
            const m = {};
            (this.histData[s.key] || []).forEach(p => { m[p.x] = p.y; });
            return m;
        });

        const header = 'Timestamp,' + seriesDefs.map(s => s.label).join(',');
        const rows = timestamps.map(t => {
            return new Date(t).toISOString() + ',' + maps.map(m => m[t] !== undefined ? m[t] : '').join(',');
        });

        const blob = new Blob([header + '\n' + rows.join('\n')], { type: 'text/csv' });
        this._download(blob, `uisp_stats_${this.selectedDeviceId}_${Date.now()}.csv`);
    },

    exportHistJSON() {
        if (!this.histData) return;
        const seriesDefs = this._getActiveSeries().filter(s => !this.hiddenSeries.has(s.key));
        const out = {};
        for (const s of seriesDefs) out[s.key] = this.histData[s.key];
        const blob = new Blob([JSON.stringify(out, null, 2)], { type: 'application/json' });
        this._download(blob, `uisp_stats_${this.selectedDeviceId}_${Date.now()}.json`);
    },

    _download(blob, name) {
        const a = document.createElement('a');
        a.href     = URL.createObjectURL(blob);
        a.download = name;
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 5000);
    },

    // ── Formatting helpers ────────────────────────────────────────────────────
    escape(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    },

    js(v) {
        return this.escape(JSON.stringify(String(v ?? '')));
    },

    _fmtRelTime(isoStr) {
        const d = new Date(isoStr);
        if (isNaN(d)) return '';
        const s = Math.floor((Date.now() - d) / 1000);
        if (s < 60)      return 'just now';
        if (s < 3600)    return Math.floor(s / 60)   + 'm ago';
        if (s < 86400)   return Math.floor(s / 3600) + 'h ago';
        return Math.floor(s / 86400) + 'd ago';
    },

    _fmtUptime(seconds) {
        if (!seconds && seconds !== 0) return '';
        const d = Math.floor(seconds / 86400);
        const h = Math.floor((seconds % 86400) / 3600);
        const m = Math.floor((seconds % 3600) / 60);
        if (d > 0) return `${d}d ${h}h ${m}m`;
        if (h > 0) return `${h}h ${m}m`;
        return `${m}m`;
    },

    _fmtBps(bits) {
        if (bits === null || bits === undefined) return '—';
        if (bits >= 1e9)  return (bits / 1e9).toFixed(2)  + ' Gbps';
        if (bits >= 1e6)  return (bits / 1e6).toFixed(2)  + ' Mbps';
        if (bits >= 1e3)  return (bits / 1e3).toFixed(1)  + ' Kbps';
        return bits.toFixed(0) + ' bps';
    },
};

document.addEventListener('DOMContentLoaded', () => UISP.init());
</script>

<style>
/* Site picker (used in reassign device modal) */
.site-picker-list {
    border: 1px solid #2d3139;
    border-radius: .375rem;
    max-height: 240px;
    overflow-y: auto;
}
.site-picker-item {
    padding: .35rem .75rem;
    cursor: pointer;
    font-size: .875rem;
    border-bottom: 1px solid rgba(255,255,255,.05);
    transition: background .1s;
}
.site-picker-item:last-child { border-bottom: none; }
.site-picker-item:hover { background: rgba(255,255,255,.06); }
.site-picker-item.selected { background: rgba(13,110,253,.2); color: #74b9ff; font-weight: 500; }

/* ── UISP Dashboard specific styles ───────────────────────────── */
.status-dot {
    display: inline-block;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    flex-shrink: 0;
}

.device-row:hover {
    background: rgba(13, 110, 253, 0.08);
}

.device-row-selected {
    background: rgba(13, 110, 253, 0.14) !important;
    border-left: 3px solid #0d6efd;
}

.overview-table td {
    padding: 0.3rem 0.75rem;
    border-bottom: 1px solid rgba(255,255,255,0.05);
    vertical-align: top;
}

.overview-table td:first-child {
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.legend-btn {
    font-size: 0.75rem;
    padding: 0.15rem 0.5rem;
    border-radius: 4px;
    transition: opacity 0.15s;
}

.manage-server-row:hover {
    background: rgba(255,255,255,0.03);
}

#device-list .device-row:last-child {
    border-bottom: none;
}

/* Add Device Wizard */
.aw-type-card {
    border: 2px solid #2d3139;
    border-radius: .5rem;
    padding: 1.5rem 1rem;
    text-align: center;
    cursor: pointer;
    transition: border-color .15s, background .15s;
    height: 100%;
}
.aw-type-card:hover { border-color: #0d6efd; background: rgba(13,110,253,.05); }
.aw-type-card.selected { border-color: #0d6efd; background: rgba(13,110,253,.1); }

.aw-step-bar {
    display: flex;
    align-items: center;
    gap: 0;
    font-size: .78rem;
    color: #6c757d;
    margin-bottom: .5rem;
}
.aw-step-node {
    display: flex;
    align-items: center;
    gap: .4rem;
    white-space: nowrap;
}
.aw-step-circle {
    width: 22px;
    height: 22px;
    border-radius: 50%;
    border: 2px solid #495057;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: .7rem;
    font-weight: 600;
    flex-shrink: 0;
    color: #6c757d;
}
.aw-step-node.active .aw-step-circle { border-color: #0d6efd; background: #0d6efd; color: #fff; }
.aw-step-node.done .aw-step-circle { border-color: #198754; background: #198754; color: #fff; }
.aw-step-node.active { color: #e9ecef; font-weight: 500; }
.aw-step-connector { flex: 1; height: 2px; background: #2d3139; margin: 0 .4rem; min-width: 20px; }
.aw-step-connector.done { background: #198754; }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
