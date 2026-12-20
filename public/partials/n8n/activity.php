<?php
/**
 * n8n → Activity sub-panel: redacted change history with revert.
 * Expects $n8n_can_advanced (bool).
 */
$n8n_can_advanced = $n8n_can_advanced ?? false;
?>
<div class="ncc-card mb-3" id="n8n-activity-card" data-n8n-can-advanced="<?= $n8n_can_advanced ? '1' : '0' ?>">
    <div class="ncc-card-body">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-2 flex-wrap">
            <div>
                <h6 class="fw-semibold mb-0"><i class="fa-solid fa-clock-rotate-left me-1"></i>Change history</h6>
                <div class="text-muted small">
                    Every successful n8n configuration change made through NCC. Secret values are stored as
                    <code>***</code> and cannot be reverted automatically; re-enter them by hand.
                </div>
            </div>
            <button class="btn btn-sm btn-outline-secondary" type="button" onclick="N8NCFG.loadHistory()">
                <i class="fa-solid fa-rotate me-1"></i>Refresh
            </button>
        </div>

        <?php if (!$n8n_can_advanced): ?>
            <div class="alert alert-secondary py-2 small mb-0">
                <i class="fa-solid fa-lock me-1"></i>
                Your account cannot view or revert n8n change history. Ask an administrator for the
                <code>integrations.n8n.advanced</code> permission.
            </div>
        <?php else: ?>
            <div id="n8n-history-list" class="small text-muted">Loading…</div>
        <?php endif; ?>
    </div>
</div>
