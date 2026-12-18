<?php
/**
 * Automations — embedded private n8n workspace.
 * Requires automations.view. Changing the URL needs automations.manage.
 *
 * n8n is served on the private NCC host at a separate port (for example
 * https://ncc.example.com:9443/). The public n8n hostname serves only webhooks,
 * forms and OAuth callbacks, so it is never linked from this page.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/n8n_helpers.php';
require_auth();
require_permission('automations.view');

$embedUrl = n8n_embed_url_for_request((string)setting_get('automations_embed_url', ''));
$embedEnabled = setting_get('automations_embed', '1') === '1';
$canManage = user_can('automations.manage');
$internal = (string)(get_config()['n8n_internal_url'] ?? 'http://127.0.0.1:5678');

$page_title = 'Automations';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.auto-shell {
    display: flex;
    flex-direction: column;
    height: calc(100vh - 130px);
    min-height: 560px;
    border: 1px solid #2d3139;
    border-radius: 10px;
    overflow: hidden;
    background: #0d1117;
}
.auto-bar {
    display: flex; align-items: center; gap: .6rem; flex-wrap: wrap;
    padding: .55rem .75rem; background: #151820; border-bottom: 1px solid #2d3139;
}
.auto-frame { flex: 1; width: 100%; border: 0; background: #fff; }
.auto-empty { padding: 3rem 1.5rem; text-align: center; }
.auto-step { display: flex; gap: .75rem; text-align: left; max-width: 620px; margin: .75rem auto; }
.auto-step .num {
    flex: 0 0 26px; height: 26px; border-radius: 50%; background: var(--accent-dim);
    color: #7cb3ff; font-weight: 700; font-size: .78rem; display: flex; align-items: center; justify-content: center;
}
.health-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; margin-right: .35rem; }
.health-up { background: #2ea043; box-shadow: 0 0 0 3px rgba(46,160,67,.18); }
.health-down { background: #f85149; box-shadow: 0 0 0 3px rgba(248,81,73,.18); }
</style>

<div class="content-wrapper">
    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0 fw-bold"><i class="fa-solid fa-robot me-2 text-primary"></i>Automations</h4>
            <div class="text-muted small mt-1">Run and manage workflows with the built-in n8n workspace — private to your network</div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span id="auto-health" class="badge bg-secondary"><span class="health-dot health-down" id="auto-health-dot"></span><span id="auto-health-text">Checking…</span></span>
            <?php if ($canManage): ?>
                <button class="btn btn-sm btn-outline-secondary" onclick="AUTO.openSettings()">
                    <i class="fa-solid fa-gear me-1"></i>Settings
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($embedUrl === ''): ?>
        <div class="ncc-card">
            <div class="ncc-card-body auto-empty">
                <i class="fa-solid fa-robot fa-2x mb-3" style="color:#6c757d"></i>
                <h5 class="fw-semibold">Connect your n8n workspace</h5>
                <p class="text-muted small mb-3">n8n is installed with NCC's installer on this server. It runs the editor on a private port on this host.</p>
                <div class="auto-step"><span class="num">1</span><div><div class="fw-semibold small">Run the NCC installer with n8n enabled</div><div class="text-muted" style="font-size:.8rem">It installs Node.js and n8n natively under a dedicated <code>n8n</code> user, publishes the editor on a private port of this host, and puts public webhooks on your n8n domain.</div></div></div>
                <div class="auto-step"><span class="num">2</span><div><div class="fw-semibold small">Add the private editor URL here</div><div class="text-muted" style="font-size:.8rem"><?= $canManage ? 'Click Settings and enter the private editor origin, for example <code>https://ncc.example.com:9443</code>.' : 'Ask an administrator to set the private n8n editor URL in Automation settings.' ?></div></div></div>
                <div class="auto-step"><span class="num">3</span><div><div class="fw-semibold small">Sign in to n8n</div><div class="text-muted" style="font-size:.8rem">Create the n8n owner account on first visit. Use two-factor authentication if your n8n version offers it.</div></div></div>
                <?php if ($canManage): ?>
                    <button class="btn btn-sm btn-primary mt-3" onclick="AUTO.openSettings()"><i class="fa-solid fa-gear me-1"></i>Open settings</button>
                <?php endif; ?>
            </div>
        </div>
    <?php elseif ($embedEnabled): ?>
        <div class="auto-shell">
            <div class="auto-bar">
                <button class="btn btn-sm btn-outline-secondary" onclick="AUTO.reload()"><i class="fa-solid fa-rotate me-1"></i>Reload</button>
                <span class="text-muted" style="font-size:.75rem"><i class="fa-solid fa-lock me-1"></i>Private editor — available on your private network only.</span>
            </div>
            <iframe id="auto-frame" class="auto-frame" src="<?= htmlspecialchars($embedUrl) ?>/" title="n8n Automations"
                    referrerpolicy="no-referrer" allow="clipboard-read; clipboard-write; fullscreen"></iframe>
        </div>
    <?php else: ?>
        <div class="ncc-card">
            <div class="ncc-card-body text-center py-5">
                <i class="fa-solid fa-robot fa-2x mb-3" style="color:#6c757d"></i>
                <h5 class="fw-semibold">Automations embedding is off</h5>
                <p class="text-muted small">Turn on embedding in Automation settings to show the private n8n editor here.</p>
                <?php if ($canManage): ?>
                    <button class="btn btn-primary" onclick="AUTO.openSettings()"><i class="fa-solid fa-gear me-1"></i>Open settings</button>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="auto-settings-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
      <div class="modal-header" style="border-bottom:1px solid #2d3139">
        <h6 class="modal-title"><i class="fa-solid fa-gear me-2"></i>Automation settings</h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="auto-settings-alert" class="alert alert-danger py-2 d-none" style="font-size:.82rem"></div>
        <div class="mb-3">
          <label class="form-label small" for="auto-embed-url">Private n8n editor URL</label>
          <input type="url" id="auto-embed-url" class="form-control form-control-sm" placeholder="https://ncc.example.com:9443" value="<?= htmlspecialchars($embedUrl) ?>">
          <div class="form-text" style="font-size:.74rem">The private editor origin on this server (same host as NCC, editor port, usually <code>:9443</code>). Leave blank to disconnect the Automations tab. Public webhooks stay on the n8n domain.</div>
        </div>
        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" id="auto-embed" <?= $embedEnabled ? 'checked' : '' ?>>
          <label class="form-check-label small" for="auto-embed">Show the n8n editor inside the Automations tab</label>
        </div>
        <div class="small text-muted">Local service check: <code><?= htmlspecialchars($internal) ?></code></div>
      </div>
      <div class="modal-footer" style="border-top:1px solid #2d3139">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-sm btn-primary" onclick="AUTO.saveSettings()">Save</button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
const AUTO = {
    csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',
    reload() { const f = document.getElementById('auto-frame'); if (f) f.src = f.src; },
    openSettings() {
        document.getElementById('auto-settings-alert').classList.add('d-none');
        new bootstrap.Modal('#auto-settings-modal').show();
    },
    async saveSettings() {
        const alert = document.getElementById('auto-settings-alert');
        const show = (msg) => { alert.textContent = msg; alert.classList.remove('d-none'); };
        const url = document.getElementById('auto-embed-url').value.trim();
        const embed = document.getElementById('auto-embed').checked;
        try {
            const r = await fetch('/api/automations.php?action=save_settings', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrf },
                body: JSON.stringify({ embed_url: url, embed }),
            });
            const d = await r.json();
            if (!r.ok || d.error) { show(d.error || 'Save failed.'); return; }
            location.reload();
        } catch (e) { show(e.message); }
    },
    async refreshHealth() {
        try {
            const r = await fetch('/api/automations.php?action=get_settings');
            const d = await r.json();
            const ok = d.health && d.health.reachable;
            document.getElementById('auto-health')?.classList.remove('bg-secondary');
            const badge = document.getElementById('auto-health');
            const dot = document.getElementById('auto-health-dot');
            const txt = document.getElementById('auto-health-text');
            if (badge) {
                badge.classList.remove('bg-success', 'bg-danger');
                badge.classList.add(ok ? 'bg-success' : 'bg-danger');
            }
            if (dot) { dot.classList.remove('health-up', 'health-down'); dot.classList.add(ok ? 'health-up' : 'health-down'); }
            if (txt) txt.textContent = ok ? 'n8n service up' : 'n8n service unreachable';
        } catch (e) { /* leave default */ }
    },
};
document.addEventListener('DOMContentLoaded', () => AUTO.refreshHealth());
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
