<?php
/**
 * Integrations — external system connections (UISP, n8n server, ...).
 * Requires the settings.manage permission.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/n8n_ui.php';
require_auth();
require_permission('settings.manage');

$page_title = 'Integrations';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
.integ-server-card { transition: background .15s; }
.integ-server-card:hover { background: rgba(255,255,255,0.03); }
</style>

<div class="content-wrapper">

    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0 fw-bold"><i class="fa-solid fa-plug me-2 text-primary"></i>Integrations</h4>
            <div class="text-muted small mt-1">Configure external system connections used across NCC tools</div>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" id="integ-main-tabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" id="tab-btn-uisp" onclick="INTEGTABS.switchTab('uisp')">
                <i class="fa-solid fa-tower-broadcast me-1"></i>UISP
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" id="tab-btn-n8n" onclick="INTEGTABS.switchTab('n8n')">
                <i class="fa-solid fa-robot me-1"></i>n8n
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" id="tab-btn-oxidized" onclick="INTEGTABS.switchTab('oxidized')">
                <i class="fa-solid fa-file-code me-1"></i>Oxidized
            </button>
        </li>
    </ul>

    <!-- UISP tab -->
    <div id="integ-tab-uisp">
        <!-- ── UISP Servers ───────────────────────────────────────────────── -->
        <div class="d-flex align-items-center justify-content-between mb-3">
            <div>
                <h5 class="mb-0 fw-semibold">
                    <i class="fa-solid fa-tower-broadcast me-2 text-primary"></i>UISP Servers
                </h5>
                <div class="text-muted small">Configure UISP NMS connections used across all UISP tools</div>
            </div>
            <button class="btn btn-sm btn-success" onclick="INTEG.openAddModal()">
                <i class="fa-solid fa-plus me-1"></i>Add Server
            </button>
        </div>

        <div id="integ-server-list">
            <div class="text-muted small text-center p-4">
                <i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…
            </div>
        </div>

    </div><!-- /#integ-tab-uisp -->

    <!-- n8n tab -->
    <?php
    $n8n_values = [];
    $n8n_can_advanced = user_can('integrations.n8n.advanced');
    $n8n_sub_tabs = [
        'overview' => ['Overview', 'fa-circle-info'],
        'email' => ['Email', 'fa-envelope'],
        'runtime' => ['Runtime', 'fa-sliders'],
        'security' => ['Security', 'fa-shield-halved'],
        'nodes' => ['Nodes', 'fa-puzzle-piece'],
        'packages' => ['Packages', 'fa-box-open'],
        'environment' => ['Environment', 'fa-terminal'],
        'maintenance' => ['Maintenance', 'fa-screwdriver-wrench'],
        'activity' => ['Activity', 'fa-clock-rotate-left'],
    ];
    ?>
    <div id="integ-tab-n8n" class="d-none">
        <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold"><i class="fa-solid fa-robot me-2 text-primary"></i>n8n Server</h5>
                <div class="text-muted small">Configure the local n8n service's email, runtime, security, nodes, packages and maintenance</div>
            </div>
            <button class="btn btn-sm btn-outline-secondary" onclick="N8NCFG.load(true)">
                <i class="fa-solid fa-rotate me-1"></i>Refresh
            </button>
        </div>

        <div id="n8n-alert" class="alert alert-warning py-2 d-none" style="font-size:.82rem"></div>

        <ul class="nav nav-pills mb-3 flex-wrap gap-1" id="n8n-subnav" role="navigation">
            <?php foreach ($n8n_sub_tabs as $n8n_sub_key => [$n8n_sub_label, $n8n_sub_icon]): ?>
                <li class="nav-item">
                    <button type="button" class="nav-link n8n-sub-btn py-1 px-2 small<?= $n8n_sub_key === 'overview' ? ' active' : '' ?>"
                            data-n8n-sub="<?= htmlspecialchars($n8n_sub_key, ENT_QUOTES, 'UTF-8') ?>"
                            onclick="N8NCFG.switchSub('<?= htmlspecialchars($n8n_sub_key, ENT_QUOTES, 'UTF-8') ?>')">
                        <i class="fa-solid <?= htmlspecialchars($n8n_sub_icon, ENT_QUOTES, 'UTF-8') ?> me-1"></i><?= htmlspecialchars($n8n_sub_label, ENT_QUOTES, 'UTF-8') ?>
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="n8n-subpanel" data-n8n-panel="overview">
            <div class="ncc-card mb-3">
                <div class="ncc-card-body">
                    <h6 class="fw-semibold mb-3"><i class="fa-solid fa-circle-info me-1"></i>Service and endpoints</h6>
                    <div class="row g-3 small">
                        <div class="col-md-4">
                            <div class="text-muted" style="font-size:.72rem">Service</div>
                            <div><span id="n8n-svc-badge" class="badge bg-secondary">Checking…</span> <span id="n8n-version" class="text-muted"></span></div>
                        </div>
                        <div class="col-md-8">
                            <div class="text-muted" style="font-size:.72rem">Private editor URL (embed this only on the private network)</div>
                            <div><code id="n8n-editor-url" style="word-break:break-all">—</code></div>
                        </div>
                        <div class="col-md-8">
                            <div class="text-muted" style="font-size:.72rem">Public webhook URL (webhooks and forms only)</div>
                            <div><code id="n8n-webhook-url" style="word-break:break-all">—</code></div>
                        </div>
                        <div class="col-md-12">
                            <div class="text-muted" style="font-size:.72rem">Google OAuth redirect URL (add this exact URL to your Google Cloud OAuth client)</div>
                            <div class="d-flex align-items-center gap-2">
                                <code id="n8n-oauth-url" style="word-break:break-all">—</code>
                                <button class="btn btn-xs btn-outline-secondary" type="button" onclick="N8NCFG.copyOauth()" title="Copy redirect URL">
                                    <i class="fa-solid fa-copy"></i>
                                </button>
                            </div>
                            <div class="form-text text-muted" style="font-size:.74rem">
                                This URL follows the private editor host. If you move the editor to a private DNS name, use the same host name for NCC and the editor (for example <code>https://ncc.example.com</code> and <code>https://ncc.example.com:9443</code>) so the n8n login cookie stays first-party inside the Automations tab.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="n8n-subpanel d-none" data-n8n-panel="email">
            <div class="ncc-card mb-3">
                <div class="ncc-card-body">
                    <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                        <h6 class="fw-semibold mb-0"><i class="fa-solid fa-envelope me-1"></i>Server email (SMTP)</h6>
                        <span id="n8n-smtp-badge" class="badge bg-secondary">Not configured</span>
                    </div>
                    <p class="text-muted" style="font-size:.78rem;">
                        n8n uses this to email people from the server itself (password reset, user invites, workflow failure alerts).
                        It does not change workflow Email nodes: add an n8n Credential of type <strong>SMTP</strong> in the editor and enter the same host, port, user and password there once.
                        The password is written only to <code>/etc/n8n/n8n.env</code> (mode 640) and is never shown again.
                    </p>
                    <div class="row g-2">
                        <div class="col-md-5">
                            <label class="form-label small" for="n8n-smtp-host">SMTP host <span class="text-danger">*</span></label>
                            <input type="text" id="n8n-smtp-host" class="form-control form-control-sm" placeholder="smtp.example.com" autocomplete="off">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small" for="n8n-smtp-port">Port</label>
                            <input type="number" id="n8n-smtp-port" class="form-control form-control-sm" min="1" max="65535" placeholder="587">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small" for="n8n-smtp-enc">Encryption</label>
                            <select id="n8n-smtp-enc" class="form-select form-select-sm">
                                <option value="starttls">STARTTLS (usually port 587)</option>
                                <option value="ssl">SSL/TLS (usually port 465)</option>
                                <option value="none">None (usually port 25)</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="n8n-smtp-user">Username</label>
                            <input type="text" id="n8n-smtp-user" class="form-control form-control-sm" autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="n8n-smtp-pass">Password</label>
                            <input type="password" id="n8n-smtp-pass" class="form-control form-control-sm" autocomplete="new-password">
                            <div class="form-text text-muted" id="n8n-smtp-pass-note" style="font-size:.72rem;">Leave blank to keep the saved password.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="n8n-smtp-from">From email <span class="text-danger">*</span></label>
                            <input type="email" id="n8n-smtp-from" class="form-control form-control-sm" placeholder="n8n@example.com">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="n8n-smtp-fromname">From name <span class="text-muted">(optional)</span></label>
                            <input type="text" id="n8n-smtp-fromname" class="form-control form-control-sm" placeholder="NOC Automations">
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <button class="btn btn-sm btn-primary" id="n8n-smtp-save" onclick="N8NCFG.saveSmtp()">
                            <i class="fa-solid fa-floppy-disk me-1"></i>Save and apply
                        </button>
                        <button class="btn btn-sm btn-outline-danger" id="n8n-smtp-clear" onclick="N8NCFG.clearSmtp()">
                            <i class="fa-solid fa-trash me-1"></i>Clear SMTP
                        </button>
                        <span class="vr d-none d-md-inline"></span>
                        <input type="email" id="n8n-test-to" class="form-control form-control-sm" style="max-width:240px" placeholder="test recipient email">
                        <button class="btn btn-sm btn-outline-info" id="n8n-test-btn" onclick="N8NCFG.testEmail()">
                            <i class="fa-solid fa-paper-plane me-1"></i>Send test email
                        </button>
                    </div>
                    <div id="n8n-smtp-result" class="small mt-2"></div>
                </div>
            </div>
        </div>

        <div class="n8n-subpanel d-none" data-n8n-panel="runtime">
            <?php require __DIR__ . '/partials/n8n/runtime.php'; ?>
        </div>

        <div class="n8n-subpanel d-none" data-n8n-panel="security">
            <?php require __DIR__ . '/partials/n8n/security.php'; ?>
        </div>

        <div class="n8n-subpanel d-none" data-n8n-panel="nodes">
            <?php require __DIR__ . '/partials/n8n/nodes.php'; ?>
        </div>

        <?php foreach (['packages', 'environment', 'maintenance', 'activity'] as $n8n_later_panel): ?>
            <div class="n8n-subpanel d-none" data-n8n-panel="<?= htmlspecialchars($n8n_later_panel, ENT_QUOTES, 'UTF-8') ?>">
                <?php
                $n8n_partial = __DIR__ . '/partials/n8n/' . $n8n_later_panel . '.php';
                if (is_file($n8n_partial)) {
                    require $n8n_partial;
                } else {
                    echo '<div class="ncc-card"><div class="ncc-card-body text-muted small">This panel is not available yet.</div></div>';
                }
                ?>
            </div>
        <?php endforeach; ?>
    </div><!-- /#integ-tab-n8n -->

    <!-- Oxidized tab -->
    <div id="integ-tab-oxidized" class="d-none">
        <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold"><i class="fa-solid fa-file-code me-2 text-primary"></i>Oxidized Servers</h5>
                <div class="text-muted small">Connections used by the Oxidized Configs tool. NCC talks to Oxidized from the server side.</div>
            </div>
            <a class="btn btn-sm btn-primary" href="/oxidized.php?servers=1">
                <i class="fa-solid fa-gear me-1"></i>Manage Oxidized servers
            </a>
        </div>
        <div id="integ-ox-list">
            <div class="text-muted small text-center p-4">
                <i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…
            </div>
        </div>
    </div><!-- /#integ-tab-oxidized -->

</div><!-- /.content-wrapper -->

<div class="modal fade" id="n8n-sudo-modal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa-solid fa-shield-halved me-2"></i>Confirm it is you</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-2">
                    Advanced n8n changes need a fresh second-factor check. Enter the 6-digit code from your
                    authenticator app, or your account password if two-factor is not enabled.
                </p>
                <input type="password" id="n8n-sudo-code" class="form-control form-control-sm"
                       autocomplete="one-time-code" maxlength="128" placeholder="6-digit code or password">
                <div id="n8n-sudo-error" class="small text-danger mt-2"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="n8n-sudo-submit" onclick="N8NADMIN.submitSudo()">
                    <i class="fa-solid fa-unlock-keyhole me-1"></i>Verify
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="n8n-review-modal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa-solid fa-clipboard-check me-2"></i>Review n8n changes</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">
                    Saving writes <code>/etc/n8n/n8n.env</code>, restarts n8n and waits for its health check.
                    If the new settings fail, the previous environment is restored automatically.
                </p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Setting</th><th>Before</th><th>After</th></tr></thead>
                        <tbody id="n8n-review-list"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="n8n-review-apply" onclick="N8NADMIN.apply()">
                    <i class="fa-solid fa-floppy-disk me-1"></i>Apply and restart n8n
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="integ-serverModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="integ-sm-title">Add UISP Server</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="integ-sm-id" value="">

                <div class="mb-3">
                    <label class="form-label small">Label <span class="text-danger">*</span></label>
                    <input type="text" id="integ-sm-label" class="form-control form-control-sm"
                           placeholder="My UISP Server">
                </div>

                <div class="mb-3">
                    <label class="form-label small">API Base URL <span class="text-danger">*</span></label>
                    <input type="url" id="integ-sm-url" class="form-control form-control-sm"
                           placeholder="https://uisp.example.com/nms/api/v2.1">
                    <div class="form-text text-muted" style="font-size:0.75rem;">
                        Full path to the UISP REST API root. Common formats:<br>
                        UISP 1.x / 2.x: <code>https://server/nms/api/v2.1</code><br>
                        UNMS / older:&nbsp;&nbsp;&nbsp; <code>https://server/api/v2.1</code><br>
                        Not sure? Just enter <code>https://server</code> and click <strong>Diagnose URL</strong>.
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small" id="integ-sm-key-label">
                        API Key <span class="text-danger">*</span>
                    </label>
                    <div class="input-group input-group-sm">
                        <input type="password" id="integ-sm-key" class="form-control"
                               placeholder="Paste your UISP API key (super admin recommended)">
                        <button class="btn btn-outline-secondary" type="button"
                                onclick="INTEG.toggleKeyVisibility()">
                            <i class="fa-solid fa-eye" id="integ-sm-key-eye"></i>
                        </button>
                    </div>
                    <div class="form-text text-muted" style="font-size:0.75rem;">
                        Generate in UISP → Settings → Users → API Keys. Super-admin scope recommended.
                        <span id="integ-sm-key-edit-note" class="d-none">Leave blank to keep the existing key.</span>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small" id="integ-sm-crm-key-label">
                        CRM API Key <span class="text-muted fw-normal">(optional)</span>
                    </label>
                    <div class="input-group input-group-sm">
                        <input type="password" id="integ-sm-crm-key" class="form-control"
                               placeholder="Paste your UISP CRM App Key">
                        <button class="btn btn-outline-secondary" type="button"
                                onclick="INTEG.toggleCrmKeyVisibility()">
                            <i class="fa-solid fa-eye" id="integ-sm-crm-key-eye"></i>
                        </button>
                    </div>
                    <div class="form-text text-muted" style="font-size:0.75rem;">
                        Required for the Service Package tab (plan changes). Generate in UISP CRM → Settings → Security → App Keys (Write access).
                        <span id="integ-sm-crm-key-configured" class="d-none text-success">
                            <i class="fa-solid fa-check me-1"></i>Key configured. Leave blank to keep it, or paste a new one to replace.
                        </span>
                        <span id="integ-sm-crm-key-clear-wrap" class="d-none">
                            <button type="button" class="btn btn-link btn-sm p-0 text-danger"
                                    onclick="INTEG.clearCrmKey()">Remove CRM key</button>
                        </span>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="integ-sm-verify-ssl">
                        <label class="form-check-label small" for="integ-sm-verify-ssl">
                            Verify SSL certificate
                            <span class="text-muted">(disable if using a self-signed cert)</span>
                        </label>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small">Device List Refresh Interval</label>
                    <select id="integ-sm-cache-ttl" class="form-select form-select-sm">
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
                                <input type="number" id="integ-sm-timeout-quick" class="form-control"
                                       min="0" max="300" placeholder="default: 15s" value="0">
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text" title="Used for full device list and statistics">Large</span>
                                <input type="number" id="integ-sm-timeout-large" class="form-control"
                                       min="0" max="600" placeholder="default: 60s" value="0">
                            </div>
                        </div>
                    </div>
                    <div class="form-text text-muted" style="font-size:0.75rem;">
                        Quick = test/single-device/sites. Large = device list &amp; statistics. Leave at 0 to use global defaults (15s / 60s).
                    </div>
                </div>

                <div id="integ-sm-test-result" class="d-none small mt-2"
                     style="max-height:200px;overflow-y:auto;border:1px solid #2d3139;border-radius:6px;padding:10px;background:#0d1117;"></div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-sm btn-outline-secondary" type="button"
                        id="integ-btn-test" onclick="INTEG.testServerFromModal()">
                    <i class="fa-solid fa-plug me-1"></i>Test
                </button>
                <button class="btn btn-sm btn-outline-info" type="button"
                        id="integ-btn-diagnose" onclick="INTEG.runDiagnose()">
                    <i class="fa-solid fa-stethoscope me-1"></i>Diagnose URL
                </button>
                <button class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-sm btn-primary" onclick="INTEG.saveServer()">
                    <i class="fa-solid fa-floppy-disk me-1"></i>Save
                </button>
            </div>
        </div>
    </div>
</div>


<script src="/js/n8n-admin.js"></script>

<script>
const INTEGTABS = {
    switchTab(tab) {
        for (const t of ['uisp', 'n8n', 'oxidized']) {
            document.getElementById('tab-btn-' + t).classList.toggle('active', t === tab);
            document.getElementById('integ-tab-' + t).classList.toggle('d-none', t !== tab);
        }
        if (tab === 'n8n' && !N8NCFG._loaded) N8NCFG.load();
        if (tab === 'oxidized') INTEG.loadOxServers();
    },
};
</script>

<script>
// ════════════════════════════════════════════════════════════════════════════
// INTEG — UISP server management (Integrations tab)
// ════════════════════════════════════════════════════════════════════════════
const INTEG = {

    servers:     [],
    _loaded:     false,
    _crmKeyClear: false,

    // ── Load + render servers ─────────────────────────────────────────────────
    async loadServers() {
        try {
            const data = await NCC.api('/api/uisp.php?action=list_servers');
            this.servers = data.servers || [];
            this._loaded = true;
            this._renderList();
        } catch(e) {
            document.getElementById('integ-server-list').innerHTML =
                `<div class="text-danger small p-3"><i class="fa-solid fa-triangle-exclamation me-2"></i>${this._esc(e.message)}</div>`;
        }
    },

    _renderList() {
        const el = document.getElementById('integ-server-list');
        if (!this.servers.length) {
            el.innerHTML = `<div class="ncc-card">
                <div class="ncc-card-body text-center text-muted py-5">
                    <i class="fa-solid fa-tower-broadcast mb-3" style="font-size:2rem;opacity:.3;display:block"></i>
                    No UISP servers configured yet.<br>
                    <button class="btn btn-sm btn-success mt-3" onclick="INTEG.openAddModal()">
                        <i class="fa-solid fa-plus me-1"></i>Add your first server
                    </button>
                </div>
            </div>`;
            return;
        }

        el.innerHTML = this.servers.map(s => {
            const enabledBadge = s.enabled
                ? '<span class="badge bg-success fw-normal ms-1" style="font-size:.7rem">Enabled</span>'
                : '<span class="badge bg-secondary fw-normal ms-1" style="font-size:.7rem">Disabled</span>';
            const crmBadge = s.has_crm_key
                ? '<span class="badge bg-info text-dark fw-normal ms-1" style="font-size:.7rem"><i class="fa-solid fa-key me-1"></i>CRM Key</span>'
                : '';

            const ttlLabel = (() => {
                const t = parseInt(s.cache_ttl_devices) || 0;
                if (!t) return '30 min';
                if (t < 60)   return t + 's';
                if (t < 3600) return (t / 60).toFixed(0) + ' min';
                return (t / 3600).toFixed(1) + 'h';
            })();
            const tqLabel = s.timeout_quick > 0 ? s.timeout_quick + 's' : '—';
            const tlLabel = s.timeout_large > 0 ? s.timeout_large + 's' : '—';

            return `<div class="ncc-card mb-2 integ-server-card">
                <div class="d-flex align-items-start gap-3 p-3">
                    <div class="pt-1 text-primary opacity-75" style="flex-shrink:0">
                        <i class="fa-solid fa-tower-broadcast" style="font-size:1.4rem"></i>
                    </div>
                    <div class="flex-grow-1 min-width-0">
                        <div class="fw-semibold">
                            ${this._esc(s.label)}${enabledBadge}${crmBadge}
                        </div>
                        <div class="text-muted small mt-1" style="word-break:break-all">${this._esc(s.api_url)}</div>
                        <div class="text-muted mt-1" style="font-size:.72rem">
                            Cache: ${this._esc(ttlLabel)}
                            &nbsp;·&nbsp;
                            Quick timeout: ${tqLabel}
                            &nbsp;·&nbsp;
                            Large timeout: ${tlLabel}
                        </div>
                    </div>
                    <div class="d-flex gap-1 flex-shrink-0">
                        <button class="btn btn-xs btn-outline-info" onclick="INTEG.testServer(${s.id})" title="Test connection">
                            <i class="fa-solid fa-plug"></i>
                        </button>
                        <button class="btn btn-xs btn-outline-secondary" onclick="INTEG.openEditModal(${s.id})" title="Edit">
                            <i class="fa-solid fa-pen"></i>
                        </button>
                        <button class="btn btn-xs btn-outline-danger" onclick="INTEG.deleteServer(${s.id})" title="Delete">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </div>
                </div>
            </div>`;
        }).join('');
    },

    // ── Add / Edit modal ──────────────────────────────────────────────────────
    openAddModal() {
        document.getElementById('integ-sm-title').textContent          = 'Add UISP Server';
        document.getElementById('integ-sm-id').value                   = '';
        document.getElementById('integ-sm-label').value                = '';
        document.getElementById('integ-sm-url').value                  = '';
        document.getElementById('integ-sm-key').value                  = '';
        document.getElementById('integ-sm-crm-key').value              = '';
        document.getElementById('integ-sm-verify-ssl').checked         = false;
        document.getElementById('integ-sm-timeout-quick').value        = 0;
        document.getElementById('integ-sm-timeout-large').value        = 0;
        document.getElementById('integ-sm-cache-ttl').value            = '0';
        document.getElementById('integ-sm-key-label').innerHTML        = 'API Key <span class="text-danger">*</span>';
        document.getElementById('integ-sm-key-edit-note').classList.add('d-none');
        document.getElementById('integ-sm-crm-key-configured').classList.add('d-none');
        document.getElementById('integ-sm-crm-key-clear-wrap').classList.add('d-none');
        document.getElementById('integ-sm-test-result').classList.add('d-none');
        this._crmKeyClear = false;
        this._modal('integ-serverModal').show();
    },

    openEditModal(id) {
        const s = this.servers.find(x => x.id === id);
        if (!s) return;
        document.getElementById('integ-sm-title').textContent          = 'Edit UISP Server';
        document.getElementById('integ-sm-id').value                   = s.id;
        document.getElementById('integ-sm-label').value                = s.label;
        document.getElementById('integ-sm-url').value                  = s.api_url;
        document.getElementById('integ-sm-key').value                  = '';
        document.getElementById('integ-sm-crm-key').value              = '';
        document.getElementById('integ-sm-verify-ssl').checked         = s.verify_ssl;
        document.getElementById('integ-sm-timeout-quick').value        = s.timeout_quick || 0;
        document.getElementById('integ-sm-timeout-large').value        = s.timeout_large || 0;
        document.getElementById('integ-sm-cache-ttl').value            = String(s.cache_ttl_devices || 0);
        document.getElementById('integ-sm-key-label').innerHTML        = 'API Key';
        document.getElementById('integ-sm-key-edit-note').classList.remove('d-none');
        document.getElementById('integ-sm-crm-key-configured').classList.toggle('d-none', !s.has_crm_key);
        document.getElementById('integ-sm-crm-key-clear-wrap').classList.toggle('d-none', !s.has_crm_key);
        document.getElementById('integ-sm-test-result').classList.add('d-none');
        this._crmKeyClear = false;
        this._modal('integ-serverModal').show();
    },

    // ── Key visibility toggles ────────────────────────────────────────────────
    toggleKeyVisibility() {
        const inp = document.getElementById('integ-sm-key');
        const eye = document.getElementById('integ-sm-key-eye');
        if (inp.type === 'password') { inp.type = 'text';     eye.className = 'fa-solid fa-eye-slash'; }
        else                         { inp.type = 'password'; eye.className = 'fa-solid fa-eye'; }
    },

    toggleCrmKeyVisibility() {
        const inp = document.getElementById('integ-sm-crm-key');
        const eye = document.getElementById('integ-sm-crm-key-eye');
        if (inp.type === 'password') { inp.type = 'text';     eye.className = 'fa-solid fa-eye-slash'; }
        else                         { inp.type = 'password'; eye.className = 'fa-solid fa-eye'; }
    },

    clearCrmKey() {
        this._crmKeyClear = true;
        document.getElementById('integ-sm-crm-key').value = '';
        document.getElementById('integ-sm-crm-key-configured').classList.add('d-none');
        document.getElementById('integ-sm-crm-key-clear-wrap').classList.add('d-none');
        NCC.toast('CRM key will be removed when you save.', 'info');
    },

    // ── Save server ───────────────────────────────────────────────────────────
    async saveServer() {
        const id            = document.getElementById('integ-sm-id').value;
        const label         = document.getElementById('integ-sm-label').value.trim();
        const api_url       = document.getElementById('integ-sm-url').value.trim();
        const api_key       = document.getElementById('integ-sm-key').value.trim();
        const crm_api_key   = this._crmKeyClear ? '-' : document.getElementById('integ-sm-crm-key').value.trim();
        const verify_ssl    = document.getElementById('integ-sm-verify-ssl').checked;
        const timeout_quick = parseInt(document.getElementById('integ-sm-timeout-quick').value) || 0;
        const timeout_large = parseInt(document.getElementById('integ-sm-timeout-large').value) || 0;
        const cache_ttl_devices = parseInt(document.getElementById('integ-sm-cache-ttl').value) || 0;

        if (!label)          { NCC.toast('Label is required.', 'warn'); return; }
        if (!api_url)        { NCC.toast('API URL is required.', 'warn'); return; }
        if (!id && !api_key) { NCC.toast('API key is required for a new server.', 'warn'); return; }

        try {
            const action  = id ? 'update_server' : 'add_server';
            const payload = { label, api_url, api_key, crm_api_key, verify_ssl, timeout_quick, timeout_large, cache_ttl_devices };
            if (id) payload.id = parseInt(id);

            await NCC.api('/api/uisp.php?action=' + action, 'POST', payload);
            this._modal('integ-serverModal').hide();
            NCC.toast(id ? 'Server updated.' : 'Server added.', 'success');
            await this.loadServers();
        } catch(e) {
            NCC.toast(e.message, 'error');
        }
    },

    // ── Delete server ─────────────────────────────────────────────────────────
    async deleteServer(id) {
        const s = this.servers.find(x => x.id === id);
        if (!confirm(`Delete server "${s?.label || id}"? This cannot be undone.`)) return;
        try {
            await NCC.api('/api/uisp.php?action=delete_server', 'POST', { id });
            NCC.toast('Server deleted.', 'success');
            await this.loadServers();
        } catch(e) {
            NCC.toast(e.message, 'error');
        }
    },

    // ── Test server ───────────────────────────────────────────────────────────
    async testServer(id) {
        const testBtn = document.getElementById('integ-btn-test');
        const diagBtn = document.getElementById('integ-btn-diagnose');
        const res     = document.getElementById('integ-sm-test-result');

        // Is the modal open for this server?
        const modalId = parseInt(document.getElementById('integ-sm-id').value || '0');
        const modalOpen = document.getElementById('integ-serverModal').classList.contains('show');
        const inModal   = modalOpen && modalId === id;

        if (inModal && res) {
            res.className = 'small mt-2';
            res.style.display = '';
            res.innerHTML = '<span class="spinner-border spinner-border-sm me-1 text-primary"></span>Testing…';
            res.classList.remove('d-none');
        }
        if (inModal && testBtn) { testBtn.disabled = true; testBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Testing…'; }
        if (inModal && diagBtn) diagBtn.disabled = true;

        try {
            await NCC.api('/api/uisp.php?action=test_server', 'POST', { id });
            if (inModal && res) {
                res.className = 'small mt-2 text-success';
                res.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i>Connection successful.';
            }
            NCC.toast('Connection successful!', 'success');
        } catch(e) {
            if (inModal && res) {
                res.className = 'small mt-2 text-danger';
                res.innerHTML = `<i class="fa-solid fa-circle-xmark me-1"></i>${this._esc(e.message)}`;
            }
            NCC.toast('Test failed: ' + e.message, 'error');
        } finally {
            if (inModal && testBtn) { testBtn.disabled = false; testBtn.innerHTML = '<i class="fa-solid fa-plug me-1"></i>Test'; }
            if (inModal && diagBtn) diagBtn.disabled = false;
        }
    },

    async testServerFromModal() {
        const id = parseInt(document.getElementById('integ-sm-id').value || '0');
        if (id) {
            await this.testServer(id);
        } else {
            NCC.toast('Save the server first, then test the connection.', 'info');
        }
    },

    // ── Diagnose URL ──────────────────────────────────────────────────────────
    async runDiagnose() {
        const id = parseInt(document.getElementById('integ-sm-id').value || '0');
        if (!id) { NCC.toast('Save the server first.', 'warn'); return; }

        const res     = document.getElementById('integ-sm-test-result');
        const testBtn = document.getElementById('integ-btn-test');
        const diagBtn = document.getElementById('integ-btn-diagnose');

        if (res) {
            res.className = 'small mt-2';
            res.style.display = '';
            res.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Probing URL formats…';
            res.classList.remove('d-none');
        }
        if (testBtn) testBtn.disabled = true;
        if (diagBtn) { diagBtn.disabled = true; diagBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Diagnosing…'; }

        try {
            const data = await NCC.api('/api/uisp.php?action=diagnose', 'POST', { id });

            let html = `<div class="mb-1 text-muted" style="font-size:0.75rem;">Probing from: <code>${this._esc(data.current_url)}</code></div>`;
            html += '<table style="font-size:0.75rem;width:100%;border-collapse:collapse;">';
            for (const r of data.results) {
                const icon  = r.ok ? '✓' : (r.status === 401 ? '🔑' : '✗');
                const color = r.ok ? '#28a745' : (r.status === 401 ? '#ffc107' : '#6c757d');
                html += `<tr style="border-bottom:1px solid #2d3139;">
                    <td style="padding:3px 6px;color:${color};font-weight:bold;">${icon}</td>
                    <td style="padding:3px 6px;"><code style="font-size:0.72rem;">${this._esc(r.base_url)}</code></td>
                    <td style="padding:3px 6px;color:${color};">${this._esc(r.note)}</td>
                </tr>`;
            }
            html += '</table>';

            if (data.recommended) {
                html += `<div class="mt-2">
                    <span class="text-success fw-bold">Working URL found: </span>
                    <code style="font-size:0.75rem;">${this._esc(data.recommended)}</code>
                    ${data.recommended !== data.current_url
                        ? `<button class="btn btn-xs btn-success ms-2" onclick="INTEG.applyDiagnosedUrl(${id}, ${this._js(data.recommended)})">Apply &amp; Save</button>`
                        : '<span class="text-muted ms-1">(already set)</span>'}
                </div>`;
            } else {
                html += `<div class="mt-2 text-danger">No working URL found. Check that UISP is reachable from this server and the API key is valid.</div>`;
            }

            if (res) { res.className = 'small mt-2'; res.innerHTML = html; }
        } catch(e) {
            const msg = 'Diagnose failed: ' + e.message;
            if (res) { res.className = 'small mt-2 text-danger'; res.textContent = msg; }
            NCC.toast(msg, 'error');
        } finally {
            if (testBtn) testBtn.disabled = false;
            if (diagBtn) { diagBtn.disabled = false; diagBtn.innerHTML = '<i class="fa-solid fa-stethoscope me-1"></i>Diagnose URL'; }
        }
    },

    async applyDiagnosedUrl(id, url) {
        try {
            await NCC.api('/api/uisp.php?action=apply_url', 'POST', { id, api_url: url });
            NCC.toast('URL updated and cache cleared.', 'success');
            this._modal('integ-serverModal').hide();
            await this.loadServers();
        } catch(e) {
            NCC.toast('Failed to apply URL: ' + e.message, 'error');
        }
    },

    // ── Oxidized servers (read-only summary; management lives on oxidized.php) ──
    async loadOxServers() {
        const el = document.getElementById('integ-ox-list');
        if (!el) return;
        el.innerHTML = '<div class="text-muted small text-center p-4"><i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…</div>';
        try {
            const data = await NCC.api('/api/oxidized.php?action=list_servers');
            const servers = data.servers || [];
            if (!servers.length) {
                el.innerHTML = `<div class="ncc-card"><div class="ncc-card-body text-center text-muted py-5">
                    <i class="fa-solid fa-file-code mb-3" style="font-size:2rem;opacity:.3;display:block"></i>
                    No Oxidized servers configured yet.<br>
                    <a class="btn btn-sm btn-primary mt-3" href="/oxidized.php?servers=1"><i class="fa-solid fa-plus me-1"></i>Add an Oxidized server</a>
                </div></div>`;
                return;
            }
            el.innerHTML = servers.map(s => {
                const enabledBadge = s.enabled
                    ? '<span class="badge bg-success fw-normal ms-1" style="font-size:.7rem">Enabled</span>'
                    : '<span class="badge bg-secondary fw-normal ms-1" style="font-size:.7rem">Disabled</span>';
                const authBadge = s.auth_username
                    ? '<span class="badge bg-info text-dark fw-normal ms-1" style="font-size:.7rem"><i class="fa-solid fa-lock me-1"></i>Basic auth</span>'
                    : '';
                return `<div class="ncc-card mb-2 integ-server-card">
                    <div class="d-flex align-items-start gap-3 p-3">
                        <div class="pt-1 text-primary opacity-75" style="flex-shrink:0"><i class="fa-solid fa-file-code" style="font-size:1.4rem"></i></div>
                        <div class="flex-grow-1 min-width-0">
                            <div class="fw-semibold">${this._esc(s.label)}${enabledBadge}${authBadge}</div>
                            <div class="text-muted small mt-1" style="word-break:break-all">${this._esc(s.base_url)}</div>
                        </div>
                        <div class="d-flex gap-1 flex-shrink-0">
                            <button class="btn btn-xs btn-outline-info" onclick="INTEG.testOxServer(${s.id})" title="Test connection">
                                <i class="fa-solid fa-plug"></i>
                            </button>
                        </div>
                    </div>
                </div>`;
            }).join('');
        } catch (e) {
            el.innerHTML = `<div class="text-danger small p-3"><i class="fa-solid fa-triangle-exclamation me-2"></i>${this._esc(e.message)}</div>`;
        }
    },

    async testOxServer(id) {
        try {
            const d = await NCC.api('/api/oxidized.php?action=test_server', 'POST', { id });
            NCC.toast(d.message || 'Connected to Oxidized.', 'success');
        } catch (e) {
            NCC.toast('Test failed: ' + e.message, 'error');
        }
    },

    // ── Helpers ───────────────────────────────────────────────────────────────
    _modal(id) {
        return bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
    },

    _esc(str) {
        if (!str && str !== 0) return '';
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    },
    _js(v) { return this._esc(JSON.stringify(String(v ?? ''))); },
};

document.addEventListener('DOMContentLoaded', () => INTEG.loadServers());
</script>



<?php require_once __DIR__ . '/../includes/footer.php'; ?>
