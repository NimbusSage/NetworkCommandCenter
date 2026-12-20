// ════════════════════════════════════════════════════════════════════════════
// N8NCFG — n8n server settings (Integrations tab)
// ════════════════════════════════════════════════════════════════════════════
const N8NCFG = {
    _loaded: false,
    _status: null,
    _sub: 'overview',

    _esc(str) {
        if (!str && str !== 0) return '';
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    },

    switchSub(tab) {
        this._sub = tab;
        document.querySelectorAll('.n8n-sub-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.n8nSub === tab);
        });
        document.querySelectorAll('.n8n-subpanel').forEach(panel => {
            panel.classList.toggle('d-none', panel.dataset.n8nPanel !== tab);
        });
        if (tab === 'packages') this.loadPackages();
        if (tab === 'maintenance') this.loadMaintenance();
        if (tab === 'activity') this.loadHistory();
        if (tab !== 'maintenance') {
            this.toggleLogFollow(false);
            const follow = document.getElementById('n8n-log-follow');
            if (follow) follow.checked = false;
        }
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

        if (typeof N8NADMIN !== 'undefined') {
            N8NADMIN.render(d.settings || {});
        }
        this._renderEnv(d);
        this._renderMaintStatus(d);
        if (this._packagesUnlocked()) this.loadPackages();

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

    _renderEnv(d) {
        const list = document.getElementById('n8n-custom-list');
        if (list) {
            const rows = Array.isArray(d.custom) ? d.custom : [];
            if (!rows.length) {
                list.innerHTML = '<div class="text-muted small">No custom keys yet.</div>';
            } else {
                list.innerHTML = rows.map(row => {
                    const key = this._esc(row.key);
                    const secretBadge = row.secret
                        ? '<span class="badge bg-warning text-dark ms-1" style="font-size:.64rem">Secret</span>'
                        : '';
                    const missingBadge = row.present === false
                        ? '<span class="badge bg-secondary ms-1" style="font-size:.64rem">Not in env file</span>'
                        : '';
                    const value = row.secret
                        ? '<span class="text-muted small">Set (write-only)</span>'
                        : '<code class="small" style="word-break:break-all">' + this._esc(row.value) + '</code>';
                    const canEdit = document.getElementById('n8n-custom-add-btn');
                    const remove = canEdit
                        ? `<button type="button" class="btn btn-xs btn-outline-danger" title="Remove custom key"
                                onclick="N8NCFG.removeCustomKey(${this._js(row.key)})"><i class="fa-solid fa-trash"></i></button>`
                        : '';
                    return `<div class="d-flex align-items-center justify-content-between gap-2 py-2 border-bottom">
                        <div class="min-width-0">
                            <div><code class="small">${key}</code>${secretBadge}${missingBadge}</div>
                            <div class="mt-1">${value}</div>
                        </div>
                        <div class="flex-shrink-0">${remove}</div>
                    </div>`;
                }).join('');
            }
        }
        const unmanaged = document.getElementById('n8n-unmanaged-list');
        if (unmanaged) {
            const keys = Array.isArray(d.unmanaged) ? d.unmanaged : [];
            unmanaged.innerHTML = keys.length
                ? keys.map(k => `<code class="small me-2 d-inline-block">${this._esc(k)}</code>`).join('')
                : 'None.';
        }
    },

    addCustomKey() {
        const keyEl = document.getElementById('n8n-custom-key');
        const valEl = document.getElementById('n8n-custom-value');
        const secEl = document.getElementById('n8n-custom-secret');
        const result = document.getElementById('n8n-custom-result');
        if (!keyEl || !valEl) return;
        const key = keyEl.value.trim();
        if (!/^[A-Z][A-Z0-9_]{1,63}$/.test(key)) {
            NCC.toast('Custom key must be 2 to 64 uppercase letters, digits or underscores.', 'warn');
            return;
        }
        const payload = { custom: { [key]: valEl.value } };
        if (secEl && secEl.checked) payload.secret_keys = [key];
        if (result) result.textContent = '';
        N8NADMIN.requestAdvanced(payload, 'Custom key saved. n8n restarted and is healthy.', async () => {
            keyEl.value = '';
            valEl.value = '';
            if (secEl) secEl.checked = false;
            await N8NCFG.load();
        });
    },

    removeCustomKey(key) {
        if (!confirm('Remove custom key ' + key + ' from n8n.env and restart n8n?')) return;
        N8NADMIN.requestAdvanced({ custom: { [key]: null } },
            'Custom key removed. n8n restarted and is healthy.', async () => {
                await N8NCFG.load();
            });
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

    copyOauth() {
        const url = document.getElementById('n8n-oauth-url').textContent.trim();
        if (!url || url === '—') return;
        NCC.copyToClipboard(url);
    },

    _packagesUnlocked() {
        const card = document.getElementById('n8n-packages-card');
        return !!card && card.dataset.n8nCanAdvanced === '1';
    },

    async _apiJson(url, method = 'GET', data = null) {
        const opts = {
            method,
            headers: { 'X-CSRF-Token': NCC.csrfToken, 'Accept': 'application/json' },
        };
        if (data && method !== 'GET') {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(data);
        }
        try {
            const res = await fetch(url, opts);
            let body = {};
            try { body = await res.json(); } catch (e) { body = {}; }
            return { ok: res.ok, status: res.status, body };
        } catch (e) {
            return { ok: false, status: 0, body: { error: e.message || 'Network error.' } };
        }
    },

    async _advancedRequest(action, payload, handlers) {
        const url = '/api/n8n.php?action=' + encodeURIComponent(action);
        const res = await this._apiJson(url, 'POST', payload || {});
        if (res.status === 403 && res.body && res.body.code === 'sudo_required') {
            N8NADMIN._afterSudo = () => this._advancedRequest(action, payload, handlers);
            N8NADMIN._openSudo();
            return;
        }
        if (!res.ok) {
            if (handlers && handlers.onError) {
                handlers.onError(res.status, res.body || {});
            } else {
                NCC.toast((res.body && res.body.error) || ('Request failed: ' + res.status), 'error');
            }
            return;
        }
        if (handlers && handlers.onSuccess) handlers.onSuccess(res.body || {});
    },

    async loadPackages() {
        if (!this._packagesUnlocked()) return;
        const list = document.getElementById('n8n-packages-list');
        if (!list) return;
        list.innerHTML = '<span class="text-muted">Loading…</span>';
        try {
            const d = await NCC.api('/api/n8n.php?action=packages_list');
            this._packagesData = d;
            this._renderPackages(d);
        } catch (e) {
            list.innerHTML = '<div class="text-danger">' + this._esc(e.message) + '</div>';
        }
    },

    _renderPackages(d) {
        const blockersEl = document.getElementById('n8n-packages-blockers');
        const blockers = Array.isArray(d.blockers) ? d.blockers : [];
        if (blockersEl) {
            if (!d.managed && blockers.length) {
                blockersEl.innerHTML = '<i class="fa-solid fa-triangle-exclamation me-1"></i>'
                    + 'These packages are installed but not approved: '
                    + blockers.map(k => '<code class="me-1">' + this._esc(k) + '</code>').join('')
                    + ' Enabling the managed list now would make n8n uninstall them. '
                    + '<button type="button" class="btn btn-xs btn-danger ms-2" onclick="N8NCFG.importPackages()">'
                    + '<i class="fa-solid fa-file-import me-1"></i>Import all</button>';
                blockersEl.classList.remove('d-none');
            } else {
                blockersEl.classList.add('d-none');
                blockersEl.innerHTML = '';
            }
        }
        const list = document.getElementById('n8n-packages-list');
        if (!list) return;
        const packages = Array.isArray(d.packages) ? d.packages : [];
        const statusMap = {};
        (Array.isArray(d.status) ? d.status : []).forEach(s => {
            if (s && s.expected !== '') statusMap[s.name] = s;
        });
        if (!packages.length) {
            list.innerHTML = '<div class="text-muted">No approved packages yet.</div>';
            return;
        }
        const rows = packages.map(pkg => {
            const st = statusMap[pkg.name];
            let statusHtml = '<span class="badge bg-secondary">Not checked</span>';
            if (st) {
                if (st.ok) {
                    statusHtml = '<span class="badge bg-success">Installed</span>';
                } else {
                    const actual = st.actual ? st.actual : 'missing';
                    statusHtml = '<span class="badge bg-danger">Mismatch: ' + this._esc(actual)
                        + ' / ' + this._esc(st.expected) + '</span>';
                }
            }
            if (pkg.last_error) {
                statusHtml += '<div class="text-danger" style="font-size:.68rem">' + this._esc(pkg.last_error) + '</div>';
            }
            const scripts = Array.isArray(pkg.install_scripts) ? pkg.install_scripts : [];
            const scriptWarn = scripts.length
                ? '<span class="badge bg-warning text-dark">scripts: ' + this._esc(scripts.join(', ')) + '</span>'
                : '<span class="text-muted">none</span>';
            const verified = pkg.verified
                ? '<span class="badge bg-success">Verified</span>'
                : '<span class="badge bg-secondary">' + (pkg.allow_unverified ? 'Manual checksum' : 'Not verified') + '</span>';
            const deprecated = pkg.deprecated
                ? '<div class="text-warning small">' + this._esc(pkg.deprecated) + '</div>' : '';
            const checksum = pkg.integrity
                ? '<code title="' + this._esc(pkg.integrity) + '">' + this._esc(pkg.integrity.slice(0, 24)) + '…</code>'
                : '<span class="text-danger">none</span>';
            const description = pkg.description
                ? '<div class="text-muted" style="font-size:.7rem">' + this._esc(pkg.description) + '</div>' : '';
            return `<tr>
                <td class="small">
                    <code>${this._esc(pkg.name)}</code>
                    ${description}${deprecated}
                </td>
                <td class="small"><code>${this._esc(pkg.version)}</code></td>
                <td class="small">${checksum}<div class="mt-1">${verified}</div></td>
                <td class="small">${scriptWarn}</td>
                <td class="small">${statusHtml}
                    ${pkg.last_checked_at ? '<div class="text-muted" style="font-size:.68rem">checked ' + this._esc(pkg.last_checked_at) + '</div>' : ''}
                </td>
                <td class="small text-end text-nowrap">
                    <button type="button" class="btn btn-xs btn-outline-secondary me-1"
                            title="Re-apply and reinstall" onclick="N8NCFG.retryPackage(${Number(pkg.id)})">
                        <i class="fa-solid fa-rotate"></i>
                    </button>
                    <button type="button" class="btn btn-xs btn-outline-danger"
                            title="Remove package" onclick="N8NCFG.removePackage(${Number(pkg.id)})">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </td>
            </tr>`;
        }).join('');
        const helperNote = d.helper_ok === false
            ? '<div class="text-warning small mb-2">The n8n helper did not report installed package state; the table shows the approved list only.</div>'
            : '';
        list.innerHTML = helperNote + `<div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Package</th><th>Version</th><th>Checksum</th><th>Install scripts</th><th>Status</th><th></th></tr></thead>
            <tbody>${rows}</tbody></table></div>`;
    },

    async inspectPackage() {
        const input = document.getElementById('n8n-pkg-spec');
        const result = document.getElementById('n8n-pkg-result');
        const review = document.getElementById('n8n-pkg-review');
        const btn = document.getElementById('n8n-pkg-inspect-btn');
        if (!input || !result || !review) return;
        const spec = input.value.trim();
        if (!spec) {
            NCC.toast('Enter a package as name@version.', 'warn');
            return;
        }
        result.className = 'small mt-2 text-muted';
        result.textContent = '';
        review.classList.add('d-none');
        review.innerHTML = '';
        this._inspected = null;
        this._manualSpec = null;
        const old = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Inspecting…';
        }
        try {
            await this._advancedRequest('packages_inspect', { spec }, {
                onSuccess: (d) => {
                    if (!d.package) return;
                    this._inspected = d.package;
                    this._renderInspect(d.package);
                },
                onError: (status, body) => {
                    if (body && body.code === 'registry_unavailable') {
                        this._showManualInspect(spec, body.error || 'The npm registry is unreachable.');
                    } else {
                        result.className = 'small mt-2 text-danger';
                        result.textContent = body.error || 'Inspection failed.';
                    }
                },
            });
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = old;
            }
        }
    },

    _formatBytes(n) {
        n = Number(n || 0);
        if (n < 1024) return n + ' B';
        if (n < 1024 * 1024) return (n / 1024).toFixed(1) + ' KiB';
        return (n / (1024 * 1024)).toFixed(1) + ' MiB';
    },

    _renderInspect(pkg) {
        const review = document.getElementById('n8n-pkg-review');
        if (!review) return;
        const scripts = Array.isArray(pkg.install_scripts) ? pkg.install_scripts : [];
        const scriptsHtml = scripts.length
            ? '<span class="text-warning fw-semibold">' + this._esc(scripts.join(', ')) + '</span> (reviewed, will run during install)'
            : '<span class="text-muted">none</span>';
        const maintainers = Array.isArray(pkg.maintainers) ? pkg.maintainers.join(', ') : '';
        const deprecated = pkg.deprecated
            ? `<tr><th class="text-warning">Deprecated</th><td class="text-warning">${this._esc(pkg.deprecated)}</td></tr>` : '';
        review.innerHTML = `<h6 class="fw-semibold mb-2"><i class="fa-solid fa-clipboard-check me-1"></i>Review package</h6>
            <div class="mb-2"><code class="fs-6">${this._esc(pkg.name)}@${this._esc(pkg.version)}</code></div>
            <p class="small mb-2">${this._esc(pkg.description || 'No description provided.')}</p>
            <table class="table table-sm small mb-2">
                <tr><th style="width:180px">Author</th><td>${this._esc(pkg.author || '—')}</td></tr>
                <tr><th>Maintainers</th><td>${this._esc(maintainers || '—')}</td></tr>
                <tr><th>License</th><td>${this._esc(pkg.license || '—')}</td></tr>
                <tr><th>Published</th><td>${this._esc(pkg.published_at || '—')}</td></tr>
                <tr><th>Unpacked size</th><td>${this._esc(this._formatBytes(pkg.unpacked_size))} · ${Number(pkg.file_count || 0)} files</td></tr>
                ${deprecated}
                <tr><th>Install scripts</th><td>${scriptsHtml}</td></tr>
                <tr><th>Pinned checksum</th><td><code class="small" style="word-break:break-all">${this._esc(pkg.integrity)}</code></td></tr>
            </table>
            <div class="alert alert-warning py-2 small">
                Approving writes the package list to n8n.env and restarts n8n. n8n installs the package as
                the <code>n8n</code> user. After restart NCC verifies the on-disk version.
            </div>
            <button type="button" class="btn btn-sm btn-primary" id="n8n-pkg-approve-btn"
                    onclick="N8NCFG.approveInspected()">
                <i class="fa-solid fa-check me-1"></i>Approve and install
            </button>`;
        review.classList.remove('d-none');
    },

    _showManualInspect(spec, message) {
        const review = document.getElementById('n8n-pkg-review');
        if (!review) return;
        this._manualSpec = spec;
        review.innerHTML = `<h6 class="fw-semibold mb-2"><i class="fa-solid fa-plug-circle-xmark me-1"></i>Registry unavailable</h6>
            <div class="alert alert-warning py-2 small">${this._esc(message)}</div>
            <p class="small">You can approve <code>${this._esc(spec)}</code> only with a sha512 checksum you obtained from a trusted source. This approval is marked <strong>not verified</strong>.</p>
            <div class="row g-2 align-items-end">
                <div class="col-md-8">
                    <label class="form-label small mb-1" for="n8n-pkg-manual-integrity">sha512 checksum</label>
                    <input type="text" id="n8n-pkg-manual-integrity" class="form-control form-control-sm font-monospace"
                           placeholder="sha512-..." autocomplete="off" spellcheck="false">
                </div>
                <div class="col-md-4">
                    <button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="N8NCFG.approveUnverified()">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>Approve unverified
                    </button>
                </div>
            </div>`;
        review.classList.remove('d-none');
    },

    _packageApplySuccess(d, message) {
        const failed = (d.packages_status || []).filter(s => !s.ok);
        if (failed.length) {
            NCC.toast('n8n restarted, but ' + failed.length + ' package(s) did not install at the pinned version. Use Retry.', 'warn');
        } else {
            NCC.toast(message || 'Package list applied. n8n restarted and is healthy.', 'success');
        }
    },

    _approvePayload(payload) {
        const result = document.getElementById('n8n-pkg-result');
        this._advancedRequest('packages_approve', payload, {
            onSuccess: async (d) => {
                this._packageApplySuccess(d, 'Package approved. n8n restarted.');
                const review = document.getElementById('n8n-pkg-review');
                const input = document.getElementById('n8n-pkg-spec');
                if (review) { review.classList.add('d-none'); review.innerHTML = ''; }
                if (input) input.value = '';
                if (result) { result.textContent = ''; }
                this._inspected = null;
                this._manualSpec = null;
                await N8NCFG.load();
                await this.loadPackages();
            },
            onError: (status, body) => {
                const msg = body.error || 'Could not approve the package.';
                if (body.code === 'packages_blockers') {
                    NCC.toast(msg, 'warn');
                    N8NCFG.loadPackages();
                    return;
                }
                if (result) {
                    result.className = 'small mt-2 text-danger';
                    result.textContent = msg;
                }
                NCC.toast(msg, 'error');
            },
        });
    },

    approveInspected() {
        if (!this._inspected) return;
        const btn = document.getElementById('n8n-pkg-approve-btn');
        if (btn) btn.disabled = true;
        const pkg = this._inspected;
        this._approvePayload({ name: pkg.name, version: pkg.version });
        setTimeout(() => { if (btn) btn.disabled = false; }, 1500);
    },

    approveUnverified() {
        const input = document.getElementById('n8n-pkg-manual-integrity');
        const result = document.getElementById('n8n-pkg-result');
        const spec = this._manualSpec;
        const integrity = input ? input.value.trim() : '';
        if (!spec) return;
        if (!/^sha512-[A-Za-z0-9+/=]{40,}$/.test(integrity)) {
            if (result) {
                result.className = 'small mt-2 text-danger';
                result.textContent = 'Enter the full sha512-… checksum.';
            }
            return;
        }
        this._approvePayload({ spec, allow_unverified: true, integrity });
    },

    retryPackage(id) {
        const d = this._packagesData || {};
        const pkg = (Array.isArray(d.packages) ? d.packages : []).find(p => Number(p.id) === Number(id));
        if (!pkg) return;
        this._approvePayload({
            name: pkg.name, version: pkg.version,
            allow_unverified: true, integrity: pkg.integrity,
        });
    },

    removePackage(id) {
        const d = this._packagesData || {};
        const pkg = (Array.isArray(d.packages) ? d.packages : []).find(p => Number(p.id) === Number(id));
        if (!pkg) return;
        if (!confirm('Remove ' + pkg.name + '@' + pkg.version + '? n8n uninstalls it on restart.')) return;
        this._advancedRequest('packages_remove', { id: Number(id) }, {
            onSuccess: async (res) => {
                this._packageApplySuccess(res, 'Package removed. n8n restarted.');
                await N8NCFG.load();
                await this.loadPackages();
            },
            onError: (status, body) => NCC.toast(body.error || 'Could not remove the package.', 'error'),
        });
    },

    importPackages() {
        if (!confirm('Import all installed community packages into the approved list? Each one is inspected and pinned to its installed version.')) return;
        this._advancedRequest('packages_import', {}, {
            onSuccess: async (res) => {
                this._packageApplySuccess(res, 'Installed packages imported and pinned. n8n restarted.');
                await N8NCFG.load();
                await this.loadPackages();
            },
            onError: (status, body) => {
                NCC.toast(body.error || 'Could not import the installed packages.', 'error');
                this.loadPackages();
            },
        });
    },

    _maintUnlocked() {
        const card = document.getElementById('n8n-maintenance-card');
        return !!card && card.dataset.n8nCanAdvanced === '1';
    },

    _renderMaintStatus(d) {
        const version = document.getElementById('n8n-maint-version');
        if (version) version.textContent = d.version ? 'v' + d.version : '—';
        const prev = document.getElementById('n8n-maint-prev');
        if (prev) prev.textContent = d.previous_version || '—';
        const timer = document.getElementById('n8n-update-timer');
        if (timer) timer.checked = !!d.update_timer;
    },

    loadMaintenance() {
        if (!this._maintUnlocked()) return;
        this.loadBackups();
        this.loadLogs(false, true);
    },

    async loadBackups() {
        if (!this._maintUnlocked()) return;
        const list = document.getElementById('n8n-backup-list');
        if (!list) return;
        list.innerHTML = '<span class="text-muted">Loading…</span>';
        try {
            const d = await NCC.api('/api/n8n.php?action=backup_list');
            if (!d.ok) throw new Error(d.error || 'Could not list backups.');
            this._renderBackups(Array.isArray(d.backups) ? d.backups : []);
        } catch (e) {
            list.innerHTML = '<div class="text-danger">' + this._esc(e.message) + '</div>';
        }
    },

    _renderBackups(backups) {
        const list = document.getElementById('n8n-backup-list');
        if (!list) return;
        if (!backups.length) {
            list.innerHTML = '<div class="text-muted">No manual backups yet.</div>';
            return;
        }
        const rows = backups.map(b => {
            const created = b.created_at ? new Date(Number(b.created_at) * 1000).toLocaleString() : '—';
            const size = this._formatBytes(b.size);
            return `<tr>
                <td class="small"><code>${this._esc(b.id)}</code></td>
                <td class="small">${this._esc(created)}</td>
                <td class="small">${this._esc(size)}</td>
                <td class="small text-end text-nowrap">
                    <button type="button" class="btn btn-xs btn-outline-secondary me-1" title="Download backup"
                            onclick="N8NCFG.exportBackup(${this._js(b.id)})">
                        <i class="fa-solid fa-download"></i>
                    </button>
                    <button type="button" class="btn btn-xs btn-outline-danger" title="Restore backup"
                            onclick="N8NCFG.restoreBackup(${this._js(b.id)})">
                        <i class="fa-solid fa-rotate-left me-1"></i>Restore
                    </button>
                </td>
            </tr>`;
        }).join('');
        list.innerHTML = `<div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Backup</th><th>Created</th><th>Size</th><th></th></tr></thead>
            <tbody>${rows}</tbody></table></div>`;
    },

    createBackup() {
        const btn = document.getElementById('n8n-backup-create');
        const result = document.getElementById('n8n-backup-result');
        if (btn) btn.disabled = true;
        if (result) result.textContent = 'Stopping n8n and creating the backup…';
        this._advancedRequest('backup_create', {}, {
            onSuccess: async (d) => {
                if (result) {
                    result.className = 'small mb-2 text-success';
                    result.textContent = d.message || 'Backup created.';
                }
                NCC.toast(d.message || 'Backup created.', 'success');
                await this.loadBackups();
            },
            onError: (status, body) => {
                if (result) {
                    result.className = 'small mb-2 text-danger';
                    result.textContent = body.error || 'Could not create the backup.';
                }
                NCC.toast(body.error || 'Could not create the backup.', 'error');
            },
        }).finally(() => { if (btn) btn.disabled = false; });
    },

    restoreBackup(id) {
        const msg = 'Restore backup ' + id + '?\n\nThis replaces the n8n data folder AND /etc/n8n/n8n.env '
            + '(including the encryption key), then restarts n8n. Current data is moved aside and put back if n8n fails to start.';
        if (!confirm(msg)) return;
        this._advancedRequest('backup_restore', { id }, {
            onSuccess: async (d) => {
                NCC.toast(d.message || 'Backup restored.', 'success');
                await N8NCFG.load();
                await this.loadBackups();
            },
            onError: (status, body) => NCC.toast(body.error || 'Could not restore the backup.', 'error'),
        });
    },

    async exportBackup(id) {
        let res;
        try {
            res = await fetch('/api/n8n.php?action=backup_export', {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': NCC.csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ id }),
            });
        } catch (e) {
            NCC.toast(e.message || 'Download failed.', 'error');
            return;
        }
        if (!res.ok) {
            const body = await res.json().catch(() => ({}));
            if (res.status === 403 && body.code === 'sudo_required') {
                N8NADMIN._afterSudo = () => this.exportBackup(id);
                N8NADMIN._openSudo();
                return;
            }
            NCC.toast(body.error || 'Could not download the backup.', 'error');
            return;
        }
        const blob = await res.blob();
        const cd = res.headers.get('Content-Disposition') || '';
        const m = /filename="([^"]+)"/.exec(cd);
        const filename = m ? m[1] : ('ncc-n8n-backup-' + id + '.tar.gz');
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
        NCC.toast('Backup downloaded.', 'success');
    },

    startUpdate() {
        const input = document.getElementById('n8n-update-version');
        const result = document.getElementById('n8n-update-result');
        const version = input ? input.value.trim() : '';
        if (!/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/.test(version)) {
            if (result) {
                result.className = 'small mt-2 text-danger';
                result.textContent = 'Enter an exact n8n version such as 2.50.15.';
            }
            return;
        }
        const btn = document.getElementById('n8n-update-start');
        if (btn) btn.disabled = true;
        this._advancedRequest('update', { version }, {
            onSuccess: (d) => {
                const msg = d.message || ('Update to ' + version + ' started.');
                if (result) {
                    result.className = 'small mt-2 text-success';
                    result.textContent = msg + ' Check service logs or wait for the unit to finish.';
                }
                NCC.toast(msg, 'success');
            },
            onError: (status, body) => {
                if (result) {
                    result.className = 'small mt-2 text-danger';
                    result.textContent = body.error || 'Could not start the update.';
                }
                NCC.toast(body.error || 'Could not start the update.', 'error');
            },
        }).finally(() => { if (btn) btn.disabled = false; });
    },

    rollbackUpdate() {
        if (!confirm('Start the n8n rollback job using the recorded previous version?')) return;
        const result = document.getElementById('n8n-update-result');
        this._advancedRequest('rollback', {}, {
            onSuccess: (d) => {
                const msg = d.message || 'Rollback started.';
                if (result) {
                    result.className = 'small mt-2 text-success';
                    result.textContent = msg;
                }
                NCC.toast(msg, 'success');
            },
            onError: (status, body) => {
                if (result) {
                    result.className = 'small mt-2 text-danger';
                    result.textContent = body.error || 'Could not start the rollback.';
                }
                NCC.toast(body.error || 'Could not start the rollback.', 'error');
            },
        });
    },

    setTimer(enabled) {
        const checkbox = document.getElementById('n8n-update-timer');
        if (checkbox) checkbox.disabled = true;
        this._advancedRequest('timer', { enabled: !!enabled }, {
            onSuccess: () => {
                NCC.toast(enabled ? 'Automatic n8n updates enabled.' : 'Automatic n8n updates disabled.', 'success');
            },
            onError: (status, body) => {
                if (checkbox) checkbox.checked = !enabled;
                NCC.toast(body.error || 'Could not change the update timer.', 'error');
            },
        }).finally(() => { if (checkbox) checkbox.disabled = false; });
    },

    async loadLogs(append = false, reset = false) {
        if (!this._maintUnlocked()) return;
        const view = document.getElementById('n8n-log-view');
        const linesSel = document.getElementById('n8n-log-lines');
        if (!view) return;
        if (reset) this._logCursor = '';
        const lines = linesSel ? linesSel.value : '200';
        // A follow poll starts after the last loaded timestamp; a fresh load
        // always asks for the last N lines.
        if (append && !this._logCursor) return;
        let url = '/api/n8n.php?action=logs&lines=' + encodeURIComponent(lines);
        if (append && this._logCursor) {
            url += '&since=' + encodeURIComponent(this._logCursor);
        }
        if (!append) {
            view.textContent = 'Loading logs…';
        }
        try {
            const d = await NCC.api(url);
            if (!d.ok) throw new Error(d.error || 'Could not read the logs.');
            const rows = Array.isArray(d.lines) ? d.lines : [];
            if (d.cursor) this._logCursor = d.cursor;
            if (append) {
                if (rows.length) {
                    const prev = view.textContent === 'Select refresh to load logs.' ? '' : view.textContent;
                    view.textContent = (prev ? prev.replace(/\n+$/, '') + '\n' : '') + rows.join('\n');
                }
            } else {
                view.textContent = rows.length ? rows.join('\n') : 'No log lines returned.';
            }
            view.scrollTop = view.scrollHeight;
        } catch (e) {
            if (!append) view.textContent = 'Could not load logs: ' + (e.message || 'error');
        }
    },

    toggleLogFollow(enabled) {
        if (this._logTimer) {
            clearInterval(this._logTimer);
            this._logTimer = null;
        }
        if (enabled) {
            this.loadLogs(true);
            this._logTimer = setInterval(() => {
                const follow = document.getElementById('n8n-log-follow');
                if (!follow || !follow.checked) {
                    this.toggleLogFollow(false);
                    return;
                }
                this.loadLogs(true);
            }, 5000);
        }
    },

    _activityUnlocked() {
        const card = document.getElementById('n8n-activity-card');
        return !!card && card.dataset.n8nCanAdvanced === '1';
    },

    async loadHistory() {
        if (!this._activityUnlocked()) return;
        const list = document.getElementById('n8n-history-list');
        if (!list) return;
        list.innerHTML = '<span class="text-muted">Loading…</span>';
        try {
            const d = await NCC.api('/api/n8n.php?action=history&limit=100');
            this._history = Array.isArray(d.history) ? d.history : [];
            this._renderHistory(this._history);
        } catch (e) {
            list.innerHTML = '<div class="text-danger">' + this._esc(e.message) + '</div>';
        }
    },

    _renderHistory(rows) {
        const list = document.getElementById('n8n-history-list');
        if (!list) return;
        if (!rows.length) {
            list.innerHTML = '<div class="text-muted">No changes recorded yet.</div>';
            return;
        }
        const html = rows.map(row => {
            let before = {};
            let after = {};
            try { before = JSON.parse(row.before_json || '{}') || {}; } catch (e) { before = {}; }
            try { after = JSON.parse(row.after_json || '{}') || {}; } catch (e) { after = {}; }
            const keys = Array.from(new Set([...Object.keys(before), ...Object.keys(after)]));
            const diffs = keys.map(key => {
                const oldV = before[key] === undefined ? '' : String(before[key]);
                const newV = after[key] === undefined ? '' : String(after[key]);
                const display = v => v === '' ? '<span class="text-muted">(empty)</span>' : this._esc(v);
                return `<tr>
                    <td class="small"><code>${this._esc(key)}</code></td>
                    <td class="small text-break">${display(oldV)}</td>
                    <td class="small text-break">${display(newV)}</td>
                </tr>`;
            }).join('');
            const revertable = Object.keys(before).some(key => {
                const v = String(before[key]);
                return v !== '' && v !== '***' && !/(_PASS|_TOKEN|_KEY|_SECRET)$/.test(key);
            });
            const revertBtn = revertable
                ? `<button type="button" class="btn btn-xs btn-outline-warning ms-2"
                           title="Restore the previous values from this change"
                           onclick="N8NCFG.revertHistory(${Number(row.id)})">
                       <i class="fa-solid fa-rotate-left me-1"></i>Revert
                   </button>`
                : '';
            const revertNote = Number(row.revert_of) > 0
                ? '<span class="badge bg-info text-dark ms-1">revert of #' + Number(row.revert_of) + '</span>'
                : '';
            const resultBadge = row.result === 'ok'
                ? '<span class="badge bg-success">ok</span>'
                : '<span class="badge bg-danger">' + this._esc(row.result || 'failed') + '</span>';
            const message = row.message
                ? '<div class="text-muted" style="font-size:.7rem;">' + this._esc(row.message) + '</div>' : '';
            const table = diffs
                ? `<div class="table-responsive mt-2"><table class="table table-sm table-bordered align-middle mb-0">
                       <thead><tr><th style="width:32%">Key</th><th>Before</th><th>After</th></tr></thead>
                       <tbody>${diffs}</tbody></table></div>`
                : '';
            return `<div class="border rounded p-2 mb-2">
                <div class="d-flex align-items-start justify-content-between gap-2 flex-wrap">
                    <div>
                        <span class="fw-semibold">#${Number(row.id)}</span>
                        <code class="ms-1">${this._esc(row.action)}</code>
                        ${resultBadge}${revertNote}
                        <span class="text-muted ms-2">${this._esc(row.actor_name || 'unknown')} · ${this._esc(row.ts || '')}</span>
                        ${message}
                    </div>
                    <div class="flex-shrink-0">${revertBtn}</div>
                </div>
                ${table}
            </div>`;
        }).join('');
        list.innerHTML = html;
    },

    revertHistory(id) {
        const row = (this._history || []).find(r => Number(r.id) === Number(id));
        if (!row) return;
        if (!confirm('Revert change #' + id + '?\n\nThis writes the previous catalog values to n8n.env and restarts n8n. Secret values are skipped.')) return;
        this._advancedRequest('revert', { id: Number(id) }, {
            onSuccess: async (res) => {
                const failed = res.changed && res.changed.some(c => c.secret);
                NCC.toast(failed
                    ? 'Settings reverted. Secret values were skipped and must be re-entered.'
                    : 'Settings reverted. n8n restarted and is healthy.', 'success');
                await N8NCFG.load();
                await this.loadHistory();
            },
            onError: (status, body) => NCC.toast(body.error || 'Could not revert this change.', 'error'),
        });
    },

    _js(v) {
        return this._esc(JSON.stringify(String(v ?? '')));
    },
};

