<?php
/**
 * n8n → Environment sub-panel: custom env keys and unmanaged read-only keys.
 * Expects $n8n_can_advanced (bool).
 */
$n8n_can_advanced = $n8n_can_advanced ?? false;
?>
<div class="ncc-card mb-3" data-n8n-card="environment">
    <div class="ncc-card-body">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-2 flex-wrap">
            <div>
                <h6 class="fw-semibold mb-0">Custom environment keys</h6>
                <div class="text-muted small">
                    Keys n8n reads that are not in the NCC catalog. Requires
                    <code>integrations.n8n.advanced</code> and a second-factor check.
                </div>
            </div>
        </div>
        <?php if (!$n8n_can_advanced): ?>
            <div class="alert alert-warning py-2 small mb-3">
                <i class="fa-solid fa-lock me-1"></i>
                Your account cannot change custom environment keys. Ask an administrator for the advanced n8n permission.
            </div>
        <?php else: ?>
            <div class="alert alert-warning py-2 small mb-3">
                <i class="fa-solid fa-triangle-exclamation me-1"></i>
                A custom key changes how n8n behaves at startup. Locked catalog keys,
                <code>PATH</code>, <code>N8N_CONFIG_FILES</code>, <code>NPM_CONFIG_*</code> and any <code>*_FILE</code>
                name are rejected by the root helper. <code>NODE_OPTIONS</code> is allowed and changes Node startup
                flags for the n8n process. <code>NODE_FUNCTION_ALLOW_BUILTIN</code> is allowed and sets which
                Node built-in modules (for example <code>net</code>) workflow code can import.
                n8n still enforces <code>N8N_BLOCK_ENV_ACCESS_IN_NODE=true</code>,
                so workflow nodes cannot read these values with <code>$env</code>.
            </div>
        <?php endif; ?>

        <div class="text-muted small mb-2" style="font-size:.74rem">
            Values for keys ending in <code>_PASS</code>, <code>_TOKEN</code>, <code>_KEY</code> or
            <code>_SECRET</code>, or rows marked Secret, are write-only and never shown again.
        </div>
        <div id="n8n-custom-list" class="mb-3">
            <div class="text-muted small">Loading…</div>
        </div>

        <?php if ($n8n_can_advanced): ?>
            <div class="row g-2 align-items-end" id="n8n-custom-add">
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="n8n-custom-key">Key</label>
                    <input type="text" id="n8n-custom-key" class="form-control form-control-sm font-monospace"
                           placeholder="N8N_FOO_BAR" autocomplete="off" spellcheck="false">
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="n8n-custom-value">Value (write-only)</label>
                    <input type="password" id="n8n-custom-value" class="form-control form-control-sm"
                           autocomplete="new-password">
                </div>
                <div class="col-md-2">
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" id="n8n-custom-secret">
                        <label class="form-check-label small" for="n8n-custom-secret">Secret</label>
                    </div>
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-sm btn-primary w-100" id="n8n-custom-add-btn"
                            onclick="N8NCFG.addCustomKey()">
                        <i class="fa-solid fa-plus me-1"></i>Save key
                    </button>
                </div>
            </div>
            <div id="n8n-custom-result" class="small mt-2"></div>
        <?php endif; ?>

        <hr class="my-3">
        <h6 class="fw-semibold mb-1">Unmanaged keys</h6>
        <p class="text-muted small mb-2" style="font-size:.74rem">
            Present in <code>/etc/n8n/n8n.env</code> but not in the catalog or NCC custom list.
            Shown read-only only if not covered above; NCC never rewrites or removes them.
        </p>
        <div id="n8n-unmanaged-list" class="small text-muted">Loading…</div>
    </div>
</div>
