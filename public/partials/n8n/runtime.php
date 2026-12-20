<?php
/**
 * n8n → Runtime sub-panel. Renders runtime, execution and observability settings.
 * Expects $n8n_values (current env values) and $n8n_can_advanced (bool).
 */
$n8n_values = $n8n_values ?? [];
$n8n_can_advanced = $n8n_can_advanced ?? false;
$n8n_group_meta = n8n_catalog_groups();
$n8n_runtime_groups = [
    'runtime' => 'How n8n runs: time zone, logging, payload limits and editor defaults.',
    'executions' => 'Retention and timeouts for workflow executions.',
    'observability' => 'Metrics endpoint and metric labels for monitoring.',
];
foreach ($n8n_runtime_groups as $n8n_group => $n8n_intro):
    $n8n_group_label = $n8n_group_meta[$n8n_group]['label'] ?? $n8n_group;
?>
<div class="ncc-card mb-3" data-n8n-card="<?= htmlspecialchars($n8n_group, ENT_QUOTES, 'UTF-8') ?>">
    <div class="ncc-card-body">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-2 flex-wrap">
            <div>
                <h6 class="fw-semibold mb-0"><?= htmlspecialchars($n8n_group_label, ENT_QUOTES, 'UTF-8') ?></h6>
                <div class="text-muted small"><?= htmlspecialchars($n8n_intro, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <button class="btn btn-sm btn-primary" type="button"
                    onclick="N8NADMIN.save('<?= htmlspecialchars($n8n_group, ENT_QUOTES, 'UTF-8') ?>')">
                <i class="fa-solid fa-floppy-disk me-1"></i>Review &amp; save
            </button>
        </div>
        <div class="row g-3">
            <?php $n8n_html = n8n_render_group($n8n_group, $n8n_values, $n8n_can_advanced); ?>
            <?php if ($n8n_html === ''): ?>
                <div class="col-12 text-muted small">No settings in this group.</div>
            <?php else: ?>
                <div class="col-12"><?= $n8n_html ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>
