<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_auth();
require_permission('tools.bgp');

$page_title = 'BGP Peer Collector';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <!-- Left Column: Configuration -->
    <div class="col-lg-6">

        <!-- Router List -->
        <div class="ncc-card">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-server"></i> BGP Route Reflectors</span>
                <button class="btn btn-sm btn-primary" onclick="BGP.showAddRouter()">
                    <i class="fa-solid fa-plus"></i> Add Router
                </button>
            </div>
            <div class="ncc-card-body p-0">
                <!-- Add Router Form (hidden by default) -->
                <div id="add-router-form" style="display:none;padding:1rem;border-bottom:1px solid var(--sidebar-border)">
                    <div class="row g-2">
                        <div class="col-sm-5">
                            <input type="text" class="form-control form-control-sm" id="router-name" placeholder="Router Name">
                        </div>
                        <div class="col-sm-5">
                            <input type="text" class="form-control form-control-sm" id="router-ip" placeholder="IP Address">
                        </div>
                        <div class="col-sm-2">
                            <button class="btn btn-sm btn-success w-100" onclick="BGP.addRouter()">
                                <i class="fa-solid fa-check"></i> Add
                            </button>
                        </div>
                    </div>
                </div>
                <table class="ncc-table" id="router-table">
                    <thead>
                        <tr>
                            <th style="width:50px">Active</th>
                            <th>Name</th>
                            <th>IP Address</th>
                            <th style="width:70px">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="router-list">
                        <tr><td colspan="5" class="text-center" style="color:#6c757d;padding:2rem">Loading...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- SSH Credentials -->
        <div class="ncc-card">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-key"></i> SSH Credentials <small style="color:#6c757d;font-weight:400">(tried in order)</small></span>
                <button class="btn btn-sm btn-primary" onclick="BGP.showAddPassword()">
                    <i class="fa-solid fa-plus"></i> Add Credential
                </button>
            </div>
            <div class="ncc-card-body p-0">
                <!-- Add Credential Form (hidden by default) -->
                <div id="add-password-form" style="display:none;padding:1rem;border-bottom:1px solid var(--sidebar-border)">
                    <div class="row g-2">
                        <div class="col-sm-3">
                            <input type="text" class="form-control form-control-sm" id="pw-label" placeholder="Label (optional)">
                        </div>
                        <div class="col-sm-3">
                            <input type="text" class="form-control form-control-sm" id="pw-user" placeholder="Username" value="admin">
                        </div>
                        <div class="col-sm-4">
                            <input type="password" class="form-control form-control-sm" id="pw-value" placeholder="Password">
                        </div>
                        <div class="col-sm-2">
                            <button class="btn btn-sm btn-success w-100" onclick="BGP.addPassword()">
                                <i class="fa-solid fa-check"></i> Add
                            </button>
                        </div>
                    </div>
                </div>
                <table class="ncc-table" id="password-table">
                    <thead>
                        <tr>
                            <th style="width:40px">#</th>
                            <th>Label</th>
                            <th>Username</th>
                            <th>Password</th>
                            <th style="width:70px">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="password-list">
                        <tr><td colspan="5" class="text-center" style="color:#6c757d;padding:2rem">Loading...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <!-- Peer Filters -->
        <div class="ncc-card">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-filter"></i> Peer Identity Filters</span>
                <button class="btn btn-sm btn-primary" onclick="BGP.showAddFilter()">
                    <i class="fa-solid fa-plus"></i> Add Filter
                </button>
            </div>
            <div class="ncc-card-body p-0">
                <!-- Add Filter Form (hidden by default) -->
                <div id="add-filter-form" style="display:none;padding:1rem;border-bottom:1px solid var(--sidebar-border)">
                    <div class="row g-2">
                        <div class="col-sm-4">
                            <input type="text" class="form-control form-control-sm" id="filter-label" placeholder="Label (e.g. Backhaul)">
                        </div>
                        <div class="col-sm-6">
                            <input type="text" class="form-control form-control-sm" id="filter-match" placeholder="Match string (e.g. backhaul)">
                        </div>
                        <div class="col-sm-2">
                            <button class="btn btn-sm btn-success w-100" onclick="BGP.addFilter()">
                                <i class="fa-solid fa-check"></i> Add
                            </button>
                        </div>
                    </div>
                    <div style="font-size:0.75rem;color:#6c757d;margin-top:0.4rem">
                        Case-insensitive match against the router's system identity name.
                    </div>
                </div>
                <table class="ncc-table">
                    <thead>
                        <tr>
                            <th>Label</th>
                            <th>Match String</th>
                            <th style="width:70px">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="filter-list">
                        <tr><td colspan="3" class="text-center" style="color:#6c757d;padding:2rem">Loading...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Right Column: Collection -->
    <div class="col-lg-6">

        <!-- Collect Button -->
        <div class="ncc-card">
            <div class="ncc-card-body text-center" style="padding:1.5rem">
                <button class="btn btn-lg btn-primary" id="collect-btn" onclick="BGP.collectPeers()" style="min-width:280px">
                    <i class="fa-solid fa-satellite-dish"></i> Collect Established Peers
                </button>
                <div style="font-size:0.8rem;color:#6c757d;margin-top:0.5rem">
                    SSHs into each enabled router and collects established BGP peer IPs
                </div>
            </div>
        </div>

        <!-- Collection Log -->
        <div class="ncc-card">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-terminal"></i> Collection Log</span>
                <button class="btn btn-sm btn-outline-secondary" onclick="document.getElementById('collection-log').innerHTML=''">
                    Clear
                </button>
            </div>
            <div class="ncc-card-body p-0">
                <div class="log-output" id="collection-log" style="border:none;border-radius:0;min-height:150px"></div>
            </div>
        </div>

        <!-- Results -->
        <div class="ncc-card">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-list"></i> Collected Peer IPs <span id="peer-count" class="badge bg-primary ms-2" style="display:none">0</span></span>
                <button class="btn btn-sm btn-outline-primary" onclick="BGP.copyResults()">
                    <i class="fa-solid fa-copy"></i> Copy All
                </button>
            </div>
            <div class="ncc-card-body">
                <textarea class="results-box" id="results-box" readonly placeholder="Collected BGP peer IPs will appear here..."></textarea>
            </div>
        </div>

        <!-- Identify & Filter -->
        <div class="ncc-card">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-filter"></i> Identify &amp; Filter Peers</span>
            </div>
            <div class="ncc-card-body">
                <p style="font-size:0.85rem;color:#8b949e;margin-bottom:0.85rem">
                    SSHs into each collected peer and reads
                    <code style="font-size:0.8rem;color:#58a6ff">:put [/system identity get name]</code>,
                    then filters by the selected match string.
                </p>
                <div class="d-flex align-items-center flex-wrap gap-3 mb-3">
                    <button class="btn btn-primary" id="identify-btn" onclick="BGP.identifyPeers()">
                        <i class="fa-solid fa-magnifying-glass"></i> Identify &amp; Filter
                    </button>
                    <div class="d-flex align-items-center gap-2">
                        <label for="identify-concurrency" style="font-size:0.8rem;color:#8b949e;white-space:nowrap;margin:0">
                            <i class="fa-solid fa-bolt" style="color:#ffc107"></i> Concurrency:
                        </label>
                        <input type="number" id="identify-concurrency" class="form-control form-control-sm"
                               style="width:70px" min="1" max="50" value="25"
                               title="Simultaneous SSH connections (1–50)">
                        <span style="font-size:0.75rem;color:#6c757d">hosts at a time</span>
                    </div>
                </div>
                <!-- Filter buttons — "All" is always present; configured filters appended by loadFilters() -->
                <div id="filter-buttons" class="d-flex flex-wrap gap-2">
                    <button class="btn btn-sm btn-primary" data-match="" onclick="BGP.applyFilter(this)">
                        All Identified
                    </button>
                    <button class="btn btn-sm btn-outline-warning" data-match="__failed__" onclick="BGP.applyFilter(this)">
                        <i class="fa-solid fa-triangle-exclamation"></i> Failed
                    </button>
                </div>
                <div id="filter-buttons-empty" style="font-size:0.8rem;color:#6c757d;margin-top:0.5rem;display:none">
                    No filters configured — add some in the left panel.
                </div>
            </div>
        </div>

        <!-- Recent Results History -->
        <div class="ncc-card">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-clock-rotate-left"></i> Recent Results</span>
                <button class="btn btn-sm btn-outline-danger" id="history-clear-btn" onclick="BGP.clearHistory()" style="display:none">
                    Clear All
                </button>
            </div>
            <div id="history-list">
                <div style="padding:1rem 0.85rem;color:#6c757d;font-size:0.85rem">
                    No saved results yet. Results are saved automatically after each identification run.
                </div>
            </div>
        </div>

        <!-- Identification Log (hidden until running) -->
        <div class="ncc-card" id="identify-log-card" style="display:none">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-terminal"></i> Identification Log</span>
                <button class="btn btn-sm btn-outline-secondary" onclick="document.getElementById('identify-log').innerHTML=''">
                    Clear
                </button>
            </div>
            <div class="ncc-card-body p-0">
                <div class="log-output" id="identify-log" style="border:none;border-radius:0;min-height:120px"></div>
            </div>
        </div>

        <!-- Filtered Results (hidden until results available) -->
        <div class="ncc-card" id="filtered-results-card" style="display:none">
            <div class="ncc-card-header">
                <span>
                    <i class="fa-solid fa-list-check"></i>
                    <span id="filtered-results-label">Filtered</span> IPs
                    <span id="filtered-count" class="badge bg-success ms-2" style="display:none">0</span>
                </span>
                <button class="btn btn-sm btn-outline-primary" onclick="BGP.copyFiltered()">
                    <i class="fa-solid fa-copy"></i> Copy All
                </button>
            </div>
            <div class="ncc-card-body">
                <textarea class="results-box" id="filtered-results-box" readonly placeholder="Filtered peer IPs will appear here..."></textarea>
            </div>
        </div>

    </div>
