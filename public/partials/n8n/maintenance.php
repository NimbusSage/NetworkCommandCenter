<?php
/**
 * n8n → Maintenance sub-panel: backups, updates/rollback/timer, log tail.
 * Expects $n8n_can_advanced (bool).
 */
$n8n_can_advanced = $n8n_can_advanced ?? false;
?>
<div id="n8n-maintenance-card" data-n8n-can-advanced="<?= $n8n_can_advanced ? '1' : '0' ?>">
    <?php if (!$n8n_can_advanced): ?>
        <div class="ncc-card mb-3">
            <div class="ncc-card-body">
                <h6 class="fw-semibold mb-2"><i class="fa-solid fa-screwdriver-wrench me-1"></i>Maintenance</h6>
                <div class="alert alert-secondary py-2 small mb-0">
                    <i class="fa-solid fa-lock me-1"></i>
                    Your account cannot manage backups, updates or service logs. Ask an administrator for the
                    <code>integrations.n8n.advanced</code> permission.
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="ncc-card mb-3">
            <div class="ncc-card-body">
                <div class="d-flex align-items-start justify-content-between gap-2 mb-2 flex-wrap">
                    <div>
                        <h6 class="fw-semibold mb-0"><i class="fa-solid fa-box-archive me-1"></i>Backups</h6>
                        <div class="text-muted small">
                            Archives the n8n data folder and <code>/etc/n8n/n8n.env</code> together.
                        </div>
                    </div>
                    <button class="btn btn-sm btn-primary" id="n8n-backup-create" onclick="N8NCFG.createBackup()">
                        <i class="fa-solid fa-plus me-1"></i>Create backup
                    </button>
                </div>
                <div class="alert alert-warning py-2 small">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                    A restore replaces both the n8n database <strong>and</strong> <code>/etc/n8n/n8n.env</code>
                    (including the encryption key). Restoring the database alone would break every stored credential.
                    n8n is stopped during backup and restore.
                </div>
                <div id="n8n-backup-result" class="small mb-2"></div>
                <div id="n8n-backup-list" class="small text-muted">Loading…</div>
            </div>
        </div>

        <div class="ncc-card mb-3">
            <div class="ncc-card-body">
                <h6 class="fw-semibold mb-2"><i class="fa-solid fa-arrows-rotate me-1"></i>Updates</h6>
                <div class="small mb-2">
                    Installed version: <strong id="n8n-maint-version">—</strong>
                    <span class="text-muted ms-3">Previous version: <code id="n8n-maint-prev">—</code></span>
                </div>
                <p class="text-muted small">
                    Updates run in the background with the existing update script: it takes a backup, installs the
                    exact version, health-checks it and rolls back automatically if n8n fails to start.
                </p>
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small mb-1" for="n8n-update-version">Target version</label>
                        <input type="text" id="n8n-update-version" class="form-control form-control-sm font-monospace"
                               placeholder="2.50.15" autocomplete="off" spellcheck="false">
                    </div>
                    <div class="col-md-8 d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-primary" id="n8n-update-start"
                                onclick="N8NCFG.startUpdate()">
                            <i class="fa-solid fa-cloud-arrow-down me-1"></i>Update n8n
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-warning" id="n8n-update-rollback"
                                onclick="N8NCFG.rollbackUpdate()">
                            <i class="fa-solid fa-rotate-left me-1"></i>Roll back to previous
                        </button>
                    </div>
                </div>
                <div id="n8n-update-result" class="small mt-2"></div>
                <div class="form-check form-switch mt-3">
                    <input class="form-check-input" type="checkbox" id="n8n-update-timer"
                           onchange="N8NCFG.setTimer(this.checked)">
                    <label class="form-check-label small" for="n8n-update-timer">
                        Weekly automatic n8n updates (<code>ncc-n8n-update.timer</code>)
                    </label>
                </div>
            </div>
        </div>

        <div class="ncc-card mb-3">
            <div class="ncc-card-body">
                <div class="d-flex align-items-start justify-content-between gap-2 mb-2 flex-wrap">
                    <div>
                        <h6 class="fw-semibold mb-0"><i class="fa-solid fa-terminal me-1"></i>Service logs</h6>
                        <div class="text-muted small">
                            Last lines from <code>journalctl -u ncc-n8n</code>. Logs can contain workflow data,
                            including payloads passed to nodes.
                        </div>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                    <div>
                        <label class="form-label small mb-1" for="n8n-log-lines">Lines</label>
                        <select id="n8n-log-lines" class="form-select form-select-sm" onchange="N8NCFG.loadLogs(false, true)">
                            <option value="100">100</option>
                            <option value="200" selected>200</option>
                            <option value="500">500</option>
                        </select>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="N8NCFG.loadLogs(false, true)">
                        <i class="fa-solid fa-rotate me-1"></i>Refresh logs
                    </button>
                    <div class="form-check form-switch ms-2">
                        <input class="form-check-input" type="checkbox" id="n8n-log-follow"
                               onchange="N8NCFG.toggleLogFollow(this.checked)">
                        <label class="form-check-label small" for="n8n-log-follow">Follow</label>
                    </div>
                </div>
                <pre id="n8n-log-view" class="bg-dark text-light p-2 rounded small mb-0"
                     style="max-height:420px;overflow:auto;white-space:pre-wrap;word-break:break-word;">Select refresh to load logs.</pre>
            </div>
        </div>
    <?php endif; ?>
</div>