// ════════════════════════════════════════════════════════════════════════════
// N8NADMIN — catalog-driven settings editor with a review-before-apply modal
// ════════════════════════════════════════════════════════════════════════════
const N8NADMIN = {
    _initial: {},
    _pending: null,
    _pendingGroup: '',

    _esc(str) {
        if (!str && str !== 0) return '';
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    },

    _js(v) { return this._esc(JSON.stringify(String(v ?? ''))); },

    _isSecretKey(key) {
        return /(_PASS|_TOKEN|_KEY|_SECRET)$/.test(key);
    },

    _nodeDefaults(el) {
        const hidden = document.getElementById('n8n-nodes-default');
        return (hidden && hidden.value) || el.dataset.n8nDefault || '[]';
    },

    _parseList(raw, el) {
        const text = String(raw || '').trim();
        if (text === '') {
            try {
                const def = JSON.parse(this._nodeDefaults(el));
                return Array.isArray(def) ? def.map(String) : [];
            } catch (e) { return []; }
        }
        try {
            const parsed = JSON.parse(text);
            return Array.isArray(parsed) ? parsed.map(String) : [];
        } catch (e) { return []; }
    },

    render(settings) {
        this._initial = {};
        document.querySelectorAll('[data-n8n-key]').forEach(el => {
            const key = el.dataset.n8nKey;
            if (el.dataset.n8nType === 'node_list') {
                const raw = Object.prototype.hasOwnProperty.call(settings, key)
                    ? String(settings[key])
                    : (el.dataset.n8nInitial || '');
                const list = this._parseList(raw, el);
                el.querySelectorAll('.n8n-node-checkbox').forEach(cb => {
                    cb.checked = list.includes(cb.value);
                });
                const checked = Array.from(el.querySelectorAll('.n8n-node-checkbox'))
                    .filter(cb => cb.checked).map(cb => cb.value);
                const json = JSON.stringify(checked);
                el.dataset.n8nInitial = json;
                this._initial[key] = json;
                return;
            }
            if (el.disabled) return;
            const tag = el.tagName;
            if (tag === 'SELECT' || tag === 'INPUT' || tag === 'TEXTAREA') {
                const val = Object.prototype.hasOwnProperty.call(settings, key)
                    ? String(settings[key])
                    : (el.dataset.n8nInitial || '');
                el.value = val;
                el.dataset.n8nInitial = val;
                this._initial[key] = val;
            }
        });
    },

    collect() {
        const out = {};
        document.querySelectorAll('[data-n8n-key]').forEach(el => {
            const key = el.dataset.n8nKey;
            if (el.dataset.n8nType === 'node_list') {
                const list = Array.from(el.querySelectorAll('.n8n-node-checkbox'))
                    .filter(cb => cb.checked).map(cb => cb.value);
                out[key] = JSON.stringify(list);
                return;
            }
            if (el.disabled) return;
            const tag = el.tagName;
            if (tag === 'SELECT' || tag === 'INPUT' || tag === 'TEXTAREA') {
                out[key] = el.value;
            }
        });
        return out;
    },

    collectChanges() {
        const current = this.collect();
        const tiers = {};
        document.querySelectorAll('[data-n8n-key]').forEach(el => {
            tiers[el.dataset.n8nKey] = el.dataset.n8nTier || 'safe';
        });
        const changes = [];
        for (const [key, value] of Object.entries(current)) {
            const old = Object.prototype.hasOwnProperty.call(this._initial, key)
                ? this._initial[key]
                : '';
            if (value !== old) {
                changes.push({ key, old, new: value, tier: tiers[key] || 'safe' });
            }
        }
        return changes;
    },

    isDirty() {
        return this.collectChanges().length > 0;
    },

    save(group) {
        const changes = this.collectChanges();
        if (!changes.length) {
            NCC.toast('No changes to save.', 'info');
            return;
        }
        this._pendingGroup = group || '';
        this.showReview(changes);
    },

    showReview(diff) {
        this._pending = diff;
        const list = document.getElementById('n8n-review-list');
        if (!list) {
            if (confirm('Apply ' + diff.length + ' setting change(s)? n8n will restart.')) this.apply();
            return;
        }
        list.innerHTML = diff.map(c => {
            const secret = this._isSecretKey(c.key);
            const oldV = secret ? '***' : this._esc(c.old === '' ? '(unset)' : c.old);
            const newV = secret ? '***' : this._esc(c.new === '' ? '(empty)' : c.new);
            return `<tr>
                <td class="small"><code>${this._esc(c.key)}</code></td>
                <td class="small text-muted text-break">${oldV}</td>
                <td class="small text-success text-break">${newV}</td>
            </tr>`;
        }).join('');
        const modalEl = document.getElementById('n8n-review-modal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else if (confirm('Apply ' + diff.length + ' setting change(s)? n8n will restart.')) {
            this.apply();
        }
    },

    async apply() {
        if (!this._pending || !this._pending.length) return;
        for (const c of this._pending) {
            if (c.tier === 'dangerous') {
                const typed = prompt('This is a dangerous change. Type ' + c.key + ' to confirm.');
                if (typed !== c.key) {
                    NCC.toast('Confirmation did not match. Nothing was saved.', 'warn');
                    return;
                }
            }
        }
        const settings = {};
        let needsAdvanced = false;
        for (const c of this._pending) {
            settings[c.key] = c.new;
            if (c.tier === 'advanced' || c.tier === 'dangerous') needsAdvanced = true;
        }
        const btn = document.getElementById('n8n-review-apply');
        const old = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Applying…';
        }
        const action = needsAdvanced ? 'save_advanced' : 'save_settings';
        this._postWrite(action, { settings }, async () => {
            const modalEl = document.getElementById('n8n-review-modal');
            if (modalEl && typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            }
            this._pending = null;
            NCC.toast('n8n settings saved. n8n restarted and is healthy.', 'success');
            await N8NCFG.load();
        }, () => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = old;
            }
        });
    },

    requestAdvanced(payload, successMessage, onDone) {
        this._postWrite('save_advanced', payload, async (res) => {
            NCC.toast(successMessage || 'Saved.', 'success');
            if (onDone) await onDone(res);
        });
    },

    _postWrite(action, payload, onSuccess, onFailure) {
        const finish = () => { if (onFailure) onFailure(); };
        NCC.api('/api/n8n.php?action=' + action, 'POST', payload)
            .then(async (res) => {
                if (res && res.ok === false) throw new Error(res.error || 'Request failed.');
                await onSuccess(res);
                finish();
            })
            .catch((e) => {
                const msg = String(e && e.message ? e.message : 'Request failed.');
                if (msg.toLowerCase().includes('second factor')) {
                    this._afterSudo = () => this._postWrite(action, payload, onSuccess, onFailure);
                    finish();
                    this._openSudo();
                    return;
                }
                finish();
                NCC.toast(msg, 'error');
            });
    },

    _openSudo() {
        const review = document.getElementById('n8n-review-modal');
        if (review && typeof bootstrap !== 'undefined') {
            const inst = bootstrap.Modal.getInstance(review);
            if (inst) inst.hide();
        }
        const input = document.getElementById('n8n-sudo-code');
        const err = document.getElementById('n8n-sudo-error');
        if (input) input.value = '';
        if (err) err.textContent = '';
        const modalEl = document.getElementById('n8n-sudo-modal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            modalEl.addEventListener('shown.bs.modal', () => { if (input) input.focus(); }, { once: true });
        }
    },

    async submitSudo() {
        const input = document.getElementById('n8n-sudo-code');
        const err = document.getElementById('n8n-sudo-error');
        const btn = document.getElementById('n8n-sudo-submit');
        const code = input ? input.value.trim() : '';
        if (!code) {
            if (err) err.textContent = 'Enter a 6-digit code.';
            return;
        }
        const old = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Verifying…';
        }
        try {
            await NCC.api('/api/n8n.php?action=verify_2fa', 'POST', { code });
            const modalEl = document.getElementById('n8n-sudo-modal');
            if (modalEl && typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            }
            const cb = this._afterSudo;
            this._afterSudo = null;
            if (cb) cb();
        } catch (e) {
            if (err) err.textContent = e.message || 'Verification failed.';
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = old;
            }
        }
    },
};
