<?php
/**
 * n8n → Nodes sub-panel.
 * Expects $n8n_values (current env values) and $n8n_can_advanced (bool).
 */
$n8n_values = $n8n_values ?? [];
$n8n_can_advanced = $n8n_can_advanced ?? false;
$n8n_nodes_entry = n8n_catalog_entry('NODES_EXCLUDE');
$n8n_nodes_default = $n8n_nodes_entry['default'] ?? '[]';
?>
<div class="ncc-card mb-3" data-n8n-card="nodes">
    <div class="ncc-card-body">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-2 flex-wrap">
            <div>
                <h6 class="fw-semibold mb-0">Nodes</h6>
                <div class="text-muted small">Node types n8n is allowed to load. Blocked node types do not appear in the editor at all.</div>
            </div>
            <button class="btn btn-sm btn-primary" type="button" onclick="N8NADMIN.save('nodes')">
                <i class="fa-solid fa-floppy-disk me-1"></i>Review &amp; save
            </button>
        </div>
        <div class="alert alert-warning py-2 small mb-3">
            <i class="fa-solid fa-triangle-exclamation me-1"></i>
            Setting this list replaces n8n's built-in default. NCC re-checks the two default blocks
            (<code>executeCommand</code>, <code>localFileTrigger</code>) on the form, but if you untick and save they are allowed again.
            Community packages can add new node types outside this list.
        </div>
        <input type="hidden" id="n8n-nodes-default" value="<?= htmlspecialchars($n8n_nodes_default, ENT_QUOTES, 'UTF-8') ?>">
        <?= n8n_render_group('nodes', $n8n_values, $n8n_can_advanced) ?>
    </div>
</div>
