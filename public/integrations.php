<?php
/**
 * Integrations — external system connections (UISP, n8n server, ...).
 * Requires the settings.manage permission.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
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
    <div id="integ-tab-n8n" class="d-none">
        <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold"><i class="fa-solid fa-robot me-2 text-primary"></i>n8n Server</h5>
                <div class="text-muted small">Configure the local n8n service's email, OAuth redirect and safe runtime settings</div>
            </div>
            <button class="btn btn-sm btn-outline-secondary" onclick="N8NCFG.load(true)">
                <i class="fa-solid fa-rotate me-1"></i>Refresh
            </button>
        </div>

        <div id="n8n-alert" class="alert alert-warning py-2 d-none" style="font-size:.82rem"></div>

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

        <div class="ncc-card mb-3">
            <div class="ncc-card-body">
                <h6 class="fw-semibold mb-2"><i class="fa-solid fa-sliders me-1"></i>Server settings</h6>
                <p class="text-muted" style="font-size:.78rem;">Safe runtime settings stored in <code>/etc/n8n/n8n.env</code>. Security flags and the encryption key are fixed and cannot be edited here. Saving restarts n8n and checks health; bad values are rolled back automatically.</p>
                <div class="row g-2">
                    <div class="col-md-4">
                        <label class="form-label small" for="n8n-set-tz">Time zone</label>
                        <input type="text" id="n8n-set-tz" class="form-control form-control-sm" placeholder="UTC">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small" for="n8n-set-log">Log level</label>
                        <select id="n8n-set-log" class="form-select form-select-sm">
                            <option value="info">info</option>
                            <option value="warn">warn</option>
                            <option value="error">error</option>
                            <option value="debug">debug</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small" for="n8n-set-payload">Payload size max (MB)</label>
                        <input type="number" id="n8n-set-payload" class="form-control form-control-sm" min="1" max="64">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small" for="n8n-set-prune">Prune old executions</label>
                        <select id="n8n-set-prune" class="form-select form-select-sm">
                            <option value="true">On</option>
                            <option value="false">Off</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small" for="n8n-set-age">Keep executions (hours)</label>
                        <input type="number" id="n8n-set-age" class="form-control form-control-sm" min="1" max="8760">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small" for="n8n-set-success">Save on success</label>
                        <select id="n8n-set-success" class="form-select form-select-sm">
                            <option value="none">none</option>
                            <option value="all">all</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small" for="n8n-set-error">Save on error</label>
                        <select id="n8n-set-error" class="form-select form-select-sm">
                            <option value="all">all</option>
                            <option value="none">none</option>
                        </select>
                    </div>
                </div>
                <div class="mt-3">
                    <button class="btn btn-sm btn-primary" id="n8n-set-save" onclick="N8NCFG.saveSettings()">
                        <i class="fa-solid fa-floppy-disk me-1"></i>Save settings
                    </button>
                </div>
            </div>
        </div>
    </div><!-- /#integ-tab-n8n -->

</div><!-- /.content-wrapper -->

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


<script>
const INTEGTABS = {
    switchTab(tab) {
        for (const t of ['uisp', 'n8n']) {
            document.getElementById('tab-btn-' + t).classList.toggle('active', t === tab);
            document.getElementById('integ-tab-' + t).classList.toggle('d-none', t !== tab);
        }
        if (tab === 'n8n' && !N8NCFG._loaded) N8NCFG.load();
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

<script>
// ════════════════════════════════════════════════════════════════════════════
// N8NCFG — n8n server settings (Integrations tab)
// ════════════════════════════════════════════════════════════════════════════
const N8NCFG = {
    _loaded: false,
    _status: null,

    _esc(str) {
        if (!str && str !== 0) return '';
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    },

    async load(showToast = false) {
        const alert = document.getElementById('n8n-alert');
        alert.classList.add('d-none');
        try {
            const d = await NCC.api('/api/n8n.php?action=status');
            if (!d.ok) {
                this._loaded = true;
                alert.textContent = d.error || 'n8n server helper is not available.';
                alert.classList.remove('d-none');
                document.getElementById('n8n-svc-badge').className = 'badge bg-secondary';
                document.getElementById('n8n-svc-badge').textContent = 'Unavailable';
                return;
            }
            this._status = d;
            this._loaded = true;
            this._render(d);
            if (showToast) NCC.toast('n8n status refreshed.', 'success');
        } catch (e) {
            this._loaded = true;
            alert.textContent = e.message;
            alert.classList.remove('d-none');
        }
    },

    _render(d) {
        const badge = document.getElementById('n8n-svc-badge');
        badge.textContent = d.service_active ? 'Active' : 'Stopped';
        badge.className = 'badge ' + (d.service_active ? 'bg-success' : 'bg-danger');
        document.getElementById('n8n-version').textContent = d.version ? 'v' + d.version : '';
        document.getElementById('n8n-editor-url').textContent = d.editor_url || '—';
        document.getElementById('n8n-webhook-url').textContent = d.webhook_url || '—';
        document.getElementById('n8n-oauth-url').textContent = d.oauth_redirect_url || '—';

        const s = d.settings || {};
        document.getElementById('n8n-set-tz').value = s.GENERIC_TIMEZONE || 'UTC';
        document.getElementById('n8n-set-log').value = s.N8N_LOG_LEVEL || 'info';
        document.getElementById('n8n-set-prune').value = s.EXECUTIONS_DATA_PRUNE || 'true';
        document.getElementById('n8n-set-age').value = s.EXECUTIONS_DATA_MAX_AGE || '168';
        document.getElementById('n8n-set-success').value = s.EXECUTIONS_DATA_SAVE_ON_SUCCESS || 'none';
        document.getElementById('n8n-set-error').value = s.EXECUTIONS_DATA_SAVE_ON_ERROR || 'all';
        document.getElementById('n8n-set-payload').value = s.N8N_PAYLOAD_SIZE_MAX || '16';

        const m = d.smtp || {};
        const smtpBadge = document.getElementById('n8n-smtp-badge');
        smtpBadge.textContent = m.configured ? 'Configured' : 'Not configured';
        smtpBadge.className = 'badge ' + (m.configured ? 'bg-success' : 'bg-secondary');
        document.getElementById('n8n-smtp-host').value = m.host || '';
        document.getElementById('n8n-smtp-port').value = m.port || '';
        document.getElementById('n8n-smtp-enc').value = m.encryption || 'starttls';
        document.getElementById('n8n-smtp-user').value = m.username || '';
        document.getElementById('n8n-smtp-from').value = m.from_email || '';
        document.getElementById('n8n-smtp-fromname').value = m.from_name || '';
        document.getElementById('n8n-smtp-pass').value = '';
        document.getElementById('n8n-smtp-pass').placeholder = m.password_set ? 'Password saved — leave blank to keep' : 'SMTP password';
        document.getElementById('n8n-smtp-pass-note').textContent = m.password_set
            ? 'A password is saved. Leave blank to keep it, or enter a new one to replace it.'
            : 'Leave blank for no password.';
    },

    async saveSmtp() {
        const btn = document.getElementById('n8n-smtp-save');
        const result = document.getElementById('n8n-smtp-result');
        const payload = {
            host: document.getElementById('n8n-smtp-host').value.trim(),
            port: document.getElementById('n8n-smtp-port').value,
            encryption: document.getElementById('n8n-smtp-enc').value,
            username: document.getElementById('n8n-smtp-user').value.trim(),
            password: document.getElementById('n8n-smtp-pass').value,
            from_email: document.getElementById('n8n-smtp-from').value.trim(),
            from_name: document.getElementById('n8n-smtp-fromname').value.trim(),
        };
        if (!payload.host) { NCC.toast('SMTP host is required.', 'warn'); return; }
        if (!payload.from_email) { NCC.toast('From email is required.', 'warn'); return; }
        const old = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Applying…';
        result.textContent = '';
        try {
            await NCC.api('/api/n8n.php?action=save_smtp', 'POST', { smtp: payload });
            NCC.toast('SMTP saved. n8n restarted and is healthy.', 'success');
            await this.load();
        } catch (e) {
            result.className = 'small mt-2 text-danger';
            result.textContent = e.message;
            NCC.toast(e.message, 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = old;
        }
    },

    async clearSmtp() {
        if (!confirm('Remove the n8n server SMTP settings? Workflow credentials in n8n are not changed.')) return;
        try {
            await NCC.api('/api/n8n.php?action=clear_smtp', 'POST', {});
            NCC.toast('SMTP settings cleared.', 'success');
            await this.load();
        } catch (e) {
            NCC.toast(e.message, 'error');
        }
    },

    async testEmail() {
        const to = document.getElementById('n8n-test-to').value.trim();
        const result = document.getElementById('n8n-smtp-result');
        if (!to) { NCC.toast('Enter a test recipient email.', 'warn'); return; }
        const btn = document.getElementById('n8n-test-btn');
        const old = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sending…';
        result.className = 'small mt-2 text-muted';
        result.textContent = 'Connecting to SMTP server…';
        try {
            const d = await NCC.api('/api/n8n.php?action=test_email', 'POST', { to });
            result.className = 'small mt-2 text-success';
            result.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i>' + this._esc(d.message || 'Test email sent.');
            NCC.toast('Test email sent.', 'success');
        } catch (e) {
            result.className = 'small mt-2 text-danger';
            result.innerHTML = '<i class="fa-solid fa-circle-xmark me-1"></i>' + this._esc(e.message);
            NCC.toast('SMTP test failed.', 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = old;
        }
    },

    async saveSettings() {
        const btn = document.getElementById('n8n-set-save');
        const payload = {
            settings: {
                GENERIC_TIMEZONE: document.getElementById('n8n-set-tz').value.trim(),
                N8N_LOG_LEVEL: document.getElementById('n8n-set-log').value,
                EXECUTIONS_DATA_PRUNE: document.getElementById('n8n-set-prune').value,
                EXECUTIONS_DATA_MAX_AGE: document.getElementById('n8n-set-age').value,
                EXECUTIONS_DATA_SAVE_ON_SUCCESS: document.getElementById('n8n-set-success').value,
                EXECUTIONS_DATA_SAVE_ON_ERROR: document.getElementById('n8n-set-error').value,
                N8N_PAYLOAD_SIZE_MAX: document.getElementById('n8n-set-payload').value,
            },
        };
        const old = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Applying…';
        try {
            await NCC.api('/api/n8n.php?action=save_settings', 'POST', payload);
            NCC.toast('n8n settings saved. n8n restarted and is healthy.', 'success');
            await this.load();
        } catch (e) {
            NCC.toast(e.message, 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = old;
        }
    },

    copyOauth() {
        const url = document.getElementById('n8n-oauth-url').textContent.trim();
        if (!url || url === '—') return;
        NCC.copyToClipboard(url);
    },
};
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
