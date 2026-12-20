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

    copyOauth() {
        const url = document.getElementById('n8n-oauth-url').textContent.trim();
        if (!url || url === '—') return;
        NCC.copyToClipboard(url);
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
        const changes = [];
        for (const [key, value] of Object.entries(current)) {
            const old = Object.prototype.hasOwnProperty.call(this._initial, key)
                ? this._initial[key]
                : '';
            if (value !== old) {
                changes.push({ key, old, new: value });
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
        const settings = {};
        for (const c of this._pending) settings[c.key] = c.new;
        const btn = document.getElementById('n8n-review-apply');
        const old = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Applying…';
        }
        try {
            const res = await NCC.api('/api/n8n.php?action=save_settings', 'POST', { settings });
            if (res && res.ok === false) throw new Error(res.error || 'Could not save n8n settings.');
            const modalEl = document.getElementById('n8n-review-modal');
            if (modalEl && typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            }
            this._pending = null;
            NCC.toast('n8n settings saved. n8n restarted and is healthy.', 'success');
            await N8NCFG.load();
        } catch (e) {
            NCC.toast(e.message, 'error');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = old;
            }
        }
    },
};
