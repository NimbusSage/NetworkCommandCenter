<?php
/**
 * UISP Site Explorer
 *
 * Browse, create, edit, and delete UISP NMS sites. Mirrors the site management
 * capabilities of the native UISP UI but without the lag.
 *
 * Site CRUD endpoints:
 *   GET  /api/v2.1/sites            — list (used via list_sites_slim)
 *   GET  /api/v2.1/sites/{id}       — full detail (get_site)
 *   POST /api/v2.1/sites            — create (create_site)
 *   PUT  /api/v2.1/sites/{id}       — update via read-modify-write (update_site)
 *   DELETE /api/v2.1/sites/{id}     — delete if no devices (delete_site)
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_auth();
require_permission('tools.uisp');

$page_title = 'Site Explorer';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="content-wrapper">

    <!-- ── Page header ─────────────────────────────────────────────────────── -->
    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0 fw-bold">
                <i class="fa-solid fa-map-location-dot me-2 text-primary"></i>Site Explorer
            </h4>
            <div class="text-muted small mt-1">Browse, create, and manage UISP network sites</div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-sm btn-success" onclick="SITES.openCreateModal()" id="btn-create-site" disabled>
                <i class="fa-solid fa-plus me-1"></i>New Site
            </button>
            <button class="btn btn-sm btn-outline-primary" onclick="SITES.loadSites(true)" id="btn-refresh-sites" disabled>
                <i class="fa-solid fa-rotate-right me-1"></i>Force Refresh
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
                            onchange="SITES.setActiveServer(this.value)">
                        <option value="">— Select a server —</option>
                    </select>
                </div>
                <span id="sites-count-badge" class="small text-muted d-none">
                    <i class="fa-solid fa-map-pin me-1"></i>
                    <span id="sites-showing">0</span> of <span id="sites-total">0</span> sites
                </span>
                <span id="cache-age-badge" class="small d-none" title="When sites were last fetched from UISP">
                    <i class="fa-solid fa-clock me-1"></i><span id="cache-age-text"></span>
                </span>
            </div>
        </div>
    </div>

    <!-- ── Main two-panel layout ────────────────────────────────────────────── -->
    <div class="d-flex gap-3" id="site-explorer-panels" style="min-height:calc(100vh - 240px)">

        <!-- Left panel: site list -->
        <div id="sites-left-panel" class="flex-shrink-0 d-flex flex-column"
             style="width:320px;min-width:280px">

            <!-- Search + filters -->
            <div class="ncc-card mb-2">
                <div class="ncc-card-body py-2 px-3">
                    <input type="text" id="site-search" class="form-control form-control-sm mb-2"
                           placeholder="Search name or address…"
                           autocomplete="off"
                           oninput="SITES.applyFilter()">
                    <div class="d-flex gap-1 flex-wrap mb-1" id="type-filters">
                        <button class="btn btn-xs btn-primary"    data-tf="all"      onclick="SITES.setTypeFilter('all')">All</button>
                        <button class="btn btn-xs btn-outline-secondary" data-tf="site"    onclick="SITES.setTypeFilter('site')">Hub</button>
                        <button class="btn btn-xs btn-outline-secondary" data-tf="endpoint" onclick="SITES.setTypeFilter('endpoint')">Subscriber</button>
                    </div>
                    <div class="d-flex gap-1 flex-wrap" id="status-filters">
                        <button class="btn btn-xs btn-primary"    data-sf="all"      onclick="SITES.setStatusFilter('all')">All Status</button>
                        <button class="btn btn-xs btn-outline-secondary" data-sf="active"   onclick="SITES.setStatusFilter('active')">Active</button>
                        <button class="btn btn-xs btn-outline-secondary" data-sf="inactive" onclick="SITES.setStatusFilter('inactive')">Inactive</button>
                    </div>
                </div>
            </div>

            <!-- Site list (scrollable) -->
            <div class="ncc-card flex-grow-1 d-flex flex-column overflow-hidden">
                <div id="sites-loading" class="text-center text-muted py-4 small d-none">
                    <span class="spinner-border spinner-border-sm me-2"></span>Loading sites…
                </div>
                <div id="sites-error" class="alert alert-danger alert-sm m-2 d-none" style="font-size:.8rem"></div>
                <div id="sites-empty" class="text-center text-muted py-5 small d-none">
                    <i class="fa-solid fa-magnifying-glass d-block mb-2" style="font-size:1.5rem"></i>
                    No sites match your filter
                </div>
                <div id="site-list" class="overflow-y-auto flex-grow-1" style="max-height:calc(100vh - 340px)"></div>
            </div>
        </div>

        <!-- Right panel: site detail -->
        <div id="sites-right-panel" class="flex-grow-1 d-flex flex-column">
            <!-- Empty state -->
            <div id="site-detail-empty" class="ncc-card flex-grow-1 d-flex align-items-center justify-content-center text-center text-muted">
                <div>
                    <i class="fa-solid fa-map-location-dot d-block mb-3" style="font-size:2.5rem;opacity:.25"></i>
                    <div class="small">Select a site from the list to view details</div>
                </div>
            </div>

            <!-- Site detail (hidden until site selected) -->
            <div id="site-detail" class="d-none d-flex flex-column flex-grow-1">

                <!-- Detail header -->
                <div class="ncc-card mb-2">
                    <div class="ncc-card-body py-2 px-3">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span id="detail-status-dot" class="site-status-dot"></span>
                            <span id="detail-name" class="fw-semibold fs-6 text-truncate" style="max-width:300px"></span>
                            <span id="detail-type-badge"></span>
                            <span id="detail-status-badge"></span>
                            <span id="detail-suspended-badge" class="d-none badge bg-warning text-dark">Suspended</span>
                            <div class="ms-auto d-flex gap-2">
                                <button class="btn btn-sm btn-outline-secondary" onclick="SITES.openEditModal()" id="btn-edit-site">
                                    <i class="fa-solid fa-pen me-1"></i>Edit
                                </button>
                                <button class="btn btn-sm btn-outline-danger" onclick="SITES.confirmDeleteSite()" id="btn-delete-site">
                                    <i class="fa-solid fa-trash me-1"></i>Delete
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tabs -->
                <ul class="nav nav-tabs border-bottom px-3 pt-1 mb-0" id="site-detail-tabs" style="background:var(--ncc-card-bg,#1a1d23);border-radius:.375rem .375rem 0 0">
                    <li class="nav-item">
                        <a class="nav-link active" href="#" data-stab="overview"
                           onclick="SITES.switchSiteTab('overview'); return false;">
                            <i class="fa-solid fa-circle-info me-1"></i>Overview
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#" data-stab="devices"
                           onclick="SITES.switchSiteTab('devices'); return false;">
                            <i class="fa-solid fa-microchip me-1"></i>Devices
                            <span id="detail-device-count" class="badge bg-secondary ms-1 d-none"></span>
                        </a>
                    </li>
                </ul>

                <!-- Tab content -->
                <div class="ncc-card flex-grow-1 rounded-top-0" style="border-top:none;border-radius:0 0 .375rem .375rem">
                    <div class="ncc-card-body p-3">

                        <!-- Overview tab -->
                        <div id="stab-overview">
                            <div id="site-overview-loading" class="text-center text-muted py-4 small">
                                <span class="spinner-border spinner-border-sm me-2"></span>Loading site details…
                            </div>
                            <div id="site-overview-content" class="d-none"></div>
                        </div>

                        <!-- Devices tab -->
                        <div id="stab-devices" class="d-none">
                            <div class="d-flex justify-content-end mb-2">
                                <button class="btn btn-sm btn-success" onclick="SITES.openAddDeviceModal()">
                                    <i class="fa-solid fa-plus me-1"></i>Add Device
                                </button>
                            </div>
                            <div id="site-devices-loading" class="text-center text-muted py-4 small d-none">
                                <span class="spinner-border spinner-border-sm me-2"></span>Loading devices…
                            </div>
                            <div id="site-devices-content"></div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div><!-- /.site-explorer-panels -->

</div><!-- /.content-wrapper -->

<!-- ── Create Site Modal ──────────────────────────────────────────────────── -->
<div class="modal fade" id="createSiteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
            <div class="modal-header" style="border-bottom:1px solid #2d3139">
                <h6 class="modal-title">
                    <i class="fa-solid fa-plus me-2 text-success"></i>New Site
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="create-alert" class="alert alert-sm py-2 d-none" style="font-size:.82rem"></div>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small text-muted mb-1">Site Name <span class="text-danger">*</span></label>
                        <input type="text" id="create-name" class="form-control form-control-sm"
                               placeholder="e.g. Tower Site 1 or John Smith" maxlength="200">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Type</label>
                        <select id="create-type" class="form-select form-select-sm">
                            <option value="site">Hub / Aggregation Site</option>
                            <option value="endpoint">Subscriber / Endpoint</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small text-muted mb-1">Address</label>
                        <input type="text" id="create-address" class="form-control form-control-sm"
                               placeholder="e.g. 123 Main St, Springfield">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Latitude</label>
                        <input type="number" id="create-lat" class="form-control form-control-sm"
                               step="0.00001" placeholder="e.g. 43.6510">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Longitude</label>
                        <input type="number" id="create-lon" class="form-control form-control-sm"
                               step="0.00001" placeholder="e.g. -79.3470">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Height (m)</label>
                        <input type="number" id="create-height" class="form-control form-control-sm"
                               step="0.1" min="0" placeholder="e.g. 30">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small text-muted mb-1">Notes</label>
                        <textarea id="create-note" class="form-control form-control-sm" rows="2"
                                  placeholder="Optional notes visible in UISP"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Contact Name</label>
                        <input type="text" id="create-contact-name" class="form-control form-control-sm"
                               placeholder="Optional contact person">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Contact Email</label>
                        <input type="email" id="create-contact-email" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Contact Phone</label>
                        <input type="tel" id="create-contact-phone" class="form-control form-control-sm">
                    </div>
                </div>
            </div>
            <div class="modal-footer" style="border-top:1px solid #2d3139">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-success" id="btn-create-site-modal" onclick="SITES.createSite()">
                    <i class="fa-solid fa-plus me-1"></i>Create Site
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── Edit Site Modal ────────────────────────────────────────────────────── -->
<div class="modal fade" id="editSiteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
            <div class="modal-header" style="border-bottom:1px solid #2d3139">
                <h6 class="modal-title">
                    <i class="fa-solid fa-pen me-2 text-primary"></i>Edit Site
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="edit-alert" class="alert alert-sm py-2 d-none" style="font-size:.82rem"></div>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small text-muted mb-1">Site Name <span class="text-danger">*</span></label>
                        <input type="text" id="edit-name" class="form-control form-control-sm" maxlength="200">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Type</label>
                        <select id="edit-type" class="form-select form-select-sm">
                            <option value="site">Hub / Aggregation</option>
                            <option value="endpoint">Subscriber / Endpoint</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small text-muted mb-1">Address</label>
                        <input type="text" id="edit-address" class="form-control form-control-sm"
                               placeholder="e.g. 123 Main St, Springfield">
                    </div>
                    <div class="col-12">
                        <label class="form-label small text-muted mb-1">Notes</label>
                        <textarea id="edit-note" class="form-control form-control-sm" rows="2"
                                  placeholder="Optional notes visible in UISP"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Latitude</label>
                        <input type="number" id="edit-lat" class="form-control form-control-sm"
                               step="0.00001" placeholder="e.g. 43.651">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Longitude</label>
                        <input type="number" id="edit-lon" class="form-control form-control-sm"
                               step="0.00001" placeholder="e.g. -79.347">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Height (m)</label>
                        <input type="number" id="edit-height" class="form-control form-control-sm"
                               step="0.1" min="0" placeholder="e.g. 30">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small text-muted mb-1">Contact Name</label>
                        <input type="text" id="edit-contact-name" class="form-control form-control-sm"
                               placeholder="Optional contact person">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Contact Phone</label>
                        <input type="tel" id="edit-contact-phone" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Contact Email</label>
                        <input type="email" id="edit-contact-email" class="form-control form-control-sm">
                    </div>
                </div>
            </div>
            <div class="modal-footer" style="border-top:1px solid #2d3139">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="btn-save-site" onclick="SITES.saveSite()">
                    <i class="fa-solid fa-floppy-disk me-1"></i>Save Changes
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── Delete Confirmation Modal ─────────────────────────────────────────── -->
<div class="modal fade" id="deleteSiteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px">
        <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
            <div class="modal-header" style="border-bottom:1px solid #2d3139">
                <h6 class="modal-title text-danger">
                    <i class="fa-solid fa-triangle-exclamation me-2"></i>Delete Site
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="delete-alert" class="alert alert-sm py-2 d-none" style="font-size:.82rem"></div>
                <p class="mb-1" style="font-size:.9rem">
                    Delete site <strong id="delete-site-name"></strong>?
                </p>
                <p class="text-muted small mb-0">
                    This cannot be undone. Sites with devices assigned cannot be deleted — remove or move all devices first.
                </p>
            </div>
            <div class="modal-footer" style="border-top:1px solid #2d3139">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-danger" onclick="SITES.deleteSite()">
                    <i class="fa-solid fa-trash me-1"></i>Delete
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── Move Device Modal ──────────────────────────────────────────────────── -->
<div class="modal fade" id="moveDeviceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px">
        <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
            <div class="modal-header" style="border-bottom:1px solid #2d3139">
                <h6 class="modal-title"><i class="fa-solid fa-right-left me-2 text-warning"></i>Move Device to Site</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="move-device-alert" class="alert alert-danger alert-sm py-2 d-none" style="font-size:.82rem"></div>
                <p class="small text-muted mb-2">Select the destination site for <strong id="move-device-name"></strong>:</p>
                <input type="text" id="move-device-site-search" class="form-control form-control-sm mb-1"
                       placeholder="Search sites…" autocomplete="off"
                       oninput="SITES._renderMoveSiteList(this.value)">
                <div class="d-flex justify-content-between mb-1 px-1">
                    <span id="move-site-count" class="text-muted" style="font-size:.75rem"></span>
                    <span id="move-site-selected-name" class="text-info fw-semibold" style="font-size:.75rem"></span>
                </div>
                <div id="move-device-site-list" class="site-picker-list"></div>
            </div>
            <div class="modal-footer" style="border-top:1px solid #2d3139">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-warning" id="btn-move-device" onclick="SITES.moveDevice()">
                    <i class="fa-solid fa-right-left me-1"></i>Move Device
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── Add Device Modal ───────────────────────────────────────────────────── -->
<div class="modal fade" id="addDeviceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
            <div class="modal-header" style="border-bottom:1px solid #2d3139">
                <h6 class="modal-title"><i class="fa-solid fa-plus me-2 text-success"></i>Add Device to Site</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="add-device-alert" class="alert alert-danger alert-sm py-2 d-none" style="font-size:.82rem"></div>
                <input type="text" id="add-device-search" class="form-control form-control-sm mb-2"
                       placeholder="Search by name or IP…" autocomplete="off"
                       oninput="SITES._filterAddDeviceList()">
                <div id="add-device-loading" class="text-center text-muted py-3 small">
                    <span class="spinner-border spinner-border-sm me-2"></span>Loading devices…
                </div>
                <div id="add-device-list" class="d-none" style="max-height:340px;overflow-y:auto">
                    <!-- Device rows injected by JS -->
                </div>
            </div>
            <div class="modal-footer" style="border-top:1px solid #2d3139">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<style>
/* Site picker (used in move/add device modals) */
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

