<?php
/**
 * n8n → Security sub-panel.
 * Expects $n8n_values (current env values) and $n8n_can_advanced (bool).
 */
$n8n_values = $n8n_values ?? [];
$n8n_can_advanced = $n8n_can_advanced ?? false;
?>
<div class="ncc-card mb-3" data-n8n-card="security">
    <div class="ncc-card-body">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-2 flex-wrap">
            <div>
                <h6 class="fw-semibold mb-0">Security</h6>
                <div class="text-muted small">
                    Access controls for n8n itself. Changing a <span class="badge bg-danger" style="font-size:.64rem">Dangerous</span>
                    flag requires the advanced n8n permission and a second-factor check.
                </div>
            </div>
            <button class="btn btn-sm btn-primary" type="button" onclick="N8NADMIN.save('security')">
                <i class="fa-solid fa-floppy-disk me-1"></i>Review &amp; save
            </button>
        </div>
        <div class="alert alert-warning py-2 small mb-3">
            <i class="fa-solid fa-shield-halved me-1"></i>
            Environment access in workflow nodes stays blocked (<code>N8N_BLOCK_ENV_ACCESS_IN_NODE=true</code>).
            Turning it off would let anyone who can edit a workflow read the encryption key and SMTP password.
        </div>
        <?= n8n_render_group('security', $n8n_values, $n8n_can_advanced) ?>
    </div>
</div>
