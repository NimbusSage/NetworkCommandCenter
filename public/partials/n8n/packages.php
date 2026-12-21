<?php
/**
 * n8n → Packages sub-panel: package settings and approved community nodes.
 * Expects $n8n_values (current env values) and $n8n_can_advanced (bool).
 */
$n8n_values = $n8n_values ?? [];
$n8n_can_advanced = $n8n_can_advanced ?? false;
$n8n_group_meta = n8n_catalog_groups();
$n8n_packages_label = $n8n_group_meta['packages']['label'] ?? 'Packages';
?>
<div class="ncc-card mb-3" data-n8n-card="packages" id="n8n-package-settings-card">
    <div class="ncc-card-body">
        <div class="d-flex align-items-center justify-content-between gap-2 mb-2 flex-wrap">
            <h6 class="fw-semibold mb-0"><?= htmlspecialchars($n8n_packages_label, ENT_QUOTES, 'UTF-8') ?></h6>
            <button class="btn btn-sm btn-primary" type="button" onclick="N8NADMIN.save('packages')">
                <i class="fa-solid fa-floppy-disk me-1"></i>Review &amp; save
            </button>
        </div>
        <div class="row g-3">
            <div class="col-12"><?= n8n_render_group('packages', $n8n_values, $n8n_can_advanced) ?></div>
        </div>
    </div>
</div>

<div class="ncc-card mb-3" id="n8n-packages-card" data-n8n-can-advanced="<?= $n8n_can_advanced ? '1' : '0' ?>">
    <div class="ncc-card-body">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-2 flex-wrap">
            <div>
                <h6 class="fw-semibold mb-0">Community node packages</h6>
                <div class="text-muted small">
                    NCC keeps the approved list in <code>N8N_COMMUNITY_PACKAGES</code> and lets n8n
                    install it as the <code>n8n</code> user. NCC never runs npm as root.
                </div>
            </div>
            <button class="btn btn-sm btn-outline-secondary" type="button" onclick="N8NCFG.loadPackages()">
                <i class="fa-solid fa-rotate me-1"></i>Refresh
            </button>
        </div>

        <div class="alert alert-warning py-2 small mb-3">
            <i class="fa-solid fa-triangle-exclamation me-1"></i>
            An approved community package runs arbitrary code inside the n8n process as the <code>n8n</code> user
            and can read every n8n credential and the encryption key. Pinning an exact version and reviewing
            install scripts reduces the risk; it does not contain a malicious package.
        </div>

        <?php if (!$n8n_can_advanced): ?>
            <div class="alert alert-secondary py-2 small mb-0">
                <i class="fa-solid fa-lock me-1"></i>
                Your account cannot manage community packages. Ask an administrator for the
                <code>integrations.n8n.advanced</code> permission.
            </div>
        <?php else: ?>
            <div id="n8n-packages-blockers" class="alert alert-danger py-2 small d-none"></div>

            <div class="row g-2 align-items-end mb-2">
                <div class="col-md-8">
                    <label class="form-label small mb-1" for="n8n-pkg-spec">Add package (exact name@version)</label>
                    <input type="text" id="n8n-pkg-spec" class="form-control form-control-sm font-monospace"
                           placeholder="n8n-nodes-example@1.2.3" autocomplete="off" spellcheck="false">
                    <div class="form-text text-muted" style="font-size:.72rem;">
                        Must be <code>n8n-nodes-*</code> or <code>@scope/n8n-nodes-*</code> with an exact semver.
                        Tags, ranges, URLs, <code>file:</code> and git refs are rejected.
                    </div>
                </div>
                <div class="col-md-4">
                    <button type="button" class="btn btn-sm btn-outline-primary w-100" id="n8n-pkg-inspect-btn"
                            onclick="N8NCFG.inspectPackage()">
                        <i class="fa-solid fa-magnifying-glass me-1"></i>Inspect package
                    </button>
                </div>
            </div>
            <div id="n8n-pkg-result" class="small mt-2"></div>
            <div id="n8n-pkg-review" class="border rounded p-3 mt-3 d-none"></div>

            <hr class="my-3">
            <h6 class="fw-semibold mb-2">Approved packages</h6>
            <div id="n8n-packages-list" class="small text-muted">Loading…</div>
        <?php endif; ?>
    </div>
</div>
