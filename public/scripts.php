<?php
/**
 * Scripts — hosted MikroTik .rsc scripts with git history.
 * Requires scripts.view. Editing needs scripts.edit. Publishing needs scripts.publish.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/scripts_helpers.php';
require_auth();
require_permission('scripts.view');

$canEdit = user_can('scripts.edit');
$canPublish = user_can('scripts.publish');
$page_title = 'Scripting Portal';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.scripts-toolbar { display:flex; gap:.5rem; flex-wrap:wrap; align-items:center; }
.script-name-cell { font-family:'SFMono-Regular', Consolas, Menlo, monospace; font-size:.82rem; color:#79c0ff; }
.script-desc { font-size:.78rem; color:#8b949e; }
.script-actions .btn { padding:.18rem .4rem; font-size:.72rem; }
#script-search { max-width:260px; }
.copy-url { cursor:pointer; }
.script-editors { display:flex; align-items:center; gap:.15rem; margin-top:.25rem; }
.mini-avatar {
    width:20px; height:20px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center;
    font-size:.55rem; font-weight:800; color:#0b0f17; border:1.5px solid #1a1d23; margin-left:-5px;
}
.mini-avatar:first-child { margin-left:0; }
.editor-label { font-size:.68rem; color:#3fb950; margin-left:.35rem; font-weight:600; }
.editor-label i { margin-right:.15rem; }
.script-name-cell a { color:#79c0ff; text-decoration:none; }
.script-name-cell a:hover { text-decoration:underline; }
.code-preview {
    background:#0d1117; border:1px solid #2d3139; border-radius:6px; padding:.75rem;
    font-family:'SFMono-Regular', Consolas, Menlo, monospace; font-size:.78rem; color:#c9d1d9;
    max-height:60vh; overflow:auto; white-space:pre; margin:0;
}
</style>

<div class="content-wrapper">

    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0 fw-bold"><i class="fa-solid fa-code me-2 text-primary"></i>Scripting Portal</h4>
            <div class="text-muted small mt-1">Host MikroTik scripts at <code>/scripts/&lt;name&gt;.rsc</code> with full git history and real-time co-editing</div>
        </div>
        <div class="scripts-toolbar">
            <?php if ($canPublish): ?>
                <button class="btn btn-sm btn-outline-secondary" onclick="SCRIPTS.openSettings()">
                    <i class="fa-solid fa-shield-halved me-1"></i>Fetch access
                </button>
            <?php endif; ?>
            <?php if ($canEdit): ?>
                <button class="btn btn-sm btn-outline-primary" onclick="SCRIPTS.openUpload()">
                    <i class="fa-solid fa-upload me-1"></i>Upload .rsc
                </button>
                <button class="btn btn-sm btn-success" onclick="SCRIPTS.openCreate()">
                    <i class="fa-solid fa-plus me-1"></i>New script
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div id="allowlist-warning" class="alert alert-warning d-none align-items-center justify-content-between gap-2">
        <div><i class="fa-solid fa-triangle-exclamation me-1"></i><strong>Fetch allowlist is empty.</strong> Routers cannot download scripts until you add allowed source IPs.</div>
        <?php if ($canPublish): ?>
            <button class="btn btn-sm btn-warning" onclick="SCRIPTS.openSettings()">Set allowlist</button>
        <?php endif; ?>
    </div>

    <div class="ncc-card">
        <div class="ncc-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="fa-solid fa-file-code me-1"></i>Hosted scripts <span class="badge bg-secondary ms-1" id="scripts-count">0</span></span>
            <input type="search" id="script-search" class="form-control form-control-sm" placeholder="Search name or description…" oninput="SCRIPTS.render()">
        </div>
        <div class="ncc-card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-dark mb-0 align-middle">
                    <thead><tr>
                        <th>Name</th><th>Status</th><th>Updated</th><th class="text-end">Size</th><th class="text-end">Actions</th>
                    </tr></thead>
                    <tbody id="scripts-tbody">
                        <tr><td colspan="5" class="text-muted text-center py-4"><i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Create modal -->
<div class="modal fade" id="create-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
      <div class="modal-header" style="border-bottom:1px solid #2d3139">
        <h6 class="modal-title">New script</h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="create-alert" class="alert alert-danger py-2 d-none" style="font-size:.82rem"></div>
        <div class="mb-3">
          <label class="form-label small">File name</label>
          <div class="input-group input-group-sm">
            <input type="text" id="create-name" class="form-control" placeholder="my-script" oninput="SCRIPTS.previewName()">
            <span class="input-group-text">.rsc</span>
          </div>
          <div class="form-text" style="font-size:.72rem">Letters, numbers, dash and underscore only.</div>
        </div>
        <div class="mb-0">
          <label class="form-label small">Description <span class="text-muted">(optional)</span></label>
          <input type="text" id="create-desc" class="form-control form-control-sm" maxlength="300" placeholder="What the script does">
        </div>
      </div>
      <div class="modal-footer" style="border-top:1px solid #2d3139">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-sm btn-primary" onclick="SCRIPTS.create()">Create &amp; open editor</button>
      </div>
    </div>
  </div>
</div>

<!-- Upload modal -->
<div class="modal fade" id="upload-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
      <div class="modal-header" style="border-bottom:1px solid #2d3139">
        <h6 class="modal-title">Upload scripts</h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small">Choose one or more .rsc files</label>
          <input type="file" id="upload-files" class="form-control form-control-sm" accept=".rsc,text/plain" multiple>
          <div class="form-text" style="font-size:.74rem">Each file is stored with the same base name and becomes a git commit. Existing names are not overwritten.</div>
        </div>
        <div id="upload-result" class="small"></div>
      </div>
      <div class="modal-footer" style="border-top:1px solid #2d3139">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-sm btn-primary" onclick="SCRIPTS.upload()"><i class="fa-solid fa-upload me-1"></i>Upload</button>
      </div>
    </div>
  </div>
</div>

<!-- History modal -->
<div class="modal fade" id="history-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
      <div class="modal-header" style="border-bottom:1px solid #2d3139">
        <h6 class="modal-title"><i class="fa-solid fa-clock-rotate-left me-2"></i>History — <code id="history-name"></code></h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="max-height:70vh;overflow:auto">
        <div id="history-list" class="mb-3"></div>
        <div id="history-preview-wrap" class="d-none">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <strong class="small" id="history-preview-label">Preview</strong>
            <button class="btn btn-sm btn-primary d-none" id="history-restore-btn" onclick="SCRIPTS.restoreSelected()">
              <i class="fa-solid fa-rotate-left me-1"></i>Restore this version
            </button>
          </div>
          <pre class="code-preview" id="history-preview"></pre>
        </div>
      </div>
    </div>
  </div>
</div>

<?php if ($canPublish): ?>
<!-- Fetch settings modal -->
<div class="modal fade" id="settings-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
      <div class="modal-header" style="border-bottom:1px solid #2d3139">
        <h6 class="modal-title"><i class="fa-solid fa-shield-halved me-2"></i>Script fetch access</h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="settings-alert" class="alert alert-danger py-2 d-none" style="font-size:.82rem"></div>
        <div class="mb-3">
          <label class="form-label small">Allowed source IPs / CIDRs <span class="text-danger">*</span></label>
          <textarea id="settings-allowlist" class="form-control form-control-sm" rows="5"
                    placeholder="One per line, for example:&#10;192.168.88.0/24&#10;203.0.113.10"></textarea>
          <div class="form-text" style="font-size:.74rem">Routers can fetch scripts only from these addresses. Leave empty to block all fetches. IPv4 and IPv6 CIDRs are supported.</div>
        </div>
        <div class="mb-3">
          <label class="form-label small">Public base URL <span class="text-muted">(optional)</span></label>
          <input type="url" id="settings-base-url" class="form-control form-control-sm" placeholder="https://ncc.example.com">
          <div class="form-text" style="font-size:.74rem">Used when showing the fetch URL. Leave blank to use the current site address.</div>
        </div>
        <hr style="border-color:#2d3139">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <strong class="small">Recent fetches</strong>
          <button class="btn btn-sm btn-outline-secondary" onclick="SCRIPTS.loadFetchLog()"><i class="fa-solid fa-rotate me-1"></i>Refresh</button>
        </div>
        <div id="fetch-log" class="small text-muted">Loading…</div>
      </div>
      <div class="modal-footer" style="border-top:1px solid #2d3139">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-sm btn-primary" onclick="SCRIPTS.saveSettings()">Save access settings</button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
const SCRIPTS = {
    csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',
    canEdit: <?= $canEdit ? 'true' : 'false' ?>,
    canPublish: <?= $canPublish ? 'true' : 'false' ?>,
    baseUrl: <?= json_encode(scripts_public_base_url()) ?>,
    scripts: [],
    historyName: '',
    historySelected: '',
    allowlist: '',

    esc(s) { return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); },
    js(v) { return this.esc(JSON.stringify(String(v ?? ''))); },
    colorFor(name) {
        const colors = ['#58a6ff', '#3fb950', '#d29922', '#f778ba', '#a371f7', '#39c5cf', '#f85149', '#db6d28', '#7ee787', '#bc8cff'];
        let hash = 0;
        for (let i = 0; i < String(name || '').length; i++) hash = ((hash << 5) - hash + String(name).charCodeAt(i)) | 0;
        return colors[Math.abs(hash) % colors.length];
    },
    async api(action, body, method = 'GET') {
        const parts = String(action).split('&');
        let url = '/api/scripts.php?action=' + encodeURIComponent(parts.shift());
        if (parts.length) url += '&' + parts.join('&');
        const opts = { method, headers: {} };
        if (method === 'POST') {
            opts.headers['Content-Type'] = 'application/json';
            opts.headers['X-CSRF-Token'] = this.csrf;
            opts.body = JSON.stringify(body || {});
        }
        const r = await fetch(url, opts);
        const d = await r.json().catch(() => ({}));
        if (!r.ok || d.error) throw new Error(d.error || 'Request failed.');
        return d;
    },

    async load() {
        try {
            const d = await this.api('list');
            this.scripts = d.scripts || [];
            this.baseUrl = d.base_url || this.baseUrl;
            if (this.canPublish) {
                this.allowlist = d.allowed_sources || '';
                const warn = document.getElementById('allowlist-warning');
                if (warn) warn.classList.toggle('d-none', !!d.allowlist_configured);
                const warnFlex = document.getElementById('allowlist-warning');
                if (warnFlex) warnFlex.classList.add('align-items-center');
            }
            this.render();
        } catch (e) {
            document.getElementById('scripts-tbody').innerHTML = `<tr><td colspan="5" class="text-danger text-center py-4">${this.esc(e.message)}</td></tr>`;
        }
    },

    render() {
        const q = (document.getElementById('script-search')?.value || '').toLowerCase().trim();
        const list = this.scripts.filter(s => !q || s.name.toLowerCase().includes(q) || (s.description || '').toLowerCase().includes(q));
        document.getElementById('scripts-count').textContent = this.scripts.length;
        const tb = document.getElementById('scripts-tbody');
        if (!list.length) {
            tb.innerHTML = `<tr><td colspan="5" class="text-muted text-center py-4">${this.scripts.length ? 'No scripts match your search.' : 'No scripts yet. Upload or create one to begin.'}</td></tr>`;
            return;
        }
        tb.innerHTML = list.map(s => {
            const url = s.url || (this.baseUrl + '/scripts/' + encodeURIComponent(s.name));
            const updated = s.updated_at ? `${this.esc(s.updated_at)} <span class="text-muted">by ${this.esc(s.updated_by || '—')}</span>` : '—';
            const size = s.size >= 1024 ? (s.size / 1024).toFixed(1) + ' KB' : s.size + ' B';
            const editors = Array.isArray(s.editors) ? s.editors : [];
            const editorsHtml = editors.length ? `<div class="script-editors">${editors.map(u => {
                const color = /^#[0-9a-f]{6}$/i.test(u.color || '') ? u.color : this.colorFor(u.name);
                const parts = String(u.name || '?').trim().split(/[\s._-]+/).filter(Boolean);
                const ini = parts.length > 1 ? (parts[0][0] + parts[1][0]) : String(parts[0] || '?').slice(0, 2);
                return `<span class="mini-avatar" style="background:${this.esc(color)}" title="${this.esc(u.name)} is editing now">${this.esc(ini.toUpperCase())}</span>`;
            }).join('')}<span class="editor-label"><i class="fa-solid fa-circle" style="font-size:.45rem;vertical-align:middle"></i>${editors.length} editing</span></div>` : '';
            return `<tr data-name="${this.esc(s.name)}">
                <td>
                    <div class="script-name-cell">${this.canEdit ? `<a href="/script_editor.php?name=${encodeURIComponent(s.name)}">${this.esc(s.name)}</a>` : this.esc(s.name)}</div>
                    ${s.description ? `<div class="script-desc">${this.esc(s.description)}</div>` : ''}
                    ${editorsHtml}
                </td>
                <td>${s.enabled ? '<span class="badge bg-success">Enabled</span>' : '<span class="badge bg-secondary">Disabled</span>'}</td>
                <td class="small text-muted">${updated}</td>
                <td class="text-end small text-muted">${size}</td>
                <td class="text-end text-nowrap script-actions">
                    ${this.canEdit ? `<a class="btn btn-outline-primary" href="/script_editor.php?name=${encodeURIComponent(s.name)}" title="Edit"><i class="fa-solid fa-pen-to-square"></i> Edit</a>` : ''}
                    <button class="btn btn-outline-secondary" title="History" onclick="SCRIPTS.openHistory(${this.js(s.name)})"><i class="fa-solid fa-clock-rotate-left"></i></button>
                    <button class="btn btn-outline-secondary" title="Copy fetch URL" onclick="SCRIPTS.copyUrl(${this.js(url)})"><i class="fa-solid fa-copy"></i></button>
                    ${this.canPublish ? `<button class="btn btn-outline-${s.enabled ? 'warning' : 'success'}" title="${s.enabled ? 'Disable' : 'Enable'}" onclick="SCRIPTS.toggle(${this.js(s.name)}, ${s.enabled ? 0 : 1})"><i class="fa-solid fa-${s.enabled ? 'pause' : 'play'}"></i></button>` : ''}
                    ${this.canPublish ? `<button class="btn btn-outline-danger" title="Delete" onclick="SCRIPTS.del(${this.js(s.name)})"><i class="fa-solid fa-trash"></i></button>` : ''}
                </td>
            </tr>`;
        }).join('');
    },

    copyUrl(url) {
        navigator.clipboard.writeText(url).then(() => NCC.toast('Fetch URL copied', 'success'))
            .catch(() => prompt('Fetch URL', url));
    },

    openCreate() {
        document.getElementById('create-name').value = '';
        document.getElementById('create-desc').value = '';
        document.getElementById('create-alert').classList.add('d-none');
        new bootstrap.Modal('#create-modal').show();
    },
    previewName() {},
    async create() {
        const alert = document.getElementById('create-alert');
        const show = (m) => { alert.textContent = m; alert.classList.remove('d-none'); };
        let name = document.getElementById('create-name').value.trim();
        if (name && !name.toLowerCase().endsWith('.rsc')) name += '.rsc';
        const desc = document.getElementById('create-desc').value.trim();
        if (!name) { show('Enter a file name.'); return; }
        try {
            await this.api('create', { name, description: desc, content: '# ' + name + '\n# Created in Scripting Portal\n' }, 'POST');
            location.href = '/script_editor.php?name=' + encodeURIComponent(name);
        } catch (e) { show(e.message); }
    },

    openUpload() {
        document.getElementById('upload-files').value = '';
        document.getElementById('upload-result').innerHTML = '';
        new bootstrap.Modal('#upload-modal').show();
    },
    async upload() {
        const files = [...(document.getElementById('upload-files').files || [])];
        const box = document.getElementById('upload-result');
        if (!files.length) { box.innerHTML = '<div class="text-warning">Choose at least one file.</div>'; return; }
        box.innerHTML = '';
        let ok = 0;
        for (const f of files) {
            let name = f.name.replace(/^.*[\\/]/, '');
            if (!name.toLowerCase().endsWith('.rsc')) {
                box.insertAdjacentHTML('beforeend', `<div class="text-danger">${this.esc(name)}: only .rsc files are allowed.</div>`);
                continue;
            }
            try {
                const content = await f.text();
                await this.api('create', { name, content }, 'POST');
                box.insertAdjacentHTML('beforeend', `<div class="text-success">${this.esc(name)}: uploaded</div>`);
                ok++;
            } catch (e) {
                box.insertAdjacentHTML('beforeend', `<div class="text-danger">${this.esc(name)}: ${this.esc(e.message)}</div>`);
            }
        }
        if (ok) { this.load(); document.getElementById('upload-files').value = ''; }
    },

    async toggle(name, enabled) {
        try {
            await this.api('set_enabled', { name, enabled: !!enabled }, 'POST');
            NCC.toast(enabled ? 'Script enabled' : 'Script disabled', 'success');
            this.load();
        } catch (e) { alert(e.message); }
    },

    async del(name) {
        if (!confirm(`Delete "${name}"? The file stops being served. History stays in git.`)) return;
        try {
            await this.api('delete', { name }, 'POST');
            NCC.toast('Script deleted', 'success');
            this.load();
        } catch (e) { alert(e.message); }
    },

    async openHistory(name) {
        this.historyName = name;
        this.historySelected = '';
        document.getElementById('history-name').textContent = name;
        document.getElementById('history-list').innerHTML = '<div class="text-muted small"><i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…</div>';
        document.getElementById('history-preview-wrap').classList.add('d-none');
        new bootstrap.Modal('#history-modal').show();
        try {
            const d = await this.api('history&name=' + encodeURIComponent(name));
            const h = d.history || [];
            if (!h.length) {
                document.getElementById('history-list').innerHTML = '<div class="text-muted small">No history yet.</div>';
                return;
            }
            document.getElementById('history-list').innerHTML = h.map((c, i) => `
                <div class="d-flex justify-content-between align-items-center gap-2 py-2" style="border-bottom:1px solid #2d3139">
                    <div>
                        <div class="small"><strong>${this.esc(c.subject)}</strong> <span class="badge bg-secondary ms-1" style="font-family:monospace">${this.esc(c.short)}</span></div>
                        <div class="text-muted" style="font-size:.74rem">${this.esc(c.author)} · ${this.esc(c.date)}</div>
                    </div>
                    <button class="btn btn-sm btn-outline-secondary" onclick="SCRIPTS.viewVersion(${this.js(c.hash)}, ${this.js(c.short)})"><i class="fa-solid fa-eye me-1"></i>View</button>
                </div>`).join('');
        } catch (e) {
            document.getElementById('history-list').innerHTML = `<div class="text-danger small">${this.esc(e.message)}</div>`;
        }
    },

    async viewVersion(hash, short) {
        this.historySelected = hash;
        const wrap = document.getElementById('history-preview-wrap');
        wrap.classList.remove('d-none');
        document.getElementById('history-preview-label').textContent = 'Version ' + short;
        document.getElementById('history-preview').textContent = 'Loading…';
        document.getElementById('history-restore-btn').classList.toggle('d-none', !this.canPublish);
        try {
            const d = await this.api('version&name=' + encodeURIComponent(this.historyName) + '&hash=' + encodeURIComponent(hash));
            document.getElementById('history-preview').textContent = d.content;
        } catch (e) {
            document.getElementById('history-preview').textContent = 'Error: ' + e.message;
        }
    },

    async restoreSelected() {
        if (!this.historySelected) return;
        if (!confirm('Restore this version? It becomes a new commit on top of the current history. Open editors will need to reload.')) return;
        try {
            const d = await this.api('restore', { name: this.historyName, hash: this.historySelected }, 'POST');
            NCC.toast(d.changed ? 'Version restored' : (d.message || 'Already current'), 'success');
            bootstrap.Modal.getInstance(document.getElementById('history-modal')).hide();
            this.load();
        } catch (e) { alert(e.message); }
    },

    openSettings() {
        document.getElementById('settings-allowlist').value = this.allowlist || '';
        document.getElementById('settings-base-url').value = <?= json_encode(setting_get('scripts_public_base_url', '')) ?>;
        document.getElementById('settings-alert').classList.add('d-none');
        new bootstrap.Modal('#settings-modal').show();
        this.loadFetchLog();
    },
    async saveSettings() {
        const alert = document.getElementById('settings-alert');
        const show = (m) => { alert.textContent = m; alert.classList.remove('d-none'); };
        try {
            const d = await this.api('save_settings', {
                allowed_sources: document.getElementById('settings-allowlist').value,
                public_base_url: document.getElementById('settings-base-url').value.trim(),
            }, 'POST');
            this.allowlist = d.allowed_sources || '';
            NCC.toast('Access settings saved', 'success');
            this.load();
        } catch (e) { show(e.message); }
    },
    async loadFetchLog() {
        const box = document.getElementById('fetch-log');
        try {
            const d = await this.api('fetch_log');
            const rows = d.log || [];
            if (!rows.length) { box.innerHTML = '<div class="text-muted">No fetches yet.</div>'; return; }
            box.innerHTML = `<div class="table-responsive"><table class="table table-sm table-dark mb-0"><thead><tr><th>Time (UTC)</th><th>Script</th><th>Source IP</th><th>Status</th></tr></thead><tbody>${rows.slice(0, 30).map(r => `<tr><td class="small">${this.esc(r.created_at)}</td><td><code>${this.esc(r.script_name)}</code></td><td>${this.esc(r.ip)}</td><td>${this.esc(r.status)}</td></tr>`).join('')}</tbody></table></div>`;
        } catch (e) { box.innerHTML = `<div class="text-danger small">${this.esc(e.message)}</div>`; }
    },
};
document.addEventListener('DOMContentLoaded', () => {
    SCRIPTS.load();
    // Refresh the list so the "editing now" badges stay current.
    setInterval(() => { if (!document.hidden) SCRIPTS.load(); }, 10000);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
