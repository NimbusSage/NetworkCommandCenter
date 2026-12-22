<?php
/**
 * Oxidized Configs — browse and compare device configuration backups from one
 * or more Oxidized servers. Requires tools.oxidized. Adding, changing or
 * removing Oxidized servers needs settings.manage.
 *
 * Browser clients only call /api/oxidized.php; the NCC server talks to the
 * Oxidized REST API so Oxidized stays on the private network.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_auth();
require_permission('tools.oxidized');

$canManageServers = user_can('settings.manage');
$page_title = 'Oxidized Configs';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
.ox-stat {
    background: var(--card-bg); border: 1px solid var(--sidebar-border);
    border-radius: 8px; padding: .75rem .9rem; height: 100%;
}
.ox-stat .label { font-size: .68rem; text-transform: uppercase; letter-spacing: .05em; color: #6c757d; }
.ox-stat .value { font-size: 1.35rem; font-weight: 700; color: #e6edf3; line-height: 1.2; }
.ox-stat .value.ok { color: #3fb950; }
.ox-stat .value.bad { color: #f85149; }
.ox-stat .value.idle { color: #8b949e; }
.ox-node-panel { display: flex; flex-direction: column; }
.ox-node-list {
    overflow-y: auto; max-height: 620px;
    border-top: 1px solid var(--sidebar-border);
}
.ox-node-row {
    display: flex; align-items: center; gap: .6rem; width: 100%;
    background: transparent; border: 0; border-bottom: 1px solid rgba(45,49,57,.55);
    padding: .5rem .85rem; color: #c9d1d9; text-align: left;
}
.ox-node-row:hover { background: rgba(255,255,255,.035); }
.ox-node-row.ox-node-active { background: var(--accent-dim); box-shadow: inset 3px 0 0 var(--accent); }
.ox-node-name { font-size: .84rem; font-weight: 600; }
.ox-node-sub { font-size: .71rem; color: #6c757d; }
.ox-node-time { font-size: .68rem; flex-shrink: 0; white-space: nowrap; }
.ox-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; display: inline-block; }
.ox-dot-ok { background: #3fb950; box-shadow: 0 0 0 3px rgba(63,185,80,.16); }
.ox-dot-fail { background: #f85149; box-shadow: 0 0 0 3px rgba(248,81,73,.16); }
.ox-dot-warn { background: #d29922; box-shadow: 0 0 0 3px rgba(210,153,34,.16); }
.ox-dot-idle { background: #6c757d; }
.ox-dot-on { background: #3fb950; }
.ox-dot-off { background: #f85149; }
.ox-node-footer {
    padding: .5rem .85rem; font-size: .72rem; color: #8b949e;
    border-top: 1px solid var(--sidebar-border);
    display: flex; align-items: center; justify-content: space-between; gap: .5rem; flex-wrap: wrap;
}
.ox-toolbar {
    display: flex; align-items: center; gap: .5rem; flex-wrap: wrap;
    padding: .6rem .85rem; border-bottom: 1px solid var(--sidebar-border);
}
.ox-meta { font-size: .72rem; color: #8b949e; padding: .45rem .85rem; border-bottom: 1px solid rgba(45,49,57,.5); }
.ox-config {
    margin: 0; padding: .85rem 1rem; background: #0d1117; color: #c9d1d9;
    font-family: 'JetBrains Mono', 'Fira Code', 'Consolas', monospace;
    font-size: .78rem; line-height: 1.45; white-space: pre; overflow: auto;
    max-height: 620px; min-height: 280px; border-radius: 0 0 8px 8px;
}
.ox-diff-add { color: #3fb950; }
.ox-detail-head { padding: .85rem 1rem; border-bottom: 1px solid var(--sidebar-border); }
.ox-detail-empty { padding: 3.5rem 1.5rem; text-align: center; }
.ox-tab-btn {
    background: transparent; border: 1px solid var(--sidebar-border); color: #8b949e;
    border-radius: 6px; padding: .2rem .65rem; font-size: .76rem;
}
.ox-tab-btn.active { background: var(--accent-dim); border-color: var(--accent); color: #7cb3ff; }
.ox-btn-xs { padding: .12rem .45rem; font-size: .7rem; line-height: 1.4; border-radius: 4px; }
.ox-srv-row {
    display: flex; align-items: flex-start; gap: .75rem; padding: .75rem .9rem;
    border: 1px solid var(--sidebar-border); border-radius: 8px; margin-bottom: .5rem;
    background: #151820;
}
.ox-step { display: flex; gap: .7rem; text-align: left; max-width: 640px; margin: .6rem auto; }
.ox-step .num {
    flex: 0 0 24px; height: 24px; border-radius: 50%; background: var(--accent-dim);
    color: #7cb3ff; font-weight: 700; font-size: .74rem;
    display: flex; align-items: center; justify-content: center;
}
.min-width-0 { min-width: 0; }
</style>

<div class="content-wrapper">

    <div class="d-flex align-items-start justify-content-between mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0 fw-bold"><i class="fa-solid fa-file-code me-2 text-primary"></i>Oxidized Configs</h4>
            <div class="text-muted small mt-1">Browse, compare and download device configuration backups from Oxidized</div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span id="ox-conn-badge" class="badge fw-normal bg-secondary">Checking…</span>
            <select id="ox-server-select" class="form-select form-select-sm" style="width:auto;max-width:230px;"
                    onchange="OXI.onServerChange()" aria-label="Oxidized server"></select>
            <button id="ox-refresh-btn" class="btn btn-sm btn-outline-secondary" title="Reload device list from Oxidized" onclick="OXI.loadNodes(true)">
                <i class="fa-solid fa-rotate me-1"></i>Refresh
            </button>
            <?php if ($canManageServers): ?>
                <button id="ox-manage-btn" class="btn btn-sm btn-outline-secondary" onclick="OXI.openServers()">
                    <i class="fa-solid fa-gear me-1"></i>Servers
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div id="ox-alert" class="alert alert-warning py-2 d-none" style="font-size:.82rem;"></div>

    <!-- No Oxidized server configured yet -->
    <div id="ox-empty" class="ncc-card d-none">
        <div class="ncc-card-body ox-detail-empty">
            <i class="fa-solid fa-file-code fa-2x mb-3" style="color:#6c757d"></i>
            <h5 class="fw-semibold">Connect an Oxidized server</h5>
            <p class="text-muted small mb-3">Oxidized Configs is a secure window onto your Oxidized backups. NCC connects to Oxidized from the server side, so Oxidized stays on the private network and never needs a public login.</p>
            <div class="ox-step"><span class="num">1</span><div><div class="fw-semibold small">Enable the Oxidized web API</div><div class="text-muted" style="font-size:.8rem">In the Oxidized config, set <code>extensions.oxidized-web</code> to listen on a private interface and port (for example <code>0.0.0.0:8888</code>), and allow only the NCC host through the firewall.</div></div></div>
            <div class="ox-step"><span class="num">2</span><div><div class="fw-semibold small">Add the server here</div><div class="text-muted" style="font-size:.8rem"><?= $canManageServers ? 'Click <strong>Add Oxidized server</strong> and enter the base URL, for example <code>http://oxidized.example.com:8888</code>. Add Basic auth details only if a reverse proxy asks for them.' : 'Ask an administrator to add the Oxidized server under <strong>Servers</strong> on this page.' ?></div></div></div>
            <div class="ox-step"><span class="num">3</span><div><div class="fw-semibold small">Browse and compare</div><div class="text-muted" style="font-size:.8rem">Pick a device to view its latest configuration, older versions and the changes between versions. Access needs the Oxidized Configs permission.</div></div></div>
            <?php if ($canManageServers): ?>
                <button class="btn btn-sm btn-primary mt-3" onclick="OXI.openServerForm(0)">
                    <i class="fa-solid fa-plus me-1"></i>Add Oxidized server
                </button>
            <?php else: ?>
                <div class="text-muted small mt-3"><i class="fa-solid fa-lock me-1"></i>Administrator access is needed to configure servers.</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Main workspace -->
    <div id="ox-main" class="d-none">

        <div class="row g-2 mb-3">
            <div class="col-6 col-lg-3">
                <div class="ox-stat"><div class="label">Devices</div><div class="value" id="ox-stat-total">0</div></div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="ox-stat"><div class="label">Backed up</div><div class="value ok" id="ox-stat-success">0</div></div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="ox-stat"><div class="label">Failed</div><div class="value bad" id="ox-stat-failed">0</div></div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="ox-stat"><div class="label">Never polled</div><div class="value idle" id="ox-stat-never">0</div></div>
            </div>
        </div>

        <div class="row g-3">
            <!-- Device list -->
            <div class="col-xl-4">
                <div class="ncc-card ox-node-panel mb-0">
                    <div class="ncc-card-header">
                        <span><i class="fa-solid fa-list me-2 text-primary"></i>Devices</span>
                        <span class="badge bg-secondary fw-normal" id="ox-node-count" style="font-size:.68rem;">—</span>
                    </div>
                    <div class="p-2" style="border-bottom:1px solid var(--sidebar-border);">
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
                            <input type="text" id="ox-search" class="form-control" placeholder="Search name, group or model…"
                                   autocomplete="off" oninput="OXI.renderNodes()">
                        </div>
                        <div class="d-flex gap-2">
                            <select id="ox-group-filter" class="form-select form-select-sm" onchange="OXI.renderNodes()" aria-label="Group">
                                <option value="">All groups</option>
                            </select>
                            <select id="ox-status-filter" class="form-select form-select-sm" onchange="OXI.renderNodes()" aria-label="Status">
                                <option value="">All statuses</option>
                                <option value="success">Backed up</option>
                                <option value="problem">Failed</option>
                                <option value="never">Never polled</option>
                            </select>
                        </div>
                    </div>
                    <div id="ox-node-list" class="ox-node-list">
                        <div class="text-center text-muted p-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading devices…</div>
                    </div>
                    <div id="ox-node-footer" class="ox-node-footer"></div>
                </div>
            </div>

            <!-- Configuration viewer -->
            <div class="col-xl-8">
                <div class="ncc-card mb-0">
                    <div id="ox-detail-empty" class="ox-detail-empty">
                        <i class="fa-solid fa-file-code fa-2x mb-3" style="color:#6c757d"></i>
                        <h6 class="fw-semibold">Select a device</h6>
                        <p class="text-muted small mb-0">Pick a device on the left to see its saved configuration, version history and changes.</p>
                    </div>
                    <div id="ox-detail-body" class="d-none">
                        <div class="ox-detail-head">
                            <div class="d-flex align-items-start justify-content-between gap-2 flex-wrap">
                                <div class="min-width-0">
                                    <div class="fw-bold" style="font-size:1.02rem;word-break:break-all;">
                                        <i class="fa-solid fa-hard-drive me-2 text-primary" style="font-size:.85rem;"></i><span id="ox-d-name">—</span>
                                    </div>
                                    <div class="text-muted small mt-1">
                                        <span class="me-3"><i class="fa-solid fa-folder me-1"></i><span id="ox-d-group">—</span></span>
                                        <span class="me-3"><i class="fa-solid fa-microchip me-1"></i><span id="ox-d-model">—</span></span>
                                        <span class="me-3"><i class="fa-solid fa-clock-rotate-left me-1"></i><span id="ox-d-time">—</span></span>
                                    </div>
                                </div>
                                <span id="ox-d-status" class="badge fw-normal bg-secondary">—</span>
                            </div>
                            <div class="text-muted mt-2" style="font-size:.7rem;">
                                <i class="fa-solid fa-shield-halved me-1"></i>Configurations can contain device credentials. Access is limited to permitted roles.
                            </div>
                        </div>
                        <div class="ox-toolbar">
                            <button type="button" class="ox-tab-btn active" id="ox-tab-config" onclick="OXI.setTab('config')">
                                <i class="fa-solid fa-file-lines me-1"></i>Configuration
                            </button>
                            <button type="button" class="ox-tab-btn" id="ox-tab-diff" onclick="OXI.showDiff()">
                                <i class="fa-solid fa-code-compare me-1"></i>Changes
                            </button>
                            <span class="vr mx-1 d-none d-sm-inline"></span>
                            <select id="ox-version-select" class="form-select form-select-sm" style="width:auto;max-width:290px;"
                                    onchange="OXI.onVersionChange()" disabled aria-label="Version">
                                <option value="">Current configuration (latest)</option>
                            </select>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="ox-btn-versions" onclick="OXI.loadVersions()" title="Load version history from Oxidized">
                                <i class="fa-solid fa-clock-rotate-left me-1"></i>Versions
                            </button>
                            <span class="text-muted small" id="ox-d-versions"></span>
                            <div class="ms-auto d-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="ox-btn-copy" onclick="OXI.copyConfig()" disabled title="Copy configuration">
                                    <i class="fa-solid fa-copy me-1"></i>Copy
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="ox-btn-download" onclick="OXI.downloadConfig()" disabled title="Download configuration">
                                    <i class="fa-solid fa-download me-1"></i>Download
                                </button>
                            </div>
                        </div>
                        <div id="ox-detail-loading" class="ox-meta d-none"></div>
                        <div id="ox-config-meta" class="ox-meta"></div>
                        <pre id="ox-config-pre" class="ox-config"></pre>
                        <div id="ox-diff-meta" class="ox-meta d-none"></div>
                        <pre id="ox-diff-pre" class="ox-config d-none"></pre>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($canManageServers): ?>
<!-- Server list modal -->
<div class="modal fade" id="ox-servers-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
            <div class="modal-header" style="border-bottom:1px solid #2d3139">
                <h6 class="modal-title"><i class="fa-solid fa-server me-2 text-primary"></i>Oxidized servers</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">NCC connects to these Oxidized web endpoints from the server side. Credentials are stored encrypted and never sent to the browser.</p>
                <div id="ox-srv-list"></div>
            </div>
            <div class="modal-footer" style="border-top:1px solid #2d3139">
                <button type="button" class="btn btn-sm btn-success me-auto" onclick="OXI.openServerForm(0)">
                    <i class="fa-solid fa-plus me-1"></i>Add server
                </button>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Add / edit server modal -->
<div class="modal fade" id="ox-server-form-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
            <div class="modal-header" style="border-bottom:1px solid #2d3139">
                <h6 class="modal-title" id="ox-sf-title">Add Oxidized Server</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="ox-sf-id" value="">

                <div class="mb-3">
                    <label class="form-label small" for="ox-sf-label">Label <span class="text-danger">*</span></label>
                    <input type="text" id="ox-sf-label" class="form-control form-control-sm" placeholder="Oxidized" maxlength="100" autocomplete="off">
                </div>

                <div class="mb-3">
                    <label class="form-label small" for="ox-sf-url">Base URL <span class="text-danger">*</span></label>
                    <input type="url" id="ox-sf-url" class="form-control form-control-sm" placeholder="http://oxidized.example.com:8888" autocomplete="off">
                    <div class="form-text text-muted" style="font-size:.74rem;">
                        The Oxidized web address reachable from the NCC server. Include a path prefix if a reverse proxy serves Oxidized under one.
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small" for="ox-sf-user">Basic auth username <span class="text-muted fw-normal">(optional)</span></label>
                    <input type="text" id="ox-sf-user" class="form-control form-control-sm" autocomplete="off" spellcheck="false">
                </div>

                <div class="mb-3">
                    <label class="form-label small" for="ox-sf-pass">Basic auth password <span class="text-muted fw-normal">(optional)</span></label>
                    <input type="password" id="ox-sf-pass" class="form-control form-control-sm" autocomplete="new-password">
                    <div class="form-text text-muted" id="ox-sf-pass-note" style="font-size:.74rem;">Optional — only if the Oxidized web UI is behind Basic auth.</div>
                    <div class="form-check mt-2 d-none" id="ox-sf-clear-wrap">
                        <input class="form-check-input" type="checkbox" id="ox-sf-clear">
                        <label class="form-check-label small" for="ox-sf-clear">Remove saved username and password</label>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-3 mb-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="ox-sf-ssl" checked>
                        <label class="form-check-label small" for="ox-sf-ssl">Verify SSL certificate</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="ox-sf-enabled" checked>
                        <label class="form-check-label small" for="ox-sf-enabled">Enabled</label>
                    </div>
                </div>

                <div id="ox-sf-test-result" class="d-none small mt-2"></div>
            </div>
            <div class="modal-footer" style="border-top:1px solid #2d3139">
                <button type="button" class="btn btn-sm btn-outline-info me-auto" id="ox-sf-test-btn" onclick="OXI.testServerForm()">
                    <i class="fa-solid fa-plug me-1"></i>Test connection
                </button>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="ox-sf-save-btn" onclick="OXI.saveServer()">
                    <i class="fa-solid fa-floppy-disk me-1"></i>Save
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="/js/oxidized.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