</div>

<script>
const BGP = {
    identities: [],   // Populated after a successful identify run; enables instant re-filtering
    failures:   [],   // IPs that could not be reached or authenticated during identification

    // ---- Router Management ----
    showAddRouter() {
        const form = document.getElementById('add-router-form');
        form.style.display = form.style.display === 'none' ? 'block' : 'none';
        if (form.style.display !== 'none') document.getElementById('router-name').focus();
    },

    async addRouter() {
        const name = document.getElementById('router-name').value.trim();
        const ip = document.getElementById('router-ip').value.trim();

        if (!name || !ip) return NCC.toast('Name and IP are required', 'error');

        try {
            await NCC.api('/api/bgp.php?action=add_router', 'POST', { name, ip_address: ip });
            document.getElementById('router-name').value = '';
            document.getElementById('router-ip').value = '';
            document.getElementById('add-router-form').style.display = 'none';
            NCC.toast('Router added', 'success');
            this.loadRouters();
        } catch (e) {
            NCC.toast(e.message, 'error');
        }
    },

    async toggleRouter(id, enabled) {
        try {
            await NCC.api('/api/bgp.php?action=toggle_router', 'POST', { id, enabled: enabled ? 1 : 0 });
        } catch (e) {
            NCC.toast(e.message, 'error');
            this.loadRouters();
        }
    },

    async deleteRouter(id) {
        if (!confirm('Remove this router?')) return;
        try {
            await NCC.api('/api/bgp.php?action=delete_router', 'POST', { id });
            NCC.toast('Router removed', 'success');
            this.loadRouters();
        } catch (e) {
            NCC.toast(e.message, 'error');
        }
    },

    async loadRouters() {
        try {
            const data = await NCC.api('/api/bgp.php?action=list_routers');
            const tbody = document.getElementById('router-list');
            if (data.routers.length === 0) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center" style="color:#6c757d;padding:2rem">No routers configured. Click "Add Router" to get started.</td></tr>';
                return;
            }
            tbody.innerHTML = data.routers.map(r => `
                <tr>
                    <td class="text-center">
                        <input type="checkbox" class="form-check-input cursor-pointer" ${r.enabled ? 'checked' : ''}
                               onchange="BGP.toggleRouter(${r.id}, this.checked)" title="Enable/Disable">
                    </td>
                    <td>${this.esc(r.name)}</td>
                    <td class="text-mono">${this.esc(r.ip_address)}</td>
                    <td>
                        <button class="btn btn-sm btn-outline-danger" onclick="BGP.deleteRouter(${r.id})" title="Remove">
                            <i class="fa-solid fa-trash-can"></i>
                        </button>
                    </td>
                </tr>
            `).join('');
        } catch (e) {
            NCC.toast('Failed to load routers: ' + e.message, 'error');
        }
    },

    // ---- Password Management ----
    showAddPassword() {
        const form = document.getElementById('add-password-form');
        form.style.display = form.style.display === 'none' ? 'block' : 'none';
        if (form.style.display !== 'none') document.getElementById('pw-value').focus();
    },

    async addPassword() {
        const label = document.getElementById('pw-label').value.trim();
        const ssh_user = document.getElementById('pw-user').value.trim() || 'admin';
        const password = document.getElementById('pw-value').value;

        if (!ssh_user) return NCC.toast('Username is required', 'error');
        if (password === null) return NCC.toast('Password field error', 'error');

        try {
            await NCC.api('/api/bgp.php?action=add_password', 'POST', { label, ssh_user, password });
            document.getElementById('pw-label').value = '';
            document.getElementById('pw-user').value = 'admin';
            document.getElementById('pw-value').value = '';
            document.getElementById('add-password-form').style.display = 'none';
            NCC.toast('Credential added', 'success');
            this.loadPasswords();
        } catch (e) {
            NCC.toast(e.message, 'error');
        }
    },

    async deletePassword(id) {
        if (!confirm('Remove this password?')) return;
        try {
            await NCC.api('/api/bgp.php?action=delete_password', 'POST', { id });
            NCC.toast('Password removed', 'success');
            this.loadPasswords();
        } catch (e) {
            NCC.toast(e.message, 'error');
        }
    },

    async loadPasswords() {
        try {
            const data = await NCC.api('/api/bgp.php?action=list_passwords');
            const tbody = document.getElementById('password-list');
            if (data.passwords.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center" style="color:#6c757d;padding:2rem">No credentials configured. Click "Add Credential" to get started.</td></tr>';
                return;
            }
            tbody.innerHTML = data.passwords.map((p, i) => `
                <tr>
                    <td style="color:#6c757d">${i + 1}</td>
                    <td>${this.esc(p.label || '—')}</td>
                    <td class="text-mono">${this.esc(p.ssh_user)}</td>
                    <td class="text-mono" style="color:#6c757d">${'*'.repeat(8)}</td>
                    <td>
                        <button class="btn btn-sm btn-outline-danger" onclick="BGP.deletePassword(${p.id})" title="Remove">
                            <i class="fa-solid fa-trash-can"></i>
                        </button>
                    </td>
                </tr>
            `).join('');
        } catch (e) {
            NCC.toast('Failed to load passwords: ' + e.message, 'error');
        }
    },

    // ---- Peer Collection ----
    async collectPeers() {
        const btn = document.getElementById('collect-btn');
        const log = document.getElementById('collection-log');
        const results = document.getElementById('results-box');
        const countBadge = document.getElementById('peer-count');

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Collecting...';
        log.innerHTML = '';
        results.value = '';
        countBadge.style.display = 'none';

        NCC.log('collection-log', 'Starting BGP peer collection...', 'info');

        try {
            const data = await NCC.api('/api/bgp.php?action=collect_peers', 'POST');

            // Process results
            const allPeers = [];
            for (const result of data.results) {
                if (result.status === 'success') {
                    NCC.log('collection-log', `${result.router_name} (${result.ip}): Found ${result.peers.length} established peers`, 'success');
                    allPeers.push(...result.peers);
                } else {
                    NCC.log('collection-log', `${result.router_name} (${result.ip}): ${result.message}`, 'error');
                }
            }

            // Deduplicate and sort IPs
            const uniquePeers = [...new Set(allPeers)].sort((a, b) => {
                const partsA = a.split('.').map(Number);
                const partsB = b.split('.').map(Number);
                for (let i = 0; i < 4; i++) {
                    if (partsA[i] !== partsB[i]) return partsA[i] - partsB[i];
                }
                return 0;
            });

            results.value = uniquePeers.join('\n');
            countBadge.textContent = uniquePeers.length;
            countBadge.style.display = 'inline';

            NCC.log('collection-log', `Done. ${uniquePeers.length} unique peers collected (${allPeers.length} total across ${data.results.length} routers).`, 'info');

        } catch (e) {
            NCC.log('collection-log', 'Error: ' + e.message, 'error');
            NCC.toast('Collection failed: ' + e.message, 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-satellite-dish"></i> Collect Established Peers';
        }
    },

    copyResults() {
        const text = document.getElementById('results-box').value;
        if (!text) return NCC.toast('No results to copy', 'warn');
        NCC.copyToClipboard(text);
    },

    // ---- Peer Filter Configuration ----

    showAddFilter() {
        const form = document.getElementById('add-filter-form');
        form.style.display = form.style.display === 'none' ? 'block' : 'none';
        if (form.style.display !== 'none') document.getElementById('filter-label').focus();
    },

    async addFilter() {
        const label = document.getElementById('filter-label').value.trim();
        const match = document.getElementById('filter-match').value.trim();

        if (!label) return NCC.toast('Label is required', 'error');
        if (!match) return NCC.toast('Match string is required', 'error');

        try {
            await NCC.api('/api/bgp.php?action=add_filter', 'POST', { label, match_string: match });
            document.getElementById('filter-label').value = '';
            document.getElementById('filter-match').value = '';
            document.getElementById('add-filter-form').style.display = 'none';
            NCC.toast('Filter added', 'success');
            this.loadFilters();
        } catch (e) {
            NCC.toast(e.message, 'error');
        }
    },

    async deleteFilter(id) {
        if (!confirm('Remove this filter?')) return;
        try {
            await NCC.api('/api/bgp.php?action=delete_filter', 'POST', { id });
            NCC.toast('Filter removed', 'success');
            this.loadFilters();
        } catch (e) {
            NCC.toast(e.message, 'error');
        }
    },

    async loadFilters() {
        try {
            const data = await NCC.api('/api/bgp.php?action=list_filters');

            // -- Config table (left column) --
            const tbody = document.getElementById('filter-list');
            if (data.filters.length === 0) {
                tbody.innerHTML = '<tr><td colspan="3" class="text-center" style="color:#6c757d;padding:2rem">No filters configured. Click "Add Filter" to get started.</td></tr>';
            } else {
                tbody.innerHTML = data.filters.map(f => `
                    <tr>
                        <td>${this.esc(f.label)}</td>
                        <td><code style="font-size:0.8rem;color:#58a6ff">${this.esc(f.match_string)}</code></td>
                        <td>
                            <button class="btn btn-sm btn-outline-danger" onclick="BGP.deleteFilter(${f.id})" title="Remove">
                                <i class="fa-solid fa-trash-can"></i>
                            </button>
                        </td>
                    </tr>
                `).join('');
            }

            // -- Filter buttons (right column) --
            // Keep the "All" button, rebuild the rest
            const container = document.getElementById('filter-buttons');
            const allBtn = container.querySelector('[data-match=""]');
            container.innerHTML = '';
            container.appendChild(allBtn);

            data.filters.forEach(f => {
                const btn = document.createElement('button');
                btn.className = 'btn btn-sm btn-outline-primary';
                btn.dataset.match = f.match_string;
                btn.title = `Match: "${f.match_string}"`;
                btn.textContent = f.label;
                btn.onclick = () => BGP.applyFilter(btn);
                container.appendChild(btn);
            });

            document.getElementById('filter-buttons-empty').style.display =
                data.filters.length === 0 ? '' : 'none';

            // If identities already loaded, re-apply the active filter
            if (this.identities.length) {
                const active = container.querySelector('.btn-primary');
                if (active) this.applyFilter(active);
            }
        } catch (e) {
            NCC.toast('Failed to load filters: ' + e.message, 'error');
        }
    },

    // ---- Peer Identification & Filtering ----

    async identifyPeers() {
        const rawIps = document.getElementById('results-box').value.trim();
        if (!rawIps) return NCC.toast('No peers collected yet. Run collection first.', 'warn');

        const ips = rawIps.split('\n').map(ip => ip.trim()).filter(ip => ip);
        if (!ips.length) return NCC.toast('No valid IPs in results box.', 'warn');

        // Read concurrency — clamp 1-50 and persist choice
        const concurrencyEl = document.getElementById('identify-concurrency');
        const concurrency   = Math.min(50, Math.max(1, parseInt(concurrencyEl.value) || 25));
        concurrencyEl.value = concurrency;
        try { localStorage.setItem('ncc_bgp_concurrency', concurrency); } catch (_) {}

        const btn          = document.getElementById('identify-btn');
        const logEl        = document.getElementById('identify-log');
        const logCard      = document.getElementById('identify-log-card');
        const filteredCard = document.getElementById('filtered-results-card');

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Connecting...';
        logEl.innerHTML = '';
        logCard.style.display = '';
        filteredCard.style.display = 'none';
        this.identities = [];
        this.failures   = [];

        try {
            // Step 1: POST IPs + concurrency into the session so the SSE endpoint can read them
            await NCC.api('/api/bgp.php?action=prepare_identify', 'POST', { ips, concurrency });

            // Step 2: Open SSE stream — results arrive as each parallel worker finishes
            await new Promise((resolve, reject) => {
                const source = new EventSource('/api/bgp_identify.php');
                let total     = ips.length;
                let completed = 0;

                source.onmessage = (e) => {
                    const data = JSON.parse(e.data);

                    if (data.type === 'start') {
                        total = data.total;
                        const conc = data.concurrency || concurrency;
                        btn.innerHTML = `<span class="spinner-border spinner-border-sm"></span> Identifying <span id="identify-progress">0</span>/${total}...`;
                        NCC.log('identify-log', `Identifying ${total} peers — ${conc} at a time...`, 'info');

                    } else if (data.type === 'result') {
                        completed++;
                        const prog = document.getElementById('identify-progress');
                        if (prog) prog.textContent = completed;

                        if (data.status === 'success') {
                            NCC.log('identify-log', `${data.ip}  →  ${data.identity}`, 'success');
                            this.identities.push({ ip: data.ip, identity: data.identity });
                        } else if (data.status === 'auth_failed') {
                            NCC.log('identify-log', `${data.ip}  →  auth failed`, 'warn');
                            this.failures.push({ ip: data.ip, reason: 'auth failed' });
                        } else {
                            NCC.log('identify-log', `${data.ip}  →  unreachable`, 'info');
                            this.failures.push({ ip: data.ip, reason: 'unreachable' });
                        }

                    } else if (data.type === 'error') {
                        NCC.log('identify-log', 'Error: ' + data.message, 'error');
                        source.close();
                        reject(new Error(data.message));

                    } else if (data.type === 'done') {
                        source.close();
                        resolve();
                    }
                };

                source.onerror = () => {
                    source.close();
                    reject(new Error('SSE stream disconnected unexpectedly.'));
                };
            });

            // Apply whichever filter button is currently active
            const activeBtn = document.querySelector('#filter-buttons .btn-primary') ||
                              document.querySelector('#filter-buttons [data-match=""]');
            this.applyFilter(activeBtn);

            const identified = this.identities.length;
            const failed = ips.length - identified;
            NCC.log('identify-log',
                `Done. ${identified} identified, ${failed} unreachable/failed. ` +
                `Click a filter button above to narrow the results.`, 'info');

            // Persist this run so it survives a page reload
            this.saveRun();

        } catch (e) {
            NCC.log('identify-log', 'Error: ' + e.message, 'error');
            NCC.toast('Identification failed: ' + e.message, 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-magnifying-glass"></i> Identify &amp; Filter';
        }
    },

    // applyFilter receives the clicked button element so we can update active state.
    // data-match="" means "show all", any other value is a case-insensitive substring match.
    applyFilter(btnEl) {
        if (!btnEl) return;

        // Update active button styling — warning button keeps its own colour scheme
        const isFailed = btnEl.dataset.match === '__failed__';
        document.querySelectorAll('#filter-buttons button').forEach(b => {
            const btnIsFailed = b.dataset.match === '__failed__';
            b.classList.remove('btn-primary', 'btn-warning', 'btn-outline-primary', 'btn-outline-warning');
            b.classList.add(btnIsFailed ? 'btn-outline-warning' : 'btn-outline-primary');
        });
        btnEl.classList.remove('btn-outline-primary', 'btn-outline-warning');
        btnEl.classList.add(isFailed ? 'btn-warning' : 'btn-primary');

        if (!this.identities.length && !this.failures.length) return;

        const match = (btnEl.dataset.match ?? '').toLowerCase();
        const label = btnEl.textContent.trim();

        let ips;
        if (isFailed) {
            ips = this.failures.map(f => f.ip);
        } else if (match === '') {
            ips = this.identities.map(r => r.ip);
        } else {
            ips = this.identities
                .filter(r => r.identity.toLowerCase().includes(match))
                .map(r => r.ip);
        }

        document.getElementById('filtered-results-card').style.display = '';
        document.getElementById('filtered-results-box').value = ips.join('\n');
        document.getElementById('filtered-results-label').textContent = label;

        const badge = document.getElementById('filtered-count');
        badge.textContent = ips.length;
        badge.className = `badge ms-2 ${isFailed ? 'bg-warning text-dark' : 'bg-success'}`;
        badge.style.display = 'inline';
    },

    copyFiltered() {
        const text = document.getElementById('filtered-results-box').value;
        if (!text) return NCC.toast('No filtered results to copy', 'warn');
        NCC.copyToClipboard(text);
    },

    esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    },

    // ---- Run History (localStorage) ----

    HISTORY_KEY: 'ncc_bgp_history',
    HISTORY_MAX: 10,

    saveRun() {
        let history = this.getHistory();
        history.unshift({ ts: Date.now(), identities: this.identities, failures: this.failures });
        if (history.length > this.HISTORY_MAX) history = history.slice(0, this.HISTORY_MAX);
        try {
            localStorage.setItem(this.HISTORY_KEY, JSON.stringify(history));
        } catch (e) {
            console.warn('Could not save run history:', e);
        }
        this.loadHistory();
    },

    getHistory() {
        try { return JSON.parse(localStorage.getItem(this.HISTORY_KEY) || '[]'); }
        catch { return []; }
    },

    loadHistory() {
        const history  = this.getHistory();
        const list     = document.getElementById('history-list');
        const clearBtn = document.getElementById('history-clear-btn');

        if (history.length === 0) {
            list.innerHTML = '<div style="padding:1rem 0.85rem;color:#6c757d;font-size:0.85rem">No saved results yet. Results are saved automatically after each identification run.</div>';
            clearBtn.style.display = 'none';
            return;
        }

        clearBtn.style.display = '';
        list.innerHTML = history.map((entry, i) => {
            const d     = new Date(entry.ts);
            const date  = d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
            const time  = d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
            const warn  = entry.failures.length > 0 ? '#ffc107' : '#6c757d';
            return `
                <div class="history-entry" onclick="BGP.restoreRun(${i})" title="Click to restore this run">
                    <div>
                        <div style="font-size:0.85rem;font-weight:600;color:#c9d1d9">${date} &nbsp;${time}</div>
                        <div style="font-size:0.75rem;margin-top:0.15rem">
                            <span style="color:#28a745">${entry.identities.length} identified</span>
                            &nbsp;&bull;&nbsp;
                            <span style="color:${warn}">${entry.failures.length} failed</span>
                        </div>
                    </div>
                    <i class="fa-solid fa-rotate-left history-restore-icon" style="color:#6c757d;font-size:0.85rem"></i>
                </div>`;
        }).join('');
    },

    restoreRun(index) {
        const entry = this.getHistory()[index];
        if (!entry) return;

        this.identities = entry.identities;
        this.failures   = entry.failures;

        // Show the log card and note the restore
        document.getElementById('identify-log-card').style.display = '';
        document.getElementById('identify-log').innerHTML = '';
        const d = new Date(entry.ts);
        NCC.log('identify-log',
            `Restored run from ${d.toLocaleString()} — ` +
            `${entry.identities.length} identified, ${entry.failures.length} failed.`, 'info');

        // Re-apply whichever filter is currently active
        const activeBtn = document.querySelector('#filter-buttons .btn-primary, #filter-buttons .btn-warning')
                       || document.querySelector('#filter-buttons [data-match=""]');
        this.applyFilter(activeBtn);

        NCC.toast(`Restored: ${entry.identities.length} peers identified`, 'success');
    },

    clearHistory() {
        if (!confirm('Clear all saved results?')) return;
        localStorage.removeItem(this.HISTORY_KEY);
        this.loadHistory();
        NCC.toast('History cleared', 'info');
    },

    init() {
        this.loadRouters();
        this.loadPasswords();
        this.loadFilters();
        this.loadHistory();

        // Restore persisted concurrency value
        try {
            const saved = localStorage.getItem('ncc_bgp_concurrency');
            if (saved) {
                const el = document.getElementById('identify-concurrency');
                if (el) el.value = Math.min(50, Math.max(1, parseInt(saved) || 25));
            }
        } catch (_) {}
    }
};

document.addEventListener('DOMContentLoaded', () => BGP.init());
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