/* Site list rows */
.site-row {
    cursor: pointer;
    border-bottom: 1px solid #2d3139;
    transition: background .1s;
    padding: .5rem .75rem;
}
.site-row:last-child { border-bottom: none; }
.site-row:hover { background: rgba(255,255,255,.04); }
.site-row.active { background: rgba(13,110,253,.15); }

/* Status dots in list */
.site-dot {
    width: 8px; height: 8px;
    border-radius: 50%;
    flex-shrink: 0;
    margin-top: 5px;
}
.site-dot-active   { background: #51cf66; box-shadow: 0 0 4px #51cf6680; }
.site-dot-inactive { background: #868e96; }
.site-dot-suspended { background: #ffd43b; }

/* Larger status dot in detail header */
.site-status-dot {
    display: inline-block;
    width: 10px; height: 10px;
    border-radius: 50%;
    flex-shrink: 0;
}

/* Type badges */
.badge-hub { background: #1c3f6e; color: #74b9ff; font-size: .68rem; }
.badge-sub { background: #1c3f1c; color: #69db7c; font-size: .68rem; }

/* Overview table */
.site-info-table td:first-child {
    color: #8b949e; white-space: nowrap; width: 35%; padding: .3rem .5rem;
}
.site-info-table td:last-child { padding: .3rem .5rem; word-break: break-word; }
</style>

<script>
const SITES = {

    // ── State ─────────────────────────────────────────────────────────────────
    servers:          [],
    activeServerId:   null,
    sites:            [],   // slim site list [{id,name,type,status,suspended,parentId,parentName,deviceCount,address}]
    filteredSites:    [],
    selectedSiteId:   null,
    loadedSite:       null, // full site object from get_site
    activeSiteTab:    'overview',
    siteDevicesLoaded: false,
    siteDetailLoaded:  false,
    _typeFilter:   'all',
    _statusFilter: 'all',

    MAX_DISPLAY: 300,
    SETTINGS_KEY: 'ncc_sites_settings',

    // ── Bootstrap ─────────────────────────────────────────────────────────────
    async init() {
        // Restore persisted server preference
        try {
            const s = JSON.parse(localStorage.getItem(this.SETTINGS_KEY) || '{}');
            if (s.serverId) this._pendingServerId = s.serverId;
        } catch {}

        // Pre-select from URL ?server_id=&site_id=
        const params = new URLSearchParams(location.search);
        if (params.get('server_id')) this._pendingServerId = params.get('server_id');
        if (params.get('site_id'))   this._pendingSiteId   = params.get('site_id');

        await this.loadServers();
    },

    // ── Servers ───────────────────────────────────────────────────────────────
    async loadServers() {
        try {
            const data = await NCC.api('/api/uisp.php?action=list_servers');
            this.servers = data.servers || [];
            const sel = document.getElementById('server-select');
            sel.innerHTML = '<option value="">— Select a server —</option>'
                + this.servers.map(s =>
                    `<option value="${s.id}"${this._pendingServerId == s.id ? ' selected' : ''}>${this.escape(s.label)}</option>`
                ).join('');

            if (this._pendingServerId) {
                await this.setActiveServer(this._pendingServerId);
            }
        } catch(e) {
            NCC.toast('Failed to load servers: ' + e.message, 'error');
        }
    },

    async setActiveServer(id) {
        id = parseInt(id) || null;
        this.activeServerId = id;
        this.sites          = [];
        this.filteredSites  = [];
        this.selectedSiteId = null;
        this.loadedSite     = null;
        document.getElementById('site-list').innerHTML = '';
        document.getElementById('site-detail').classList.add('d-none');
        document.getElementById('site-detail-empty').classList.remove('d-none');
        document.getElementById('btn-create-site').disabled  = !id;
        document.getElementById('btn-refresh-sites').disabled = !id;

        try {
            const s = JSON.parse(localStorage.getItem(this.SETTINGS_KEY) || '{}');
            s.serverId = id;
            localStorage.setItem(this.SETTINGS_KEY, JSON.stringify(s));
        } catch {}

        if (!id) {
            document.getElementById('sites-count-badge').classList.add('d-none');
            document.getElementById('cache-age-badge').classList.add('d-none');
            return;
        }
        await this.loadSites();
    },

    // ── Site list ─────────────────────────────────────────────────────────────
    async loadSites(force = false) {
        const serverId = this.activeServerId;
        if (!serverId) return;

        document.getElementById('sites-loading').classList.remove('d-none');
        document.getElementById('sites-error').classList.add('d-none');
        document.getElementById('site-list').innerHTML = '';

        try {
            const data = await NCC.api(
                `/api/uisp.php?action=list_sites_slim&server_id=${serverId}${force ? '&force=1' : ''}`
            );
            if (serverId !== this.activeServerId) return;
            this.sites = data.sites || [];

            // Cache age badge
            if (data.cached_at) {
                const ageMin = Math.round((Date.now()/1000 - data.cached_at) / 60);
                const cls    = ageMin < 10 ? 'text-success' : ageMin < 25 ? 'text-warning' : 'text-muted';
                document.getElementById('cache-age-text').textContent = ageMin < 1 ? 'just now' : `${ageMin}m ago`;
                document.getElementById('cache-age-text').className = cls;
                document.getElementById('cache-age-badge').classList.remove('d-none');
            }

            this.applyFilter();

            // Deep-link: pre-select a site from URL params
            if (this._pendingSiteId) {
                const pid = this._pendingSiteId;
                delete this._pendingSiteId;
                if (this.sites.find(s => s.id === pid)) {
                    await this.selectSite(pid);
                }
            }
        } catch(e) {
            if (serverId !== this.activeServerId) return;
            document.getElementById('sites-error').textContent = e.message;
            document.getElementById('sites-error').classList.remove('d-none');
        } finally {
            document.getElementById('sites-loading').classList.add('d-none');
        }
    },

    setTypeFilter(f) {
        this._typeFilter = f;
        document.querySelectorAll('#type-filters button').forEach(b => {
            b.classList.toggle('btn-primary', b.dataset.tf === f);
            b.classList.toggle('btn-outline-secondary', b.dataset.tf !== f);
        });
        this.applyFilter();
    },

    setStatusFilter(f) {
        this._statusFilter = f;
        document.querySelectorAll('#status-filters button').forEach(b => {
            b.classList.toggle('btn-primary', b.dataset.sf === f);
            b.classList.toggle('btn-outline-secondary', b.dataset.sf !== f);
        });
        this.applyFilter();
    },

    applyFilter() {
        const q      = (document.getElementById('site-search')?.value || '').toLowerCase().trim();
        const tf     = this._typeFilter;
        const sf     = this._statusFilter;

        this.filteredSites = this.sites.filter(s => {
            if (tf !== 'all' && s.type !== tf) return false;
            if (sf !== 'all' && s.status !== sf) return false;
            if (q) {
                const hay = ((s.name || '') + ' ' + (s.address || '') + ' ' + (s.parentName || '')).toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        this.renderList();
    },

    renderList() {
        const total    = this.sites.length;
        const filtered = this.filteredSites.length;
        const shown    = Math.min(filtered, this.MAX_DISPLAY);

        document.getElementById('sites-total').textContent    = total.toLocaleString();
        document.getElementById('sites-showing').textContent  = filtered.toLocaleString() + (filtered > shown ? ` (showing ${shown})` : '');
        document.getElementById('sites-count-badge').classList.toggle('d-none', total === 0);
        document.getElementById('sites-empty').classList.toggle('d-none', filtered > 0);

        const display = this.filteredSites.slice(0, this.MAX_DISPLAY);
        const html = display.map(s => {
            const dotCls = s.suspended ? 'site-dot-suspended' : (s.status === 'active' ? 'site-dot-active' : 'site-dot-inactive');
            const typeLbl = s.type === 'site' ? '<span class="badge badge-hub ms-1">Hub</span>' : '<span class="badge badge-sub ms-1">Sub</span>';
            const devBadge = s.deviceCount > 0 ? `<span class="badge bg-secondary" style="font-size:.65rem">${s.deviceCount}</span>` : '';
            const addrLine = s.address ? `<div class="text-muted" style="font-size:.72rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${this.escape(s.address)}</div>` : '';
            const active   = s.id === this.selectedSiteId ? ' active' : '';
            return `<div class="site-row${active}" onclick="SITES.selectSite(${this.js(s.id)})" data-site-id="${this.escape(s.id)}">
                <div class="d-flex align-items-start gap-2">
                    <span class="site-dot ${dotCls} mt-1"></span>
                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex align-items-center gap-1">
                            <span class="fw-medium text-truncate" style="font-size:.85rem;max-width:180px">${this.escape(s.name)}</span>
                            ${typeLbl}
                            <span class="ms-auto">${devBadge}</span>
                        </div>
                        ${addrLine}
                    </div>
                </div>
            </div>`;
        }).join('');

        document.getElementById('site-list').innerHTML = html;
    },

    // ── Site detail ───────────────────────────────────────────────────────────
    async selectSite(siteId) {
        if (this.selectedSiteId === siteId) return;
        this.selectedSiteId   = siteId;
        this.loadedSite       = null;
        this.siteDetailLoaded = false;
        this.siteDevicesLoaded = false;
        this.activeSiteTab    = 'overview';

        // Highlight row
        document.querySelectorAll('.site-row').forEach(r => {
            r.classList.toggle('active', r.dataset.siteId === siteId);
        });

        // Show detail panel
        document.getElementById('site-detail-empty').classList.add('d-none');
        document.getElementById('site-detail').classList.remove('d-none');

        // Reset tabs
        document.querySelectorAll('#site-detail-tabs .nav-link').forEach(a => {
            a.classList.toggle('active', a.dataset.stab === 'overview');
        });
        document.getElementById('stab-overview').classList.remove('d-none');
        document.getElementById('stab-devices').classList.add('d-none');

        // Populate header from slim list immediately (no wait)
        const slim = this.sites.find(s => s.id === siteId);
        if (slim) this._updateDetailHeader(slim);

        // Load full detail
        await this.loadSiteDetail(siteId);
    },

    _updateDetailHeader(s) {
        const dotCls = s.suspended ? 'site-dot-suspended' : (s.status === 'active' ? 'site-dot-active' : 'site-dot-inactive');
        document.getElementById('detail-status-dot').className = `site-status-dot ${dotCls} me-1`;
        document.getElementById('detail-name').textContent = s.name || s.id;
        document.getElementById('detail-type-badge').innerHTML =
            s.type === 'site'
                ? '<span class="badge badge-hub">Hub</span>'
                : '<span class="badge badge-sub">Subscriber</span>';
        document.getElementById('detail-status-badge').innerHTML =
            `<span class="badge ${s.status === 'active' ? 'bg-success' : 'bg-secondary'}">${this.escape(s.status)}</span>`;
        document.getElementById('detail-suspended-badge').classList.toggle('d-none', !s.suspended);

        // Device count badge on Devices tab
        const dcBadge = document.getElementById('detail-device-count');
        if (s.deviceCount > 0) {
            dcBadge.textContent = s.deviceCount;
            dcBadge.classList.remove('d-none');
        } else {
            dcBadge.classList.add('d-none');
        }
    },

    async loadSiteDetail(siteId, force = false) {
        const loading = document.getElementById('site-overview-loading');
        const content = document.getElementById('site-overview-content');
        loading.classList.remove('d-none');
        content.classList.add('d-none');

        try {
            const data = await NCC.api(
                `/api/uisp.php?action=get_site&server_id=${this.activeServerId}&site_id=${encodeURIComponent(siteId)}${force ? '&force=1' : ''}`
            );
            if (siteId !== this.selectedSiteId) return;
            this.loadedSite = data;
            this.siteDetailLoaded = true;

            // Re-render header with authoritative data
            this._updateDetailHeader({
                id:          data.identification?.id   || siteId,
                name:        data.identification?.name || siteId,
                type:        data.identification?.type || 'site',
                status:      data.identification?.status || 'inactive',
                suspended:   data.identification?.suspended || false,
                deviceCount: data.description?.deviceCount || 0,
            });

            this._renderOverview(data);

        } catch(e) {
            if (siteId !== this.selectedSiteId) return;
            content.innerHTML = `<div class="alert alert-danger alert-sm" style="font-size:.82rem">${this.escape(e.message)}</div>`;
            content.classList.remove('d-none');
        } finally {
            loading.classList.add('d-none');
        }
    },

    _renderOverview(site) {
        const id   = site.identification || {};
        const desc = site.description    || {};
        const par  = id.parent           || {};
        const loc  = desc.location       || {};
        const con  = desc.contact        || {};

        const row = (label, val) => val != null && val !== ''
            ? `<tr><td>${label}</td><td>${this.escape(String(val))}</td></tr>` : '';

        let html = '<div class="row g-3">';

        // Identity card
        html += `<div class="col-md-6">
            <div class="ncc-card h-100">
                <div class="ncc-card-header"><i class="fa-solid fa-id-card me-2"></i>Identity</div>
                <div class="ncc-card-body p-0">
                    <table class="table table-sm small mb-0 site-info-table">
                        ${row('Name',   id.name)}
                        ${row('Type',   id.type === 'site' ? 'Hub / Aggregation' : 'Subscriber / Endpoint')}
                        ${row('Status', id.status)}
                        ${row('Suspended', id.suspended ? 'Yes' : null)}
                        ${row('Parent Site', par.name)}
                        ${row('Site ID', id.id)}
                        ${row('UCRM ID', desc.ucrmId)}
                    </table>
                </div>
            </div>
        </div>`;

        // Location / address card
        html += `<div class="col-md-6">
            <div class="ncc-card h-100">
                <div class="ncc-card-header"><i class="fa-solid fa-location-dot me-2"></i>Location</div>
                <div class="ncc-card-body p-0">
                    <table class="table table-sm small mb-0 site-info-table">
                        ${row('Address', desc.address)}
                        ${row('Latitude',  loc.latitude  != null ? loc.latitude  : null)}
                        ${row('Longitude', loc.longitude != null ? loc.longitude : null)}
                        ${row('Height',    desc.height   != null ? desc.height + ' m' : null)}
                        ${row('Elevation', desc.elevation != null ? desc.elevation + ' m' : null)}
                    </table>
                </div>
            </div>
        </div>`;

        // Notes & contact
        const hasContact = con.name || con.phone || con.email || desc.note;
        if (hasContact) {
            html += `<div class="col-md-6">
                <div class="ncc-card h-100">
                    <div class="ncc-card-header"><i class="fa-solid fa-address-card me-2"></i>Contact & Notes</div>
                    <div class="ncc-card-body p-0">
                        <table class="table table-sm small mb-0 site-info-table">
                            ${row('Contact', con.name)}
                            ${row('Phone',   con.phone)}
                            ${row('Email',   con.email)}
                            ${desc.note ? `<tr><td>Notes</td><td style="white-space:pre-wrap">${this.escape(desc.note)}</td></tr>` : ''}
                        </table>
                    </div>
                </div>
            </div>`;
        }

        // Connectivity summary
        const endpointCount = (desc.endpoints || []).length;
        html += `<div class="col-md-6">
            <div class="ncc-card h-100">
                <div class="ncc-card-header"><i class="fa-solid fa-diagram-project me-2"></i>Connections</div>
                <div class="ncc-card-body p-0">
                    <table class="table table-sm small mb-0 site-info-table">
                        ${row('Devices',        desc.deviceCount)}
                        ${row('Outages',        desc.deviceOutageCount || null)}
                        ${row('Endpoint Sites', endpointCount || null)}
                        ${row('Device Status',  desc.deviceListStatus)}
                        ${row('Reg. Domain',    desc.regulatoryDomain)}
                    </table>
                </div>
            </div>
        </div>`;

        // Endpoint (subscriber) child sites
        if (endpointCount > 0) {
            const epRows = (desc.endpoints || []).map(ep =>
                `<tr>
                    <td><span class="site-dot site-dot-${ep.suspended ? 'suspended' : ep.status === 'active' ? 'active' : 'inactive'}" style="display:inline-block;width:7px;height:7px;border-radius:50%;margin-right:6px"></span>${this.escape(ep.name || ep.id)}</td>
                    <td><span class="badge ${ep.status === 'active' ? 'bg-success' : 'bg-secondary'}" style="font-size:.65rem">${this.escape(ep.status)}</span></td>
                </tr>`
            ).join('');
            html += `<div class="col-12">
                <div class="ncc-card">
                    <div class="ncc-card-header"><i class="fa-solid fa-house-signal me-2"></i>Subscriber Endpoints (${endpointCount})</div>
                    <div class="ncc-card-body p-0" style="max-height:220px;overflow-y:auto">
                        <table class="table table-sm small mb-0">
                            <thead><tr><th>Name</th><th>Status</th></tr></thead>
                            <tbody>${epRows}</tbody>
                        </table>
                    </div>
                </div>
            </div>`;
        }

        html += '</div>';

        const content = document.getElementById('site-overview-content');
        content.innerHTML = html;
        content.classList.remove('d-none');
    },

    // ── Tabs ──────────────────────────────────────────────────────────────────
    switchSiteTab(tab) {
        this.activeSiteTab = tab;
        document.querySelectorAll('#site-detail-tabs .nav-link').forEach(a => {
            a.classList.toggle('active', a.dataset.stab === tab);
        });
        document.getElementById('stab-overview').classList.toggle('d-none', tab !== 'overview');
        document.getElementById('stab-devices').classList.toggle('d-none',  tab !== 'devices');

        if (tab === 'devices' && !this.siteDevicesLoaded) this.loadDevices();
    },

    async loadDevices(force = false) {
        const siteId = this.selectedSiteId;
        if (!siteId) return;

        const loading = document.getElementById('site-devices-loading');
        const content = document.getElementById('site-devices-content');
        loading.classList.remove('d-none');
        content.innerHTML = '';

        try {
            const data = await NCC.api(
                `/api/uisp.php?action=list_site_devices&server_id=${this.activeServerId}&site_id=${encodeURIComponent(siteId)}${force ? '&force=1' : ''}`
            );
            if (siteId !== this.selectedSiteId) return;
            this.siteDevicesLoaded = true;

            const devices = data.devices || [];

            // Update count badge on tab
            const dcBadge = document.getElementById('detail-device-count');
            dcBadge.textContent = devices.length;
            dcBadge.classList.toggle('d-none', devices.length === 0);

            if (!devices.length) {
                content.innerHTML = '<div class="text-muted small text-center py-4">No devices found at this site.</div>';
                return;
            }

            const rows = devices.map(d => {
                const ident    = d.identification || {};
                const overview = d.overview       || {};
                const status   = overview.status  || 'unknown';
                const dotCls   = status === 'active' ? 'site-dot-active' : (status === 'disabled' ? 'site-dot-suspended' : 'site-dot-inactive');
                const ip       = d.ipAddress || ident.ipAddress || '';
                const devId    = ident.id || '';
                const devNameRaw = ident.name || ident.hostname || devId || '—';
                const devName  = this.escape(devNameRaw);
                const dashLink = `/uispDashboard.php?server_id=${this.activeServerId}&device_id=${encodeURIComponent(devId)}`;
                return `<tr>
                    <td><span class="site-dot ${dotCls}" style="display:inline-block;width:7px;height:7px;border-radius:50%;margin-right:4px"></span>${devName}</td>
                    <td><span class="text-muted small">${this.escape(ident.type || '')}</span></td>
                    <td><code class="small">${this.escape(ip)}</code></td>
                    <td><span class="text-muted small">${this.escape(ident.firmwareVersion || '')}</span></td>
                    <td class="text-nowrap">
                        <a href="${dashLink}" class="btn btn-xs btn-outline-secondary me-1" title="Open in UISP Dashboard">
                            <i class="fa-solid fa-gauge-high"></i>
                        </a>
                        <button class="btn btn-xs btn-outline-warning me-1" title="Move to different site"
                                onclick="SITES.openMoveDeviceModal(${this.js(devId)}, ${this.js(devNameRaw)}, ${this.js(siteId)})">
                            <i class="fa-solid fa-right-left"></i>
                        </button>
                        <button class="btn btn-xs btn-outline-danger" title="Remove from this site (unassign)"
                                onclick="SITES.unassignDevice(${this.js(devId)}, ${this.js(devNameRaw)})">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </td>
                </tr>`;
            }).join('');

            content.innerHTML = `<div class="table-responsive">
                <table class="table table-sm small table-hover mb-0">
                    <thead><tr><th>Device</th><th>Type</th><th>IP</th><th>Firmware</th><th></th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>`;

        } catch(e) {
            if (siteId !== this.selectedSiteId) return;
            content.innerHTML = `<div class="alert alert-danger alert-sm" style="font-size:.82rem">${this.escape(e.message)}</div>`;
        } finally {
            loading.classList.add('d-none');
        }
    },

    // ── Device assignment ─────────────────────────────────────────────────────

    // ── Site picker fuzzy search (shared by Move Device modal) ───────────────

    _fuzzyScore(query, str) {
        const s = str.toLowerCase();
        if (s === query)          return 100;
        if (s.startsWith(query)) return 80;
        if (s.includes(query))   return 60;
        // Characters of query must appear in order within str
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

    _renderMoveSiteList(query) {
        const results  = this._fuzzyFilterSites(this._moveSitePool || [], query);
        const listEl   = document.getElementById('move-device-site-list');
        const countEl  = document.getElementById('move-site-count');
        if (countEl) countEl.textContent = results.length + ' site' + (results.length !== 1 ? 's' : '');
        if (!results.length) {
            listEl.innerHTML = '<div class="text-muted small text-center py-3">No sites match.</div>';
            return;
        }
        listEl.innerHTML = results.map(s =>
            `<div class="site-picker-item${this._moveSelectedSiteId === s.id ? ' selected' : ''}"
                  data-sid="${this.escape(s.id)}"
                  onclick="SITES._selectMoveSite(${this.js(s.id)}, this.closest('.site-picker-list'))"
            >${this.escape(s.name || s.id)}</div>`
        ).join('');
    },

    _selectMoveSite(id, listEl) {
        this._moveSelectedSiteId = id;
        listEl?.querySelectorAll('.site-picker-item').forEach(el => {
            el.classList.toggle('selected', el.dataset.sid === id);
        });
        const picked = listEl ? [...listEl.querySelectorAll('.site-picker-item')].find(el => el.dataset.sid === id) : null;
        const name = picked?.textContent || '';
        const nameEl = document.getElementById('move-site-selected-name');
        if (nameEl) nameEl.textContent = name ? '✓ ' + name : '';
    },

    openMoveDeviceModal(deviceId, deviceName, currentSiteId) {
        this._moveDeviceId        = deviceId;
        this._moveSelectedSiteId  = '';
        document.getElementById('move-device-name').textContent = deviceName || deviceId;
        document.getElementById('move-device-alert').classList.add('d-none');
        document.getElementById('move-device-site-search').value = '';
        const nameEl = document.getElementById('move-site-selected-name');
        if (nameEl) nameEl.textContent = '';

        this._moveSitePool = [...(this.sites || [])]
            .filter(s => s.id !== currentSiteId)
            .sort((a, b) => (a.name||'').localeCompare(b.name||''));

        this._renderMoveSiteList('');

        const btn = document.getElementById('btn-move-device');
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-right-left me-1"></i>Move Device';
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('moveDeviceModal'));
        modal.show();
        // Auto-focus search after modal opens
        document.getElementById('moveDeviceModal').addEventListener('shown.bs.modal', () => {
            document.getElementById('move-device-site-search')?.focus();
        }, { once: true });
    },

    async moveDevice() {
        const deviceId = this._moveDeviceId;
        const siteId   = this._moveSelectedSiteId;
        const alertEl  = document.getElementById('move-device-alert');
        const btn      = document.getElementById('btn-move-device');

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
            bootstrap.Modal.getInstance(document.getElementById('moveDeviceModal'))?.hide();
            NCC.toast('Device moved successfully.', 'success');
            // Reload devices tab
            this.siteDevicesLoaded = false;
            await this.loadDevices(true);
        } catch(e) {
            alertEl.textContent = e.message;
            alertEl.classList.remove('d-none');
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-right-left me-1"></i>Move Device';
        }
    },

    async unassignDevice(deviceId, deviceName) {
        if (!confirm(`Remove "${deviceName}" from this site? The device will become unassigned.`)) return;
        try {
            await NCC.api('/api/uisp.php?action=assign_device_site', 'POST', {
                server_id: this.activeServerId,
                device_id: deviceId,
                site_id:   '',  // empty = unassign only
            });
            NCC.toast('Device unassigned from site.', 'success');
            this.siteDevicesLoaded = false;
            await this.loadDevices(true);
        } catch(e) {
            NCC.toast('Unassign failed: ' + e.message, 'error');
        }
    },

    async openAddDeviceModal() {
        const alertEl  = document.getElementById('add-device-alert');
        const loadEl   = document.getElementById('add-device-loading');
        const listEl   = document.getElementById('add-device-list');
        const searchEl = document.getElementById('add-device-search');
        alertEl.classList.add('d-none');
        searchEl.value = '';
        loadEl.classList.remove('d-none');
        listEl.classList.add('d-none');
        listEl.innerHTML = '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('addDeviceModal')).show();

        try {
            // Fetch all devices for this server (uses server-side cache)
            const data = await NCC.api(
                `/api/uisp.php?action=list_devices&server_id=${this.activeServerId}`
            );
            const allDevices = data.devices || [];
            // Filter out devices already at this site
            const siteId = this.selectedSiteId;
            this._addDeviceList = allDevices.filter(d => {
                const sid = d.identification?.site?.id || d.site?.id || '';
                return sid !== siteId;
            });
            loadEl.classList.add('d-none');
            this._renderAddDeviceList(this._addDeviceList);
            listEl.classList.remove('d-none');
        } catch(e) {
            loadEl.classList.add('d-none');
            alertEl.textContent = e.message;
            alertEl.classList.remove('d-none');
        }
    },

    _filterAddDeviceList() {
        const q = (document.getElementById('add-device-search')?.value || '').toLowerCase();
        if (!this._addDeviceList) return;
        const filtered = !q ? this._addDeviceList : this._addDeviceList.filter(d => {
            const ident = d.identification || {};
            const name  = (ident.name || ident.hostname || '').toLowerCase();
            const ip    = (d.ipAddress || ident.ipAddress || '').toLowerCase();
            return name.includes(q) || ip.includes(q);
        });
        this._renderAddDeviceList(filtered);
    },

    _renderAddDeviceList(devices) {
        const listEl = document.getElementById('add-device-list');
        if (!devices.length) {
            listEl.innerHTML = '<div class="text-muted small text-center py-3">No devices found.</div>';
            return;
        }
        const rows = devices.map(d => {
            const ident      = d.identification || {};
            const devId      = ident.id || '';
            const nameRaw    = ident.name || ident.hostname || devId || '—';
            const name       = this.escape(nameRaw);
            const ip         = this.escape(d.ipAddress || ident.ipAddress || '');
            const currentSite     = ident.site?.name || '';
            const currentSiteEsc  = this.escape(currentSite);
            // Devices already at another site get a visible warning column and a different button style
            const hasCurrentSite  = currentSite !== '';
            const siteCell = hasCurrentSite
                ? `<td><span class="text-warning fw-semibold"><i class="fa-solid fa-triangle-exclamation me-1"></i>${currentSiteEsc}</span></td>`
                : `<td class="text-muted">(unassigned)</td>`;
            const addBtn = hasCurrentSite
                ? `<button class="btn btn-xs btn-warning" title="Move from ${currentSiteEsc} to this site"
                           onclick="SITES.addDeviceToSite(${this.js(devId)}, ${this.js(nameRaw)}, ${this.js(currentSite)}, this)">
                       <i class="fa-solid fa-right-left"></i>
                   </button>`
                : `<button class="btn btn-xs btn-success" title="Add to this site"
                           onclick="SITES.addDeviceToSite(${this.js(devId)}, ${this.js(nameRaw)}, '', this)">
                       <i class="fa-solid fa-plus"></i>
                   </button>`;
            return `<tr>
                <td>${name}</td>
                <td><code class="small">${ip}</code></td>
                ${siteCell}
                <td>${addBtn}</td>
            </tr>`;
        }).join('');
        listEl.innerHTML = `<table class="table table-sm small table-hover mb-0">
            <thead><tr><th>Device</th><th>IP</th><th>Current Site</th><th></th></tr></thead>
            <tbody>${rows}</tbody>
        </table>`;
    },

    async addDeviceToSite(deviceId, deviceName, currentSiteName, btnEl) {
        // If device is already assigned elsewhere, confirm before proceeding
        if (currentSiteName) {
            if (!confirm(`"${deviceName}" is currently assigned to "${currentSiteName}".\n\nMoving it will unassign it from that site. Continue?`)) return;
        }
        if (btnEl) { btnEl.disabled = true; btnEl.innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; }
        try {
            await NCC.api('/api/uisp.php?action=assign_device_site', 'POST', {
                server_id: this.activeServerId,
                device_id: deviceId,
                site_id:   this.selectedSiteId,
            });
            NCC.toast(`${deviceName} added to site.`, 'success');
            bootstrap.Modal.getInstance(document.getElementById('addDeviceModal'))?.hide();
            this.siteDevicesLoaded = false;
            await this.loadDevices(true);
        } catch(e) {
            if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = currentSiteName ? '<i class="fa-solid fa-right-left"></i>' : '<i class="fa-solid fa-plus"></i>'; }
            const alertEl = document.getElementById('add-device-alert');
            alertEl.textContent = e.message;
            alertEl.classList.remove('d-none');
        }
    },

    // ── CRUD ──────────────────────────────────────────────────────────────────
    openCreateModal() {
        ['create-name','create-address','create-lat','create-lon',
         'create-height','create-note','create-contact-name',
         'create-contact-phone','create-contact-email'].forEach(id => {
            const el = document.getElementById(id); if (el) el.value = '';
        });
        document.getElementById('create-type').value = 'site';
        document.getElementById('create-alert').classList.add('d-none');
        const btn = document.getElementById('btn-create-site-modal');
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-plus me-1"></i>Create Site'; }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('createSiteModal')).show();
        setTimeout(() => document.getElementById('create-name').focus(), 350);
    },

    async createSite() {
        const name    = document.getElementById('create-name').value.trim();
        const type    = document.getElementById('create-type').value;
        const alertEl = document.getElementById('create-alert');
        const btn     = document.getElementById('btn-create-site-modal');
        const show    = (msg, t='danger') => { alertEl.className = `alert alert-${t} alert-sm py-2`; alertEl.style.fontSize='.82rem'; alertEl.textContent = msg; alertEl.classList.remove('d-none'); };

        if (!name) { show('Site name is required.'); return; }

        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Creating…'; }
        try {
            const data = await NCC.api('/api/uisp.php?action=create_site', 'POST', {
                server_id:     this.activeServerId,
                name,
                type,
                address:       document.getElementById('create-address').value.trim(),
                latitude:      document.getElementById('create-lat').value,
                longitude:     document.getElementById('create-lon').value,
                height:        document.getElementById('create-height').value,
                note:          document.getElementById('create-note').value,
                contact_name:  document.getElementById('create-contact-name').value.trim(),
                contact_phone: document.getElementById('create-contact-phone').value.trim(),
                contact_email: document.getElementById('create-contact-email').value.trim(),
            });
            bootstrap.Modal.getInstance(document.getElementById('createSiteModal')).hide();
            NCC.toast(`Site "${name}" created.`, 'success');
            await this.loadSites(true);
            if (data.site?.id) await this.selectSite(data.site.id);
        } catch(e) {
            show(e.message);
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-plus me-1"></i>Create Site'; }
        }
    },

    openEditModal() {
        const site = this.loadedSite;
        if (!site) return;

        const id   = site.identification || {};
        const desc = site.description    || {};
        const loc  = desc.location       || {};
        const con  = desc.contact        || {};

        document.getElementById('edit-name').value          = id.name          || '';
        document.getElementById('edit-type').value          = id.type          || 'site';
        document.getElementById('edit-address').value       = desc.address     || '';
        document.getElementById('edit-note').value          = desc.note        || '';
        document.getElementById('edit-lat').value           = loc.latitude     ?? '';
        document.getElementById('edit-lon').value           = loc.longitude    ?? '';
        document.getElementById('edit-height').value        = desc.height      ?? '';
        document.getElementById('edit-contact-name').value  = con.name         || '';
        document.getElementById('edit-contact-phone').value = con.phone        || '';
        document.getElementById('edit-contact-email').value = con.email        || '';
        document.getElementById('edit-alert').classList.add('d-none');

        bootstrap.Modal.getOrCreateInstance(document.getElementById('editSiteModal')).show();
    },

    async saveSite() {
        const siteId = this.selectedSiteId;
        if (!siteId) return;

        const name  = document.getElementById('edit-name').value.trim();
        const alert = document.getElementById('edit-alert');
        const show  = (msg, t='danger') => { alert.className = `alert alert-${t} alert-sm py-2`; alert.style.fontSize='.82rem'; alert.textContent = msg; alert.classList.remove('d-none'); };
        const btn   = document.getElementById('btn-save-site');

        if (!name) { show('Site name is required.'); return; }

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…';
        try {
            await NCC.api('/api/uisp.php?action=update_site', 'POST', {
                server_id:     this.activeServerId,
                site_id:       siteId,
                name,
                type:          document.getElementById('edit-type').value,
                address:       document.getElementById('edit-address').value.trim(),
                note:          document.getElementById('edit-note').value,
                height:        document.getElementById('edit-height').value,
                latitude:      document.getElementById('edit-lat').value,
                longitude:     document.getElementById('edit-lon').value,
                contact_name:  document.getElementById('edit-contact-name').value,
                contact_phone: document.getElementById('edit-contact-phone').value,
                contact_email: document.getElementById('edit-contact-email').value,
            });
            bootstrap.Modal.getInstance(document.getElementById('editSiteModal')).hide();
            NCC.toast('Site updated.', 'success');
            // Refresh slim list + reload full detail
            await this.loadSites(true);
            this.siteDetailLoaded = false;
            await this.loadSiteDetail(siteId, true);
        } catch(e) {
            show(e.message);
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-floppy-disk me-1"></i>Save Changes';
        }
    },

    confirmDeleteSite() {
        const slim = this.sites.find(s => s.id === this.selectedSiteId);
        document.getElementById('delete-site-name').textContent = slim?.name || this.selectedSiteId;
        document.getElementById('delete-alert').classList.add('d-none');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteSiteModal')).show();
    },

    async deleteSite() {
        const siteId = this.selectedSiteId;
        if (!siteId) return;

        const alert = document.getElementById('delete-alert');
        const show  = (msg, t='danger') => { alert.className = `alert alert-${t} alert-sm py-2`; alert.style.fontSize='.82rem'; alert.textContent = msg; alert.classList.remove('d-none'); };

        try {
            await NCC.api('/api/uisp.php?action=delete_site', 'POST', {
                server_id: this.activeServerId,
                site_id:   siteId,
            });
            bootstrap.Modal.getInstance(document.getElementById('deleteSiteModal')).hide();
            NCC.toast('Site deleted.', 'success');

            this.selectedSiteId = null;
            this.loadedSite     = null;
            document.getElementById('site-detail').classList.add('d-none');
            document.getElementById('site-detail-empty').classList.remove('d-none');

            await this.loadSites(true);
        } catch(e) {
            show(e.message);
        }
    },

    // ── Utility ───────────────────────────────────────────────────────────────
    escape(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    },

    js(v) {
        return this.escape(JSON.stringify(String(v ?? '')));
    },
};

document.addEventListener('DOMContentLoaded', () => SITES.init());
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
