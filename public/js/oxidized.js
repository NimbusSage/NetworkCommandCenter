/**
 * NetworkCommandCenter — Oxidized Configs page
 *
 * Talks only to /api/oxidized.php (server-side proxy). No direct browser
 * requests to the Oxidized host.
 */
const OXI = {
    servers: [],
    serverId: 0,
    nodes: [],
    counts: { total: 0, success: 0, never: 0, failed: 0 },
    filtered: [],
    visibleLimit: 80,
    selected: null,
    versions: [],
    versionsLoaded: false,
    versionsLoading: false,
    configText: '',
    nodesCachedAt: 0,
    _loadToken: 0,
    _serversModalOpen: false,

    // ── Startup ───────────────────────────────────────────────────────────────

    async init() {
        await this.loadServers();
        if (new URLSearchParams(location.search).get('servers') === '1'
            && document.getElementById('ox-servers-modal')) {
            this.openServers();
        }
    },

    async loadServers() {
        try {
            const d = await NCC.api('/api/oxidized.php?action=list_servers');
            this.servers = d.servers || [];
        } catch (e) {
            this._fatal('Could not load Oxidized server settings: ' + e.message);
            return;
        }
        if (!this.servers.length) {
            this._showEmpty();
            return;
        }

        const select = document.getElementById('ox-server-select');
        const saved = parseInt(localStorage.getItem('ncc.oxidized.serverId') || '0', 10);
        select.innerHTML = this.servers.map(s =>
            `<option value="${s.id}">${this._esc(s.label)}${s.enabled ? '' : ' (disabled)'}</option>`
        ).join('');
        const pick = this.servers.find(s => s.id === saved) || this.servers.find(s => s.enabled) || this.servers[0];
        select.value = String(pick.id);
        this.serverId = pick.id;

        document.getElementById('ox-empty').classList.add('d-none');
        document.getElementById('ox-main').classList.remove('d-none');
        await this.loadNodes(false);
    },

    onServerChange() {
        const select = document.getElementById('ox-server-select');
        const id = parseInt(select.value || '0', 10);
        if (!id || id === this.serverId) return;
        this.serverId = id;
        localStorage.setItem('ncc.oxidized.serverId', String(id));
        this.selected = null;
        this.versions = [];
        this.configText = '';
        document.getElementById('ox-detail-empty').classList.remove('d-none');
        document.getElementById('ox-detail-body').classList.add('d-none');
        this.loadNodes(false);
    },

    // ── Node list ─────────────────────────────────────────────────────────────

    async loadNodes(refresh) {
        const btn = document.getElementById('ox-refresh-btn');
        const list = document.getElementById('ox-node-list');
        const alert = document.getElementById('ox-alert');
        alert.classList.add('d-none');
        list.innerHTML = '<div class="text-center text-muted p-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading devices…</div>';
        if (btn) btn.disabled = true;

        const token = ++this._loadToken;
        try {
            const url = `/api/oxidized.php?action=nodes&server_id=${this.serverId}${refresh ? '&refresh=1' : ''}`;
            const d = await NCC.api(url);
            if (token !== this._loadToken) return;

            this.nodes = d.nodes || [];
            this.counts = d.counts || { total: this.nodes.length, success: 0, never: 0, failed: 0 };
            this.nodesCachedAt = d.cached_at || 0;
            this.visibleLimit = 80;

            this._renderStats();
            this._renderGroupFilter();
            this.renderNodes();
            this._setConn(true, `${this.counts.total.toLocaleString()} devices`);
            if (btn) btn.disabled = false;
        } catch (e) {
            if (token !== this._loadToken) return;
            this.nodes = [];
            this.filtered = [];
            this._setConn(false, 'Unreachable');
            alert.innerHTML = `<i class="fa-solid fa-triangle-exclamation me-2"></i>${this._esc(e.message)}
                <button class="btn btn-sm btn-outline-secondary ms-2" onclick="OXI.loadNodes(true)">Retry</button>`;
            alert.classList.remove('d-none');
            list.innerHTML = '<div class="text-center text-muted p-4" style="font-size:.82rem">No devices loaded.</div>';
            document.getElementById('ox-node-footer').textContent = '';
            if (btn) btn.disabled = false;
        }
    },

    _renderStats() {
        document.getElementById('ox-stat-total').textContent = this.counts.total.toLocaleString();
        document.getElementById('ox-stat-success').textContent = this.counts.success.toLocaleString();
        document.getElementById('ox-stat-failed').textContent = this.counts.failed.toLocaleString();
        document.getElementById('ox-stat-never').textContent = this.counts.never.toLocaleString();
        const badge = document.getElementById('ox-node-count');
        if (badge) badge.textContent = this.counts.total.toLocaleString();
    },

    _renderGroupFilter() {
        const sel = document.getElementById('ox-group-filter');
        const current = sel.value;
        const groups = Array.from(new Set(this.nodes.map(n => n.group || 'default'))).sort((a, b) => a.localeCompare(b));
        sel.innerHTML = '<option value="">All groups</option>' +
            groups.map(g => `<option value="${this._esc(g)}">${this._esc(g)}</option>`).join('');
        if (groups.includes(current)) sel.value = current;
    },

    renderNodes() {
        const q = (document.getElementById('ox-search').value || '').trim().toLowerCase();
        const grp = document.getElementById('ox-group-filter').value;
        const st = document.getElementById('ox-status-filter').value;

        const matched = this.nodes.filter(n => {
            if (grp && (n.group || 'default') !== grp) return false;
            if (st === 'success' && n.status !== 'success') return false;
            if (st === 'never' && n.status !== 'never') return false;
            if (st === 'problem' && (n.status === 'success' || n.status === 'never')) return false;
            if (q) {
                const hay = `${n.full_name} ${n.model} ${n.group}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
        this.filtered = matched;

        const el = document.getElementById('ox-node-list');
        const footer = document.getElementById('ox-node-footer');
        if (!matched.length) {
            el.innerHTML = '<div class="text-center text-muted p-4" style="font-size:.82rem"><i class="fa-solid fa-magnifying-glass me-1"></i>No devices match these filters.</div>';
            footer.innerHTML = this.nodes.length ? `${this.nodes.length.toLocaleString()} devices total` : '';
            return;
        }

        const shown = matched.slice(0, this.visibleLimit);
        el.innerHTML = shown.map(n => {
            const meta = this.statusMeta(n.status);
            const active = this.selected && this.selected.full_name === n.full_name ? ' ox-node-active' : '';
            const sub = [n.group || 'default', n.model].filter(Boolean).join(' · ');
            return `<button type="button" class="ox-node-row${active}" onclick="OXI.selectNode(${this._js(n.full_name)})">
                <span class="ox-dot ${meta.cls}" title="${this._esc(n.status)}"></span>
                <span class="flex-grow-1 text-start overflow-hidden">
                    <span class="ox-node-name d-block text-truncate">${this._esc(n.name)}</span>
                    <span class="ox-node-sub d-block text-truncate">${this._esc(sub)}</span>
                </span>
                <span class="ox-node-time text-muted">${n.time ? this._esc(this._ago(n.time)) : ''}</span>
            </button>`;
        }).join('');

        footer.innerHTML = `Showing ${shown.length.toLocaleString()} of ${matched.length.toLocaleString()}` +
            (matched.length < this.nodes.length ? ` <span class="text-muted">(${this.nodes.length.toLocaleString()} total)</span>` : '') +
            (matched.length > shown.length
                ? ` <button class="btn btn-xs btn-outline-secondary ms-2" onclick="OXI.more()">Show more</button>`
                : '');
    },

    more() {
        this.visibleLimit += 120;
        this.renderNodes();
    },

    // ── Node detail ───────────────────────────────────────────────────────────

    async selectNode(fullName) {
        const node = this.nodes.find(n => n.full_name === fullName) ||
            { full_name: fullName, name: fullName, group: '', model: '', status: 'unknown', time: 0 };
        this.selected = node;
        this.versions = [];
        this.versionsLoaded = false;
        this.versionsLoading = false;
        this.configText = '';
        this.renderNodes();

        document.getElementById('ox-detail-empty').classList.add('d-none');
        document.getElementById('ox-detail-body').classList.remove('d-none');
        document.getElementById('ox-d-name').textContent = node.name;
        document.getElementById('ox-d-group').textContent = node.group || 'default';
        const modelEl = document.getElementById('ox-d-model');
        modelEl.textContent = node.model || '—';
        const badge = document.getElementById('ox-d-status');
        const sm = this.statusMeta(node.status);
        badge.className = 'badge fw-normal ' + sm.badge;
        badge.textContent = sm.label;
        document.getElementById('ox-d-time').textContent = node.time ? this._time(node.time) : 'never';
        document.getElementById('ox-config-meta').textContent = '';
        document.getElementById('ox-diff-meta').textContent = '';
        document.getElementById('ox-config-pre').textContent = '';
        document.getElementById('ox-diff-pre').textContent = '';
        document.getElementById('ox-version-select').innerHTML = '<option value="">Current configuration (latest)</option>';
        document.getElementById('ox-version-select').disabled = true;
        document.getElementById('ox-btn-versions').classList.remove('d-none');
        document.getElementById('ox-btn-versions').disabled = false;
        document.getElementById('ox-d-versions').textContent = '';
        document.getElementById('ox-d-versions').title = '';
        document.getElementById('ox-btn-copy').disabled = true;
        document.getElementById('ox-btn-download').disabled = true;

        this.setTab('config');
        this._detailLoading(true, 'Loading configuration…');

        const token = ++this._loadToken;
        try {
            const qs = `server_id=${this.serverId}&full_name=${encodeURIComponent(node.full_name)}`;
            const cfgData = await NCC.api(`/api/oxidized.php?action=config&${qs}`);
            if (token !== this._loadToken) return;
            this._applyConfig(cfgData);
            this._detailLoading(false);
        } catch (e) {
            if (token !== this._loadToken) return;
            this._detailLoading(false);
            document.getElementById('ox-config-meta').textContent = '';
            const pre = document.getElementById('ox-config-pre');
            pre.classList.remove('d-none');
            pre.textContent = 'Could not load this configuration: ' + e.message;
        }
    },

    async loadVersions() {
        if (!this.selected || this.versionsLoading) return false;
        const token = this._loadToken;
        this.versionsLoading = true;
        const btn = document.getElementById('ox-btn-versions');
        const count = document.getElementById('ox-d-versions');
        if (btn) btn.disabled = true;
        if (count) { count.textContent = 'Loading version history…'; count.title = ''; }
        try {
            const qs = `server_id=${this.serverId}&full_name=${encodeURIComponent(this.selected.full_name)}`;
            const d = await NCC.api(`/api/oxidized.php?action=node&${qs}`);
            if (token !== this._loadToken) return false;
            this.versions = d.versions || [];
            this.versionsLoaded = true;
            this._renderVersions(d.truncated, null);
            if (btn) btn.classList.add('d-none');
            return true;
        } catch (e) {
            if (token !== this._loadToken) return false;
            this.versions = [];
            this.versionsLoaded = false;
            this._renderVersions(false, e.message);
            return false;
        } finally {
            if (token === this._loadToken) {
                this.versionsLoading = false;
                if (btn) btn.disabled = false;
            }
        }
    },

    _renderVersions(truncated, error) {
        const sel = document.getElementById('ox-version-select');
        sel.innerHTML = '<option value="">Current configuration (latest)</option>' +
            this.versions.map(v => {
                const when = v.epoch ? new Date(v.epoch * 1000).toLocaleString() : 'unknown date';
                return `<option value="${this._esc(v.oid)}" data-epoch="${v.epoch || 0}" data-num="${v.num || 0}">v${v.num || '?'} — ${this._esc(when)}</option>`;
            }).join('');
        sel.disabled = !this.versions.length;
        sel.title = truncated ? 'Showing the latest 500 versions' : 'Select a historical version';
        const count = document.getElementById('ox-d-versions');
        if (count) {
            if (error) {
                count.textContent = 'Version history unavailable';
                count.title = error;
            } else {
                count.textContent = this.versions.length ? `${this.versions.length}${truncated ? '+' : ''} versions` : 'No version history';
                count.title = '';
            }
        }
    },

    async onVersionChange() {
        if (!this.selected) return;
        const sel = document.getElementById('ox-version-select');
        const oid = sel.value;
        this.setTab('config');
        this._detailLoading(true, oid ? 'Loading version…' : 'Loading current configuration…');
        const token = ++this._loadToken;
        try {
            let url = `/api/oxidized.php?action=config&server_id=${this.serverId}&full_name=${encodeURIComponent(this.selected.full_name)}`;
            if (oid) {
                const opt = sel.options[sel.selectedIndex];
                url += `&oid=${encodeURIComponent(oid)}&epoch=${encodeURIComponent(opt.dataset.epoch || '0')}&num=${encodeURIComponent(opt.dataset.num || '0')}`;
            }
            const d = await NCC.api(url);
            if (token !== this._loadToken) return;
            this._applyConfig(d);
            this._detailLoading(false);
        } catch (e) {
            if (token !== this._loadToken) return;
            this._detailLoading(false);
            document.getElementById('ox-config-meta').textContent = '';
            const pre = document.getElementById('ox-config-pre');
            pre.classList.remove('d-none');
            pre.textContent = 'Could not load this configuration: ' + e.message;
        }
    },

    _applyConfig(d) {
        this.configText = d.config || '';
        const pre = document.getElementById('ox-config-pre');
        pre.textContent = this.configText || '(empty configuration)';
        pre.classList.remove('d-none');
        pre.scrollTop = 0;

        const kb = ((d.bytes || 0) / 1024).toFixed(1);
        let meta;
        if (d.source === 'version') {
            const sel = document.getElementById('ox-version-select');
            const opt = sel.options[sel.selectedIndex];
            const num = opt ? opt.dataset.num : '';
            const when = d.time ? this._time(d.time) : '';
            meta = `Version ${num ? 'v' + num : ''} · ${when} · ${(d.lines || 0).toLocaleString()} lines · ${kb} KB`;
        } else {
            meta = `Current configuration · ${(d.lines || 0).toLocaleString()} lines · ${kb} KB`;
            if (this.versions.length) {
                meta += ` · latest backup ${this._time(this.versions[0].epoch)}`;
            }
        }
        document.getElementById('ox-config-meta').textContent = meta;
        document.getElementById('ox-btn-copy').disabled = !this.configText;
        document.getElementById('ox-btn-download').disabled = !this.configText;
    },

    _detailLoading(show, text) {
        const box = document.getElementById('ox-detail-loading');
        if (!box) return;
        box.classList.toggle('d-none', !show);
        if (show) box.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span>${this._esc(text || 'Loading…')}`;
        if (!show) return;
        document.getElementById('ox-config-pre').classList.add('d-none');
        document.getElementById('ox-diff-pre').classList.add('d-none');
    },

    setTab(tab) {
        const isConfig = tab === 'config';
        document.getElementById('ox-tab-config').classList.toggle('active', isConfig);
        document.getElementById('ox-tab-diff').classList.toggle('active', !isConfig);
        document.getElementById('ox-config-meta').classList.toggle('d-none', !isConfig);
        document.getElementById('ox-config-pre').classList.toggle('d-none', !isConfig);
        document.getElementById('ox-diff-meta').classList.toggle('d-none', isConfig);
        document.getElementById('ox-diff-pre').classList.toggle('d-none', isConfig);
    },

    async showDiff() {
        if (!this.selected) return;
        this.setTab('diff');
        const pre = document.getElementById('ox-diff-pre');
        const meta = document.getElementById('ox-diff-meta');
        if (!this.versionsLoaded) {
            meta.textContent = '';
            pre.textContent = 'Loading version history…';
            const ok = await this.loadVersions();
            if (!this.selected || !ok) {
                if (!this.selected) return;
                if (!this.versionsLoading && pre.textContent === 'Loading version history…') {
                    const err = document.getElementById('ox-d-versions')?.title || '';
                    pre.textContent = 'Version history is not available right now.' + (err ? ' ' + err : '');
                }
                return;
            }
            if (!this.versions.length) {
                pre.textContent = 'No version history is available for this device.';
                return;
            }
        }
        const sel = document.getElementById('ox-version-select');
        let oid = '', epoch = 0, num = 0, label = '';
        if (sel.value) {
            const opt = sel.options[sel.selectedIndex];
            oid = sel.value;
            epoch = parseInt(opt.dataset.epoch || '0', 10) || 0;
            num = parseInt(opt.dataset.num || '0', 10) || 0;
            label = `version v${num}`;
        } else if (this.versions.length) {
            const v = this.versions[0];
            oid = v.oid;
            epoch = v.epoch || 0;
            num = v.num || 0;
            label = `latest version v${v.num}`;
        } else {
            NCC.toast('No version history is available for this device.', 'info');
            return;
        }

        if (num <= 1) {
            meta.textContent = label;
            pre.textContent = 'This is the first recorded version. There is no earlier version to compare.';
            return;
        }

        meta.textContent = `Changes in ${label} compared with the previous version`;
        pre.textContent = 'Loading changes…';
        const token = ++this._loadToken;
        try {
            const url = `/api/oxidized.php?action=diff&server_id=${this.serverId}` +
                `&full_name=${encodeURIComponent(this.selected.full_name)}` +
                `&oid=${encodeURIComponent(oid)}&epoch=${epoch}&num=${num}`;
            const d = await NCC.api(url);
            if (token !== this._loadToken) return;
            pre.textContent = d.diff || 'No differences found.';
            pre.scrollTop = 0;
        } catch (e) {
            if (token !== this._loadToken) return;
            pre.textContent = 'Could not load changes: ' + e.message;
        }
    },

    copyConfig() {
        if (!this.configText) return;
        NCC.copyToClipboard(this.configText);
    },

    downloadConfig() {
        if (!this.configText) {
            NCC.toast('No configuration loaded.', 'info');
            return;
        }
        const sel = document.getElementById('ox-version-select');
        const isVersion = !!(sel && sel.value);
        const num = isVersion && sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].dataset.num : '';
        const base = (this.selected ? this.selected.full_name : 'config').replace(/[^A-Za-z0-9._-]+/g, '_');
        const filename = `${base}${isVersion && num ? '_v' + num : ''}.txt`;
        const blob = new Blob([this.configText], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    },

    // ── Server management (settings.manage) ──────────────────────────────────

    openServers() {
        this.renderServerList();
        this._serversModalOpen = true;
        this._modal('ox-servers-modal').show();
    },

    renderServerList() {
        const el = document.getElementById('ox-srv-list');
        if (!el) return;
        if (!this.servers.length) {
            el.innerHTML = '<div class="text-muted small text-center p-4">No Oxidized servers configured yet.</div>';
            return;
        }
        el.innerHTML = this.servers.map(s => `
            <div class="ox-srv-row">
                <div class="flex-grow-1 min-width-0">
                    <div class="fw-semibold small">
                        ${this._esc(s.label)}
                        ${s.enabled
                            ? '<span class="badge bg-success fw-normal ms-1" style="font-size:.66rem">Enabled</span>'
                            : '<span class="badge bg-secondary fw-normal ms-1" style="font-size:.66rem">Disabled</span>'}
                        ${s.auth_username
                            ? '<span class="badge bg-info text-dark fw-normal ms-1" style="font-size:.66rem"><i class="fa-solid fa-lock me-1"></i>Basic auth</span>'
                            : ''}
                    </div>
                    <div class="text-muted small text-break">${this._esc(s.base_url)}</div>
                </div>
                <div class="d-flex gap-1 flex-shrink-0">
                    <button class="btn btn-xs btn-outline-secondary" title="Edit" onclick="OXI.openServerForm(${s.id})"><i class="fa-solid fa-pen"></i></button>
                    <button class="btn btn-xs btn-outline-danger" title="Delete" onclick="OXI.deleteServer(${s.id})"><i class="fa-solid fa-trash"></i></button>
                </div>
            </div>`).join('');
    },

    openServerForm(id) {
        const s = id ? this.servers.find(x => x.id === id) : null;
        document.getElementById('ox-sf-title').textContent = s ? 'Edit Oxidized Server' : 'Add Oxidized Server';
        document.getElementById('ox-sf-id').value = s ? String(s.id) : '';
        document.getElementById('ox-sf-label').value = s ? s.label : '';
        document.getElementById('ox-sf-url').value = s ? s.base_url : '';
        document.getElementById('ox-sf-ssl').checked = s ? !!s.verify_ssl : true;
        document.getElementById('ox-sf-enabled').checked = s ? !!s.enabled : true;
        document.getElementById('ox-sf-user').value = s ? (s.auth_username || '') : '';
        document.getElementById('ox-sf-pass').value = '';
        document.getElementById('ox-sf-clear').checked = false;
        document.getElementById('ox-sf-clear-wrap').classList.toggle('d-none', !(s && (s.has_password || s.auth_username)));
        document.getElementById('ox-sf-pass-note').textContent = (s && s.has_password)
            ? 'A password is saved. Leave blank to keep it.'
            : 'Optional — only if the Oxidized web UI is behind Basic auth.';
        const res = document.getElementById('ox-sf-test-result');
        res.textContent = '';
        res.className = 'd-none small mt-2';

        const listModal = bootstrap.Modal.getInstance(document.getElementById('ox-servers-modal'));
        if (listModal) listModal.hide();
        this._modal('ox-server-form-modal').show();
    },

    async testServerForm() {
        const id = parseInt(document.getElementById('ox-sf-id').value || '0', 10);
        const clear = document.getElementById('ox-sf-clear').checked;
        const res = document.getElementById('ox-sf-test-result');
        const btn = document.getElementById('ox-sf-test-btn');
        const payload = {
            id: id || 0,
            base_url: document.getElementById('ox-sf-url').value.trim(),
            verify_ssl: document.getElementById('ox-sf-ssl').checked,
            auth_username: clear ? '' : document.getElementById('ox-sf-user').value.trim(),
            auth_password: clear ? '-' : document.getElementById('ox-sf-pass').value,
        };
        if (!payload.base_url) {
            NCC.toast('Server URL is required.', 'warn');
            return;
        }
        res.className = 'small mt-2';
        res.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Testing connection…';
        btn.disabled = true;
        try {
            const d = await NCC.api('/api/oxidized.php?action=test_server', 'POST', payload);
            res.className = 'small mt-2 text-success';
            res.innerHTML = `<i class="fa-solid fa-circle-check me-1"></i>${this._esc(d.message || 'Connected to Oxidized.')}`;
        } catch (e) {
            res.className = 'small mt-2 text-danger';
            res.innerHTML = `<i class="fa-solid fa-circle-xmark me-1"></i>${this._esc(e.message)}`;
        } finally {
            btn.disabled = false;
        }
    },

    async saveServer() {
        const id = parseInt(document.getElementById('ox-sf-id').value || '0', 10);
        const clear = document.getElementById('ox-sf-clear').checked;
        const payload = {
            label: document.getElementById('ox-sf-label').value.trim(),
            base_url: document.getElementById('ox-sf-url').value.trim(),
            verify_ssl: document.getElementById('ox-sf-ssl').checked,
            enabled: document.getElementById('ox-sf-enabled').checked,
            auth_username: clear ? '' : document.getElementById('ox-sf-user').value.trim(),
            auth_password: clear ? '-' : document.getElementById('ox-sf-pass').value,
        };
        if (!payload.label) { NCC.toast('Label is required.', 'warn'); return; }
        if (!payload.base_url) { NCC.toast('Server URL is required.', 'warn'); return; }
        if (id) payload.id = id;

        const btn = document.getElementById('ox-sf-save-btn');
        btn.disabled = true;
        try {
            await NCC.api('/api/oxidized.php?action=' + (id ? 'update_server' : 'add_server'), 'POST', payload);
            this._modal('ox-server-form-modal').hide();
            NCC.toast(id ? 'Oxidized server updated.' : 'Oxidized server added.', 'success');
            const detailOpen = !document.getElementById('ox-detail-body').classList.contains('d-none');
            await this.loadServers();
            if (this._serversModalOpen) {
                this.renderServerList();
                this._modal('ox-servers-modal').show();
            }
            if (!detailOpen) return;
        } catch (e) {
            NCC.toast(e.message, 'error');
        } finally {
            btn.disabled = false;
        }
    },

    async deleteServer(id) {
        const s = this.servers.find(x => x.id === id);
        if (!confirm(`Delete Oxidized server "${s ? s.label : id}"? This cannot be undone.`)) return;
        try {
            await NCC.api('/api/oxidized.php?action=delete_server', 'POST', { id });
            NCC.toast('Oxidized server deleted.', 'success');
            const wasCurrent = id === this.serverId;
            if (wasCurrent) {
                this.selected = null;
                document.getElementById('ox-detail-empty').classList.remove('d-none');
                document.getElementById('ox-detail-body').classList.add('d-none');
            }
            await this.loadServers();
            const listModal = bootstrap.Modal.getInstance(document.getElementById('ox-servers-modal'));
            if (!this.servers.length) {
                this._serversModalOpen = false;
                if (listModal) listModal.hide();
            } else if (this._serversModalOpen) {
                this.renderServerList();
                this._modal('ox-servers-modal').show();
            }
        } catch (e) {
            NCC.toast(e.message, 'error');
        }
    },

    // ── Display helpers ───────────────────────────────────────────────────────

    statusMeta(status) {
        const s = (status || '').toLowerCase();
        if (s === 'success') return { cls: 'ox-dot-ok', label: 'Backed up', badge: 'bg-success' };
        if (s === 'never') return { cls: 'ox-dot-idle', label: 'Never polled', badge: 'bg-secondary' };
        if (s === 'no_connection') return { cls: 'ox-dot-fail', label: 'No connection', badge: 'bg-danger' };
        if (s === 'auth_failed') return { cls: 'ox-dot-warn', label: 'Auth failed', badge: 'bg-warning text-dark' };
        if (s === 'no_login') return { cls: 'ox-dot-warn', label: 'No login', badge: 'bg-warning text-dark' };
        return { cls: 'ox-dot-warn', label: s ? s.replace(/_/g, ' ') : 'Unknown', badge: 'bg-warning text-dark' };
    },

    _setConn(ok, detail) {
        const badge = document.getElementById('ox-conn-badge');
        if (!badge) return;
        badge.className = 'badge fw-normal ' + (ok ? 'bg-success' : 'bg-danger');
        badge.innerHTML = `<span class="ox-dot ${ok ? 'ox-dot-on' : 'ox-dot-off'} me-1"></span>${this._esc(ok ? 'Connected' : 'Unreachable')}${detail ? ' · ' + this._esc(detail) : ''}`;
    },

    _showEmpty() {
        document.getElementById('ox-main').classList.add('d-none');
        document.getElementById('ox-empty').classList.remove('d-none');
        const badge = document.getElementById('ox-conn-badge');
        if (badge) {
            badge.className = 'badge fw-normal bg-secondary';
            badge.textContent = 'Not configured';
        }
    },

    _fatal(msg) {
        const alert = document.getElementById('ox-alert');
        alert.innerHTML = `<i class="fa-solid fa-triangle-exclamation me-2"></i>${this._esc(msg)}`;
        alert.classList.remove('d-none');
    },

    _ago(epoch) {
        if (!epoch) return '';
        const s = Math.max(0, Math.floor(Date.now() / 1000) - epoch);
        if (s < 60) return 'just now';
        if (s < 3600) return Math.floor(s / 60) + 'm ago';
        if (s < 86400) return Math.floor(s / 3600) + 'h ago';
        if (s < 86400 * 30) return Math.floor(s / 86400) + 'd ago';
        return new Date(epoch * 1000).toLocaleDateString();
    },

    _time(epoch) {
        return epoch ? new Date(epoch * 1000).toLocaleString() : '—';
    },

    _modal(id) {
        return bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
    },

    _esc(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    },

    _js(v) {
        return this._esc(JSON.stringify(String(v === null || v === undefined ? '' : v)));
    },
};

document.addEventListener('DOMContentLoaded', () => OXI.init());
