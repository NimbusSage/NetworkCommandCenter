<?php
/**
 * Alert Scheduler — multi-service alert scheduling UI
 *
 * Supported services:
 *   • Google Chat / Spaces (webhook)
 *   • Email (SMTP)
 *
 * Timestamps: all times shown in browser's local timezone.
 *             DB stores UTC; JS converts on save/load.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_auth();
require_permission('tools.alerts');

$page_title     = 'Alert Scheduler';
$php_cli        = trim(shell_exec('which php 2>/dev/null') ?: '/usr/bin/php');
$dispatch_path  = realpath(__DIR__ . '/api/alert_dispatch.php') ?: '/var/www/ncc/public/api/alert_dispatch.php';
$cron_cmd       = "* * * * * www-data {$php_cli} {$dispatch_path}";
$cron_file      = '/etc/cron.d/ncc-alerts';
$cron_installed = file_exists($cron_file);

require_once __DIR__ . '/../includes/header.php';
?>

<!-- ═══════════════════════════════════════════════════════════════════════════
     ROW 1 — Service Config (left) + Scheduled Alerts (right)
═══════════════════════════════════════════════════════════════════════════ -->
<div class="row g-3 mb-3">

    <!-- ── Service Configuration Card ──────────────────────────────────────── -->
    <div class="col-md-5">
        <div class="ncc-card h-100">
            <div class="ncc-card-header">
                <span id="svc-card-title"><i class="fa-brands fa-google me-1"></i>Google Chat Webhooks</span>
                <div class="d-flex gap-1">
                    <button class="btn btn-sm btn-success d-none" id="btn-add-webhook"
                            onclick="AS.openWebhookModal()" title="Add webhook">
                        <i class="fa-solid fa-plus"></i>
                    </button>
                    <button class="btn btn-sm btn-success d-none" id="btn-add-smtp"
                            onclick="AS.openSmtpModal()" title="Add SMTP sender">
                        <i class="fa-solid fa-plus"></i>
                    </button>
                </div>
            </div>
            <div class="ncc-card-body">
                <!-- Service selector tabs -->
                <ul class="nav nav-tabs nav-fill mb-3" id="as-service-tabs">
                    <li class="nav-item">
                        <a class="nav-link active" href="#" data-service="google_chat"
                           onclick="AS.switchService('google_chat'); return false;">
                            <i class="fa-brands fa-google me-1"></i>Google Chat
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#" data-service="email"
                           onclick="AS.switchService('email'); return false;">
                            <i class="fa-solid fa-envelope me-1"></i>Email (SMTP)
                        </a>
                    </li>
                </ul>
                <!-- Google Chat webhooks panel -->
                <div id="panel-google_chat">
                    <p class="text-muted small mb-2">
                        Configure incoming webhook URLs from
                        <strong>Google Chat → Space settings → Apps &amp; integrations → Webhooks</strong>.
                    </p>
                    <div id="as-webhooks-list"><p class="text-muted small">Loading…</p></div>
                </div>
                <!-- Email SMTP panel -->
                <div id="panel-email" class="d-none">
                    <p class="text-muted small mb-2">
                        Configure SMTP senders to send alerts via email.
                        Each sender has its own credentials and from-address.
                    </p>
                    <div id="as-smtp-list"><p class="text-muted small">Loading…</p></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Scheduled Alerts Card ─────────────────────────────────────────────── -->
    <div class="col-md-7">
        <div class="ncc-card h-100">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-bell me-2"></i>Scheduled Alerts</span>
                <button class="btn btn-sm btn-success" onclick="AS.openAlertModal()" title="Schedule alert">
                    <i class="fa-solid fa-plus"></i>
                </button>
            </div>
            <div class="ncc-card-body">
                <!-- Filters -->
                <div class="d-flex gap-1 flex-wrap mb-2" id="as-filter-btns">
                    <button class="btn btn-sm btn-primary active" data-filter="all" onclick="AS.applyFilter('all')">All</button>
                    <button class="btn btn-sm btn-outline-primary" data-filter="active" onclick="AS.applyFilter('active')">Active</button>
                    <button class="btn btn-sm btn-outline-success" data-filter="sent" onclick="AS.applyFilter('sent')">Sent</button>
                    <button class="btn btn-sm btn-outline-danger" data-filter="failed" onclick="AS.applyFilter('failed')">Failed</button>
                    <button class="btn btn-sm btn-outline-secondary" data-filter="paused" onclick="AS.applyFilter('paused')">Paused</button>
                    <span class="ms-auto">
                        <button class="btn btn-sm btn-outline-secondary" data-svc="all" onclick="AS.applySvcFilter('all')" title="All services">All</button>
                        <button class="btn btn-sm btn-outline-secondary" data-svc="google_chat" onclick="AS.applySvcFilter('google_chat')" title="Google Chat">
                            <i class="fa-brands fa-google"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-secondary" data-svc="email" onclick="AS.applySvcFilter('email')" title="Email">
                            <i class="fa-solid fa-envelope"></i>
                        </button>
                    </span>
                </div>
                <div style="overflow-x:auto">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Title / Message</th>
                                <th>Via</th>
                                <th>Scheduled</th>
                                <th>Rec.</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="as-alerts-body">
                            <tr><td colspan="6" class="text-muted small">Loading…</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     ROW 2 — Alert Templates
═══════════════════════════════════════════════════════════════════════════ -->
<div class="row g-3 mb-3">
    <div class="col-12">
        <div class="ncc-card">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-file-lines me-2"></i>Alert Templates</span>
                <button class="btn btn-sm btn-success" onclick="AS.openTemplateModal()" title="Save new template">
                    <i class="fa-solid fa-plus"></i>
                </button>
            </div>
            <div class="ncc-card-body">
                <p class="text-muted small mb-2">Save reusable message templates. Click <strong>Load</strong> in any template to pre-fill the alert compose form.</p>
                <div id="as-templates-list"><p class="text-muted small">Loading…</p></div>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     ROW 3 — Cron Setup
═══════════════════════════════════════════════════════════════════════════ -->
<div class="row g-3 mb-3">
    <div class="col-12">
        <div class="ncc-card">
            <div class="ncc-card-header">
                <span><i class="fa-solid fa-clock me-2"></i>Cron Setup</span>
                <button class="btn btn-sm btn-outline-primary" onclick="AS.dispatchNow()" id="as-dispatch-btn">
                    <i class="fa-solid fa-bolt me-1"></i>Dispatch Now
                </button>
            </div>
            <div class="ncc-card-body">
                <?php if ($cron_installed): ?>
                    <div class="alert alert-success mb-2 py-2">
                        <i class="fa-solid fa-circle-check me-1"></i>
                        Cron job active at <code><?= htmlspecialchars($cron_file) ?></code> — alerts fire automatically every minute.
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning mb-2 py-2">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>
                        Cron job not detected — alerts only fire when you click <strong>Dispatch Now</strong>.
                        Run <strong>install.sh</strong> to set it up, or add manually:
                    </div>
                <?php endif; ?>
                <div class="d-flex align-items-center gap-2">
                    <code class="flex-grow-1 bg-body-secondary rounded px-2 py-1 small user-select-all"
                          id="as-cron-cmd"><?= htmlspecialchars($cron_cmd) ?></code>
                    <button class="btn btn-sm btn-outline-secondary flex-shrink-0" onclick="AS.copyCronCmd()" title="Copy">
                        <i class="fa-solid fa-copy"></i>
                    </button>
                </div>
                <div id="as-dispatch-result" class="mt-2"></div>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     Toast
═══════════════════════════════════════════════════════════════════════════ -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:9999">
    <div id="as-toast" class="toast align-items-center border-0" role="alert" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body" id="as-toast-body"></div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     Webhook Modal
═══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="webhookModal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title" id="webhookModalLabel">Add Webhook</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="wh-id">
            <div class="mb-3">
                <label class="form-label">Label</label>
                <input type="text" id="wh-label" class="form-control" placeholder="e.g. Ops Alerts">
            </div>
            <div class="mb-3">
                <label class="form-label">Webhook URL</label>
                <input type="url" id="wh-url" class="form-control"
                       placeholder="https://chat.googleapis.com/v1/spaces/…/messages?key=…">
                <div class="form-text">Google Chat → Space settings → Apps &amp; integrations → Webhooks</div>
            </div>
            <div id="wh-error" class="alert alert-danger d-none py-2 small"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button class="btn btn-primary" onclick="AS.saveWebhook()">Save</button>
        </div>
    </div></div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     SMTP Sender Modal
═══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="smtpModal" tabindex="-1">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title" id="smtpModalLabel">Add SMTP Sender</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="sm-id">
            <div class="row g-2 mb-3">
                <div class="col-12">
                    <label class="form-label">Label</label>
                    <input type="text" id="sm-label" class="form-control" placeholder="e.g. Gmail Alerts">
                </div>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label class="form-label">SMTP Host</label>
                    <input type="text" id="sm-host" class="form-control" placeholder="smtp.gmail.com">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Port</label>
                    <input type="number" id="sm-port" class="form-control" value="587">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Encryption</label>
                    <select id="sm-enc" class="form-select">
                        <option value="starttls">STARTTLS (587)</option>
                        <option value="ssl">SSL/TLS (465)</option>
                        <option value="none">None (25)</option>
                    </select>
                </div>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label class="form-label">Username</label>
                    <input type="text" id="sm-user" class="form-control" placeholder="you@gmail.com">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Password <span id="sm-pass-hint" class="text-muted">(leave blank to keep existing)</span></label>
                    <input type="password" id="sm-pass" class="form-control" autocomplete="new-password">
                </div>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label class="form-label">From Email</label>
                    <input type="email" id="sm-from" class="form-control" placeholder="alerts@example.com">
                </div>
                <div class="col-md-6">
                    <label class="form-label">From Name <span class="text-muted">(optional)</span></label>
                    <input type="text" id="sm-fname" class="form-control" placeholder="NCC Alerts">
                </div>
            </div>
            <!-- Test send -->
            <div class="border-top pt-3 mt-1 d-none" id="sm-test-row">
                <label class="form-label small">Send test email to:</label>
                <div class="d-flex gap-2">
                    <input type="email" id="sm-test-to" class="form-control form-control-sm" placeholder="test@example.com">
                    <button class="btn btn-sm btn-outline-info flex-shrink-0" onclick="AS.testSmtp()">
                        <i class="fa-solid fa-paper-plane me-1"></i>Test
                    </button>
                </div>
                <div id="sm-test-result" class="mt-1 small"></div>
            </div>
            <div id="sm-error" class="alert alert-danger d-none py-2 small mt-2"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button class="btn btn-primary" id="sm-save-btn" onclick="AS.saveSmtp()">Save</button>
        </div>
    </div></div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     SMTP Quick Test Modal
═══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="smtpTestModal" tabindex="-1">
    <div class="modal-dialog modal-sm"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="fa-solid fa-paper-plane me-1"></i>Send Test Email</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="smtp-test-id">
            <label class="form-label">Send test email to:</label>
            <input type="email" id="smtp-test-to" class="form-control" placeholder="test@example.com">
            <div id="smtp-test-result" class="mt-2 small"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            <button class="btn btn-info btn-sm" onclick="AS.sendTestFromList()">
                <i class="fa-solid fa-paper-plane me-1"></i>Send Test
            </button>
        </div>
    </div></div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     Template Modal
═══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="templateModal" tabindex="-1">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title" id="templateModalLabel">Save Template</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="tpl-id">
            <div class="mb-3">
                <label class="form-label">Template Name <span class="text-danger">*</span></label>
                <input type="text" id="tpl-name" class="form-control" placeholder="e.g. Weekly Status Alert">
            </div>
            <div class="mb-3">
                <label class="form-label">Title <span class="text-muted">(optional)</span></label>
                <input type="text" id="tpl-title" class="form-control" placeholder="Card / email subject">
            </div>
            <div class="mb-3">
                <label class="form-label">Message <span class="text-danger">*</span></label>
                <?= renderEditorToolbar('tpl') ?>
                <textarea id="tpl-message" class="form-control font-monospace" rows="5"
                          oninput="AS.updatePreview('tpl')"></textarea>
                <div class="mt-2 p-2 border rounded small" id="tpl-preview"
                     style="min-height:2.5em;max-height:160px;overflow-y:auto;background:var(--card-bg)">
                    <span class="text-muted fst-italic">Preview…</span>
                </div>
            </div>
            <div id="tpl-error" class="alert alert-danger d-none py-2 small"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button class="btn btn-primary" onclick="AS.saveTemplate()">Save Template</button>
        </div>
    </div></div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     Alert Compose Modal
═══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="alertModal" tabindex="-1">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title" id="alertModalLabel">Schedule Alert</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="al-id">

            <!-- Service type selector -->
            <div class="mb-3">
                <label class="form-label">Alert Service</label>
                <div class="btn-group w-100">
                    <input type="radio" class="btn-check" name="al-svc" id="al-svc-gc" value="google_chat" checked>
                    <label class="btn btn-outline-secondary" for="al-svc-gc">
                        <i class="fa-brands fa-google me-1"></i>Google Chat
                    </label>
                    <input type="radio" class="btn-check" name="al-svc" id="al-svc-em" value="email">
                    <label class="btn btn-outline-secondary" for="al-svc-em">
                        <i class="fa-solid fa-envelope me-1"></i>Email (SMTP)
                    </label>
                </div>
            </div>

            <!-- Google Chat: webhook checkboxes -->
            <div id="al-gc-section">
                <div class="mb-3">
                    <label class="form-label">Webhooks <span class="text-danger">*</span>
                        <span class="text-muted small">(select one or more channels to notify)</span>
                    </label>
                    <div id="al-webhook-checks" class="border rounded p-2" style="max-height:120px;overflow-y:auto">
                        <span class="text-muted small">Loading webhooks…</span>
                    </div>
                </div>
            </div>

            <!-- Email: SMTP sender + recipients -->
            <div id="al-email-section" class="d-none">
                <div class="row g-2 mb-3">
                    <div class="col-md-5">
                        <label class="form-label">SMTP Sender <span class="text-danger">*</span></label>
                        <select id="al-smtp" class="form-select">
                            <option value="">— select —</option>
                        </select>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label">Recipients <span class="text-danger">*</span></label>
                        <input type="text" id="al-recipients" class="form-control"
                               placeholder="one@example.com, two@example.com">
                        <div class="form-text">Comma or newline separated email addresses.</div>
                    </div>
                </div>
            </div>

            <!-- Title (shared — card header for GChat, email subject for email) -->
            <div class="mb-3">
                <label class="form-label" id="al-title-label">Title <span class="text-muted">(optional — card header)</span></label>
                <input type="text" id="al-title" class="form-control" placeholder="Alert title / email subject">
            </div>

            <!-- Message with rich editor -->
            <div class="mb-3">
                <label class="form-label">Message <span class="text-danger">*</span></label>
                <?= renderEditorToolbar('al') ?>
                <textarea id="al-message" class="form-control font-monospace" rows="5"
                          oninput="AS.updatePreview('al')"></textarea>
                <div class="mt-2 p-2 border rounded small" id="al-preview"
                     style="min-height:2.5em;max-height:160px;overflow-y:auto;background:var(--card-bg)">
                    <span class="text-muted fst-italic">Preview appears here as you type…</span>
                </div>
            </div>

            <!-- Formatting help -->
            <details class="mb-3">
                <summary class="small text-muted" style="cursor:pointer">Formatting reference</summary>
                <div class="mt-2 p-2 border rounded small font-monospace" style="line-height:2">
                    <code>**bold**</code> &nbsp;
                    <code>_italic_</code> &nbsp;
                    <code>++underline++</code> &nbsp;
                    <code>~~strike~~</code> &nbsp;
                    <code>`inline code`</code><br>
                    <code>```</code><br>
                    <code>code block</code><br>
                    <code>```</code><br>
                    <code>[Link text](https://url)</code><br>
                    <code>{red}red text{/red}</code> &nbsp;
                    <code>{green}green{/green}</code> &nbsp;
                    <code>{blue}blue{/blue}</code> &nbsp;
                    <code>{orange}orange{/orange}</code> &nbsp;
                    <code>{yellow}yellow{/yellow}</code> &nbsp;
                    <code>{gray}gray{/gray}</code>
                </div>
            </details>

            <!-- Load template button -->
            <div class="mb-3">
                <button class="btn btn-sm btn-outline-secondary" onclick="AS.showTemplatePicker()">
                    <i class="fa-solid fa-file-import me-1"></i>Load from Template
                </button>
                <button class="btn btn-sm btn-outline-secondary ms-1" onclick="AS.saveAsTemplate()">
                    <i class="fa-solid fa-floppy-disk me-1"></i>Save as Template
                </button>
            </div>

            <!-- Scheduling -->
            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label class="form-label">Scheduled At <span class="text-danger">*</span></label>
                    <input type="datetime-local" id="al-scheduled" class="form-control">
                    <div class="form-text">Times in your local timezone.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Recurrence</label>
                    <select id="al-recurrence" class="form-select">
                        <option value="none">Once</option>
                        <option value="daily">Daily</option>
                        <option value="weekly">Weekly</option>
                        <option value="monthly">Monthly</option>
                    </select>
                </div>
            </div>
            <div class="mb-3 d-none" id="al-status-row">
                <label class="form-label">Status</label>
                <select id="al-status" class="form-select">
                    <option value="active">Active</option>
                    <option value="paused">Paused</option>
                    <option value="sent">Sent</option>
                    <option value="failed">Failed</option>
                </select>
            </div>
            <div id="al-error" class="alert alert-danger d-none py-2 small"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button class="btn btn-primary" onclick="AS.saveAlert()">Save</button>
        </div>
    </div></div>
</div>

<!-- Template picker (inline popover-style panel, shown over the modal) -->
<div class="modal fade" id="templatePickerModal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header py-2">
            <h6 class="modal-title">Load Template</h6>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body py-2" id="tpl-picker-list">
            <p class="text-muted small">No templates saved yet.</p>
        </div>
    </div></div>
</div>

<?php
// Shared editor toolbar — PHP helper so we don't repeat the HTML twice
function renderEditorToolbar(string $prefix): string {
    return <<<HTML
    <div class="d-flex gap-1 mb-1 flex-wrap align-items-center">
        <button type="button" class="btn btn-sm btn-outline-secondary fw-bold px-2 py-0"
                onclick="AS.fmt('{$prefix}','**','**')" title="Bold">B</button>
        <button type="button" class="btn btn-sm btn-outline-secondary fst-italic px-2 py-0"
                onclick="AS.fmt('{$prefix}','_','_')" title="Italic">I</button>
        <button type="button" class="btn btn-sm btn-outline-secondary px-2 py-0"
                style="text-decoration:underline"
                onclick="AS.fmt('{$prefix}','++','++')" title="Underline">U</button>
        <button type="button" class="btn btn-sm btn-outline-secondary px-2 py-0"
                style="text-decoration:line-through"
                onclick="AS.fmt('{$prefix}','~~','~~')" title="Strikethrough">S</button>
        <button type="button" class="btn btn-sm btn-outline-secondary px-2 py-0 font-monospace"
                onclick="AS.fmt('{$prefix}','`','`')" title="Inline code">`c`</button>
        <button type="button" class="btn btn-sm btn-outline-secondary px-2 py-0 font-monospace"
                onclick="AS.fmtBlock('{$prefix}')" title="Code block">```</button>
        <button type="button" class="btn btn-sm btn-outline-secondary px-2 py-0"
                onclick="AS.fmtBullet('{$prefix}')" title="Bullet">•</button>
        <button type="button" class="btn btn-sm btn-outline-secondary px-2 py-0"
                onclick="AS.fmtLink('{$prefix}')" title="Link"><i class="fa-solid fa-link fa-xs"></i></button>
        <!-- Color picker -->
        <div class="dropdown">
            <button class="btn btn-sm btn-outline-secondary px-2 py-0 dropdown-toggle"
                    data-bs-toggle="dropdown" title="Text color">
                <i class="fa-solid fa-palette fa-xs"></i>
            </button>
            <ul class="dropdown-menu" style="min-width:auto">
                <li><a class="dropdown-item small" href="#" onclick="AS.fmtColor('{$prefix}','red');return false">
                    <span style="color:#e53935">■</span> Red</a></li>
                <li><a class="dropdown-item small" href="#" onclick="AS.fmtColor('{$prefix}','green');return false">
                    <span style="color:#43a047">■</span> Green</a></li>
                <li><a class="dropdown-item small" href="#" onclick="AS.fmtColor('{$prefix}','blue');return false">
                    <span style="color:#1e88e5">■</span> Blue</a></li>
                <li><a class="dropdown-item small" href="#" onclick="AS.fmtColor('{$prefix}','orange');return false">
                    <span style="color:#fb8c00">■</span> Orange</a></li>
                <li><a class="dropdown-item small" href="#" onclick="AS.fmtColor('{$prefix}','yellow');return false">
                    <span style="color:#f9a825">■</span> Yellow</a></li>
                <li><a class="dropdown-item small" href="#" onclick="AS.fmtColor('{$prefix}','gray');return false">
                    <span style="color:#757575">■</span> Gray</a></li>
            </ul>
        </div>
    </div>
HTML;
}
?>

<script>
'use strict';

const AS = (() => {
    const CSRF = document.querySelector('meta[name="csrf-token"]').content;
    const API  = '/api/alerts.php';

    let webhooks     = [];
    let smtpSenders  = [];
    let templates    = [];
    let alerts       = [];
    let activeFilter    = 'all';
    let activeSvcFilter = 'all';
    let activeService   = 'google_chat'; // which config panel is active

    // ── Toast ──────────────────────────────────────────────────────────────
    function toast(msg, type = 'success') {
        const el = document.getElementById('as-toast');
        el.className = `toast align-items-center border-0 text-bg-${type}`;
        document.getElementById('as-toast-body').textContent = msg;
        bootstrap.Toast.getOrCreateInstance(el, { delay: 4000 }).show();
    }

    // ── API ────────────────────────────────────────────────────────────────
    async function api(action, body = null) {
        const r = await fetch(`${API}?action=${action}`, {
            method: 'POST',
            headers: { 'X-CSRF-Token': CSRF, 'Content-Type': 'application/json' },
            body: body !== null ? JSON.stringify(body) : undefined,
        });
        return r.json();
    }
    async function apiGet(action) {
        return (await fetch(`${API}?action=${action}`)).json();
    }

    // ── Timezone helpers ───────────────────────────────────────────────────
    function utcToLocal(utcStr) {
        if (!utcStr) return '';
        const d = new Date(utcStr.replace(' ', 'T') + 'Z');
        if (isNaN(d)) return '';
        return new Date(d - d.getTimezoneOffset() * 60000).toISOString().substring(0, 16);
    }
    function localToUtc(localStr) {
        if (!localStr) return '';
        const d = new Date(localStr);
        return isNaN(d) ? localStr : d.toISOString().substring(0, 19).replace('T', ' ');
    }
    function fmtDt(utcStr) {
        if (!utcStr) return '—';
        const d = new Date(utcStr.replace(' ', 'T') + 'Z');
        return isNaN(d) ? esc(utcStr) : d.toLocaleString(undefined, { dateStyle: 'short', timeStyle: 'short' });
    }

    // ── Markdown preview ───────────────────────────────────────────────────
    const COLORS = { red:'#e53935', green:'#43a047', blue:'#1e88e5', orange:'#fb8c00', yellow:'#f9a825', gray:'#757575' };

    function mdToHtml(text) {
        if (!text?.trim()) return '<span class="text-muted fst-italic">Preview appears here as you type…</span>';
        // Code blocks first (protect from escaping)
        const blocks = [];
        let t = text.replace(/```\r?\n?([\s\S]*?)\r?\n?```/g, (_, code) => {
            blocks.push(code);
            return `\x00BLOCK${blocks.length - 1}\x00`;
        });
        // Escape HTML
        t = t.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
             .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
        // Restore code blocks as <pre>
        t = t.replace(/\x00BLOCK(\d+)\x00/g, (_, i) =>
            '<pre class="bg-body-secondary rounded p-2 mb-0">' + blocks[+i].replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;') + '</pre>');
        // Inline markdown
        t = t.replace(/\*\*(.+?)\*\*/gs, '<b>$1</b>');
        t = t.replace(/(?<![_])_(?![_])(.+?)(?<![_])_(?![_])/gs, '<i>$1</i>');
        t = t.replace(/\+\+(.+?)\+\+/gs, '<u>$1</u>');
        t = t.replace(/~~(.+?)~~/gs, '<s>$1</s>');
        t = t.replace(/`(.+?)`/gs, '<code class="bg-body-secondary rounded px-1">$1</code>');
        t = t.replace(/\[(.+?)\]\((https?:\/\/[^\s"'<>]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
        // Color shortcodes
        for (const [name, hex] of Object.entries(COLORS)) {
            t = t.replace(new RegExp(`\\{${name}\\}(.+?)\\{\\/${name}\\}`, 'gs'),
                          `<span style="color:${hex}">$1</span>`);
        }
        t = t.replace(/\n/g, '<br>');
        return t;
    }

    function updatePreview(prefix) {
        const msg = document.getElementById(`${prefix}-message`)?.value || '';
        const el  = document.getElementById(`${prefix}-preview`);
        if (el) el.innerHTML = mdToHtml(msg);
    }

    // ── Formatting toolbar ─────────────────────────────────────────────────
    function fmt(prefix, before, after) {
        const ta = document.getElementById(`${prefix}-message`);
        const s = ta.selectionStart, e = ta.selectionEnd;
        const sel = ta.value.substring(s, e) || 'text';
        ta.value = ta.value.substring(0, s) + before + sel + after + ta.value.substring(e);
        ta.selectionStart = s + before.length;
        ta.selectionEnd   = s + before.length + sel.length;
        ta.focus(); updatePreview(prefix);
    }
    function fmtBlock(prefix) {
        const ta = document.getElementById(`${prefix}-message`);
        const s = ta.selectionStart, e = ta.selectionEnd;
        const sel = ta.value.substring(s, e) || 'code here';
        const ins = "```\n" + sel + "\n```";
        ta.value = ta.value.substring(0, s) + ins + ta.value.substring(e);
        ta.selectionStart = s + 4;
        ta.selectionEnd   = s + 4 + sel.length;
        ta.focus(); updatePreview(prefix);
    }
    function fmtBullet(prefix) {
        const ta = document.getElementById(`${prefix}-message`);
        const s = ta.selectionStart;
        const p = ta.value.lastIndexOf('\n', s - 1) + 1;
        ta.value = ta.value.substring(0, p) + '• ' + ta.value.substring(p);
        ta.selectionStart = ta.selectionEnd = p + 2;
        ta.focus(); updatePreview(prefix);
    }
    function fmtLink(prefix) {
        const ta = document.getElementById(`${prefix}-message`);
        const s = ta.selectionStart, e = ta.selectionEnd;
        const sel = ta.value.substring(s, e) || 'link text';
        const ins = `[${sel}](https://)`;
        ta.value = ta.value.substring(0, s) + ins + ta.value.substring(e);
        ta.selectionStart = ta.selectionEnd = s + sel.length + 3;
        ta.focus(); updatePreview(prefix);
    }
    function fmtColor(prefix, color) {
        fmt(prefix, `{${color}}`, `{/${color}}`);
    }

    // ── Service tab switching ──────────────────────────────────────────────
    function switchService(svc) {
        activeService = svc;
        document.querySelectorAll('#as-service-tabs .nav-link').forEach(a => {
            a.classList.toggle('active', a.dataset.service === svc);
        });
        document.getElementById('panel-google_chat').classList.toggle('d-none', svc !== 'google_chat');
        document.getElementById('panel-email').classList.toggle('d-none', svc !== 'email');
        document.getElementById('btn-add-webhook').classList.toggle('d-none', svc !== 'google_chat');
        document.getElementById('btn-add-smtp').classList.toggle('d-none', svc !== 'email');
        document.getElementById('svc-card-title').innerHTML = svc === 'google_chat'
            ? '<i class="fa-brands fa-google me-1"></i>Google Chat Webhooks'
            : '<i class="fa-solid fa-envelope me-1"></i>Email SMTP Senders';
    }

    // ── Load all data ──────────────────────────────────────────────────────
    async function loadAll() {
        const [wh, sm, tpl, al] = await Promise.all([
            apiGet('list_webhooks'),
            apiGet('list_smtp'),
            apiGet('list_templates'),
            apiGet('list_alerts'),
        ]);
        webhooks    = wh.webhooks    || [];
        smtpSenders = sm.smtp_senders || [];
        templates   = tpl.templates  || [];
        alerts      = al.alerts      || [];
        renderWebhooks();
        renderSmtp();
        renderTemplates();
        renderAlerts();
        // Show initial add buttons
        switchService(activeService);
    }

    // ── Webhooks render ────────────────────────────────────────────────────
    function renderWebhooks() {
        const el = document.getElementById('as-webhooks-list');
        if (!webhooks.length) {
            el.innerHTML = '<p class="text-muted small mb-0">No webhooks yet. Add one to get started.</p>';
            return;
        }
        el.innerHTML = webhooks.map(w => `
            <div class="d-flex align-items-center justify-content-between py-1 border-bottom">
                <div class="small">
                    <strong>${esc(w.label)}</strong>
                    <br><span class="text-muted" style="font-size:.72em;word-break:break-all">
                        ${esc(w.webhook_url.substring(0, 65))}${w.webhook_url.length > 65 ? '…' : ''}
                    </span>
                </div>
                <div class="d-flex gap-1 ms-2 flex-shrink-0">
                    <button class="btn btn-xs btn-outline-info" onclick="AS.testWebhook(${w.id})" title="Test">
                        <i class="fa-solid fa-paper-plane"></i></button>
                    <button class="btn btn-xs btn-outline-secondary" onclick="AS.editWebhook(${w.id})" title="Edit">
                        <i class="fa-solid fa-pen"></i></button>
                    <button class="btn btn-xs btn-outline-danger" onclick="AS.deleteWebhook(${w.id})" title="Delete">
                        <i class="fa-solid fa-trash"></i></button>
                </div>
            </div>`).join('');
    }

    // ── SMTP render ────────────────────────────────────────────────────────
    function renderSmtp() {
        const el = document.getElementById('as-smtp-list');
        if (!smtpSenders.length) {
            el.innerHTML = '<p class="text-muted small mb-0">No SMTP senders configured.</p>';
            return;
        }
        el.innerHTML = smtpSenders.map(s => `
            <div class="d-flex align-items-center justify-content-between py-1 border-bottom">
                <div class="small">
                    <strong>${esc(s.label)}</strong>
                    <span class="text-muted ms-2">${esc(s.from_email)}</span><br>
                    <span class="text-muted" style="font-size:.75em">${esc(s.host)}:${esc(String(s.port))} (${esc(s.encryption)})</span>
                </div>
                <div class="d-flex gap-1 ms-2 flex-shrink-0">
                    <button class="btn btn-xs btn-outline-info" onclick="AS.openSmtpTest(${s.id})" title="Send test email">
                        <i class="fa-solid fa-paper-plane"></i></button>
                    <button class="btn btn-xs btn-outline-secondary" onclick="AS.editSmtp(${s.id})" title="Edit">
                        <i class="fa-solid fa-pen"></i></button>
                    <button class="btn btn-xs btn-outline-danger" onclick="AS.deleteSmtp(${s.id})" title="Delete">
                        <i class="fa-solid fa-trash"></i></button>
                </div>
            </div>`).join('');
    }

    // ── Alerts render ──────────────────────────────────────────────────────
    function renderAlerts() {
        const tbody = document.getElementById('as-alerts-body');
        let list = alerts;
        if (activeFilter    !== 'all') list = list.filter(a => a.status      === activeFilter);
        if (activeSvcFilter !== 'all') list = list.filter(a => (a.service_type || 'google_chat') === activeSvcFilter);

        if (!list.length) {
            tbody.innerHTML = `<tr><td colspan="6" class="text-muted small">No alerts to show.</td></tr>`;
            return;
        }
        tbody.innerHTML = list.map(a => {
            const svc    = a.service_type || 'google_chat';
            const svcIcon = svc === 'email'
                ? '<i class="fa-solid fa-envelope text-info" title="Email"></i>'
                : '<i class="fa-brands fa-google text-warning" title="Google Chat"></i>';

            // via: label (account for multi-webhook)
            let via = '—';
            if (svc === 'email') {
                via = esc(a.smtp_label || 'SMTP');
            } else {
                via = esc(a.webhook_label || '?');
                const ids = a.webhook_ids ? JSON.parse(a.webhook_ids) : null;
                if (ids && ids.length > 1) via += ` <span class="badge bg-secondary">+${ids.length-1}</span>`;
            }

            const badge = { active:'primary', sent:'success', failed:'danger', paused:'secondary' };
            const statusBadge = `<span class="badge bg-${badge[a.status]||'secondary'}">${esc(a.status)}</span>`;

            const recLabel = esc({ none:'Once', daily:'Daily', weekly:'Weekly', monthly:'Monthly' }[a.recurrence] ?? a.recurrence);
            const title    = a.title
                ? esc(a.title)
                : `<em class="text-muted">${esc(a.message.substring(0,35))}${a.message.length>35?'…':''}</em>`;
            const errTip   = a.last_error ? ` title="Error: ${esc(a.last_error)}"` : '';

            const pauseBtn = a.status === 'active'
                ? `<button class="btn btn-xs btn-outline-warning" onclick="AS.pauseAlert(${a.id})" title="Pause"><i class="fa-solid fa-pause"></i></button>`
                : (a.status === 'paused' || a.status === 'failed')
                    ? `<button class="btn btn-xs btn-outline-success" onclick="AS.resumeAlert(${a.id})" title="Resume"><i class="fa-solid fa-play"></i></button>`
                    : '';

            return `<tr${errTip}>
                <td class="small">${svcIcon} ${title}</td>
                <td class="small">${via}</td>
                <td class="small text-nowrap">${fmtDt(a.scheduled_at)}</td>
                <td class="small">${recLabel}</td>
                <td>${statusBadge}</td>
                <td class="text-nowrap"><div class="d-flex gap-1">
                    ${pauseBtn}
                    <button class="btn btn-xs btn-outline-secondary" onclick="AS.editAlert(${a.id})" title="Edit"><i class="fa-solid fa-pen"></i></button>
                    <button class="btn btn-xs btn-outline-danger" onclick="AS.deleteAlert(${a.id})" title="Delete"><i class="fa-solid fa-trash"></i></button>
                </div></td>
            </tr>`;
        }).join('');
    }

    // ── Filters ────────────────────────────────────────────────────────────
    function applyFilter(f) {
        activeFilter = f;
        const map = { all:'primary', active:'primary', sent:'success', failed:'danger', paused:'secondary' };
        document.querySelectorAll('#as-filter-btns button[data-filter]').forEach(b => {
            const c = map[b.dataset.filter] || 'secondary';
            b.className = (b.dataset.filter === f)
                ? `btn btn-sm btn-${c} active` : `btn btn-sm btn-outline-${c}`;
        });
        renderAlerts();
    }
    function applySvcFilter(svc) {
        activeSvcFilter = svc;
        document.querySelectorAll('#as-filter-btns button[data-svc]').forEach(b => {
            b.classList.toggle('active', b.dataset.svc === svc);
        });
        renderAlerts();
    }

    // ── Webhook modal ──────────────────────────────────────────────────────
    function openWebhookModal(id = null) {
        document.getElementById('wh-id').value    = id || '';
        document.getElementById('wh-label').value = '';
        document.getElementById('wh-url').value   = '';
        document.getElementById('wh-error').classList.add('d-none');
        document.getElementById('webhookModalLabel').textContent = id ? 'Edit Webhook' : 'Add Webhook';
        if (id) {
            const w = webhooks.find(x => x.id == id);
            if (w) { document.getElementById('wh-label').value = w.label; document.getElementById('wh-url').value = w.webhook_url; }
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('webhookModal')).show();
    }
    function editWebhook(id) { openWebhookModal(id); }
    async function saveWebhook() {
        const id    = document.getElementById('wh-id').value;
        const label = document.getElementById('wh-label').value.trim();
        const url   = document.getElementById('wh-url').value.trim();
        const errEl = document.getElementById('wh-error');
        errEl.classList.add('d-none');
        const data = await api(id ? 'update_webhook' : 'add_webhook',
            id ? { id: +id, label, webhook_url: url } : { label, webhook_url: url });
        if (data.error) { errEl.textContent = data.error; errEl.classList.remove('d-none'); return; }
        bootstrap.Modal.getInstance(document.getElementById('webhookModal')).hide();
        toast(id ? 'Webhook updated.' : 'Webhook added.');
        loadAll();
    }
    async function deleteWebhook(id) {
        if (!confirm('Delete this webhook? Alerts referencing only this webhook will lose their target.')) return;
        const data = await api('delete_webhook', { id });
        if (data.error) { toast(data.error, 'danger'); return; }
        toast('Webhook deleted.'); loadAll();
    }
    async function testWebhook(id) {
        const data = await api('test_webhook', { id });
        toast(data.ok ? 'Test message sent!' : 'Test failed: ' + (data.error || 'Unknown'), data.ok ? 'success' : 'danger');
    }

    // ── SMTP modal ─────────────────────────────────────────────────────────
    function openSmtpModal(id = null) {
        ['sm-id','sm-label','sm-host','sm-user','sm-pass','sm-from','sm-fname','sm-test-to'].forEach(f => {
            document.getElementById(f).value = '';
        });
        document.getElementById('sm-port').value = '587';
        document.getElementById('sm-enc').value  = 'starttls';
        document.getElementById('sm-error').classList.add('d-none');
        document.getElementById('sm-test-result').textContent = '';
        document.getElementById('smtpModalLabel').textContent = id ? 'Edit SMTP Sender' : 'Add SMTP Sender';
        document.getElementById('sm-pass-hint').textContent = id ? '(leave blank to keep existing)' : '';
        document.getElementById('sm-test-row').classList.toggle('d-none', !id);

        if (id) {
            document.getElementById('sm-id').value = id;
            const s = smtpSenders.find(x => x.id == id);
            if (s) {
                document.getElementById('sm-label').value = s.label;
                document.getElementById('sm-host').value  = s.host;
                document.getElementById('sm-port').value  = s.port;
                document.getElementById('sm-enc').value   = s.encryption;
                document.getElementById('sm-user').value  = s.username;
                document.getElementById('sm-from').value  = s.from_email;
                document.getElementById('sm-fname').value = s.from_name;
            }
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('smtpModal')).show();
    }
    function editSmtp(id) { openSmtpModal(id); }
    async function saveSmtp() {
        const errEl   = document.getElementById('sm-error');
        const saveBtn = document.getElementById('sm-save-btn');
        errEl.classList.add('d-none');
        const body = {
            id:         +document.getElementById('sm-id').value || undefined,
            label:      document.getElementById('sm-label').value.trim(),
            host:       document.getElementById('sm-host').value.trim(),
            port:       +document.getElementById('sm-port').value || 587,
            username:   document.getElementById('sm-user').value.trim(),
            password:   document.getElementById('sm-pass').value,
            from_email: document.getElementById('sm-from').value.trim(),
            from_name:  document.getElementById('sm-fname').value.trim(),
            encryption: document.getElementById('sm-enc').value,
        };

        // Verify SMTP connection before saving
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Verifying…';
        const verify = await api('verify_smtp', {
            id:         body.id,
            host:       body.host,
            port:       body.port,
            username:   body.username,
            password:   body.password,
            encryption: body.encryption,
        });
        saveBtn.disabled = false;
        saveBtn.textContent = 'Save';

        if (!verify.ok) {
            errEl.textContent = 'SMTP connection failed: ' + (verify.error || 'Could not connect to server.');
            errEl.classList.remove('d-none');
            return;
        }

        // Connection verified — proceed to save
        const action = body.id ? 'update_smtp' : 'add_smtp';
        if (!body.id) delete body.id;
        const data = await api(action, body);
        if (data.error) { errEl.textContent = data.error; errEl.classList.remove('d-none'); return; }
        bootstrap.Modal.getInstance(document.getElementById('smtpModal')).hide();
        toast(body.id ? 'SMTP sender updated.' : 'SMTP sender added.');
        loadAll();
    }
    async function deleteSmtp(id) {
        if (!confirm('Delete this SMTP sender?')) return;
        const data = await api('delete_smtp', { id });
        if (data.error) { toast(data.error, 'danger'); return; }
        toast('SMTP sender deleted.'); loadAll();
    }
    async function testSmtp() {
        const id      = +document.getElementById('sm-id').value;
        const test_to = document.getElementById('sm-test-to').value.trim();
        const res     = document.getElementById('sm-test-result');
        res.textContent = 'Sending…';
        const data = await api('test_smtp', { id, test_to });
        res.textContent = data.ok ? '✓ Test email sent!' : '✗ ' + (data.error || 'Failed');
        res.className = data.ok ? 'mt-1 small text-success' : 'mt-1 small text-danger';
    }
    function openSmtpTest(id) {
        document.getElementById('smtp-test-id').value    = id;
        document.getElementById('smtp-test-to').value    = '';
        const res = document.getElementById('smtp-test-result');
        res.textContent = '';
        res.className   = 'mt-2 small';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('smtpTestModal')).show();
    }
    async function sendTestFromList() {
        const id      = +document.getElementById('smtp-test-id').value;
        const test_to = document.getElementById('smtp-test-to').value.trim();
        const res     = document.getElementById('smtp-test-result');
        res.textContent = 'Sending…';
        res.className   = 'mt-2 small text-muted';
        const data = await api('test_smtp', { id, test_to });
        res.textContent = data.ok ? '✓ Test email sent!' : '✗ ' + (data.error || 'Failed');
        res.className   = data.ok ? 'mt-2 small text-success' : 'mt-2 small text-danger';
    }

    // ── Templates ──────────────────────────────────────────────────────────
    function renderTemplates() {
        const el = document.getElementById('as-templates-list');
        if (!templates.length) {
            el.innerHTML = '<p class="text-muted small mb-0">No templates yet. Compose an alert and click "Save as Template".</p>';
            return;
        }
        el.innerHTML = `<div class="row g-2">` + templates.map(t => `
            <div class="col-md-4">
                <div class="border rounded p-2 h-100 d-flex flex-column">
                    <div class="fw-semibold small mb-1">${esc(t.name)}</div>
                    ${t.title ? `<div class="text-muted small mb-1"><em>${esc(t.title)}</em></div>` : ''}
                    <div class="text-muted small mb-2 flex-grow-1" style="font-size:.8em;overflow:hidden;max-height:3em">
                        ${esc(t.message.substring(0, 80))}${t.message.length > 80 ? '…' : ''}
                    </div>
                    <div class="d-flex gap-1 mt-auto">
                        <button class="btn btn-xs btn-outline-primary flex-grow-1"
                                onclick="AS.loadTemplate(${t.id})">
                            <i class="fa-solid fa-file-import me-1"></i>Load
                        </button>
                        <button class="btn btn-xs btn-outline-secondary"
                                onclick="AS.editTemplate(${t.id})" title="Edit">
                            <i class="fa-solid fa-pen"></i></button>
                        <button class="btn btn-xs btn-outline-danger"
                                onclick="AS.deleteTemplate(${t.id})" title="Delete">
                            <i class="fa-solid fa-trash"></i></button>
                    </div>
                </div>
            </div>`).join('') + '</div>';
    }

    function openTemplateModal(id = null) {
        document.getElementById('tpl-id').value      = id || '';
        document.getElementById('tpl-name').value    = '';
        document.getElementById('tpl-title').value   = '';
        document.getElementById('tpl-message').value = '';
        document.getElementById('tpl-error').classList.add('d-none');
        document.getElementById('templateModalLabel').textContent = id ? 'Edit Template' : 'Save Template';
        if (id) {
            const t = templates.find(x => x.id == id);
            if (t) {
                document.getElementById('tpl-name').value    = t.name;
                document.getElementById('tpl-title').value   = t.title || '';
                document.getElementById('tpl-message').value = t.message;
                updatePreview('tpl');
            }
        } else {
            updatePreview('tpl');
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('templateModal')).show();
    }
    function editTemplate(id) { openTemplateModal(id); }
    async function saveTemplate() {
        const id      = document.getElementById('tpl-id').value;
        const name    = document.getElementById('tpl-name').value.trim();
        const title   = document.getElementById('tpl-title').value.trim();
        const message = document.getElementById('tpl-message').value.trim();
        const errEl   = document.getElementById('tpl-error');
        errEl.classList.add('d-none');
        const data = await api(id ? 'update_template' : 'add_template',
            { id: id ? +id : undefined, name, title, message });
        if (data.error) { errEl.textContent = data.error; errEl.classList.remove('d-none'); return; }
        bootstrap.Modal.getInstance(document.getElementById('templateModal')).hide();
        toast(id ? 'Template updated.' : 'Template saved.');
        loadAll();
    }
    async function deleteTemplate(id) {
        if (!confirm('Delete this template?')) return;
        const data = await api('delete_template', { id });
        if (data.error) { toast(data.error, 'danger'); return; }
        toast('Template deleted.'); loadAll();
    }
    function loadTemplate(id) {
        const t = templates.find(x => x.id == id);
        if (!t) return;
        document.getElementById('al-title').value   = t.title || '';
        document.getElementById('al-message').value = t.message;
        updatePreview('al');
        // Close picker if open
        const pickerEl = document.getElementById('templatePickerModal');
        const picker   = bootstrap.Modal.getInstance(pickerEl);
        if (picker) picker.hide();
        toast('Template loaded into compose form.');
    }
    function showTemplatePicker() {
        const el = document.getElementById('tpl-picker-list');
        if (!templates.length) {
            el.innerHTML = '<p class="text-muted small">No templates saved yet.</p>';
        } else {
            el.innerHTML = templates.map(t => `
                <div class="d-flex align-items-center justify-content-between py-1 border-bottom">
                    <div class="small">
                        <strong>${esc(t.name)}</strong>
                        ${t.title ? `<span class="text-muted ms-2">${esc(t.title)}</span>` : ''}
                    </div>
                    <button class="btn btn-sm btn-outline-primary ms-2 flex-shrink-0"
                            onclick="AS.loadTemplate(${t.id})">Load</button>
                </div>`).join('');
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('templatePickerModal')).show();
    }
    function saveAsTemplate() {
        const title   = document.getElementById('al-title').value.trim();
        const message = document.getElementById('al-message').value.trim();
        bootstrap.Modal.getInstance(document.getElementById('alertModal'))?.hide();
        // Pre-fill template modal
        setTimeout(() => {
            openTemplateModal();
            document.getElementById('tpl-title').value   = title;
            document.getElementById('tpl-message').value = message;
            updatePreview('tpl');
        }, 400);
    }

    // ── Alert modal ────────────────────────────────────────────────────────
    function refreshWebhookChecks(selectedIds = []) {
        const el = document.getElementById('al-webhook-checks');
        if (!webhooks.length) {
            el.innerHTML = '<p class="text-muted small mb-0">No webhooks configured. Add one first.</p>';
            return;
        }
        el.innerHTML = webhooks.map(w => `
            <div class="form-check">
                <input class="form-check-input" type="checkbox" value="${w.id}"
                       id="al-wh-${w.id}" name="al-webhooks"
                       ${selectedIds.includes(w.id) ? 'checked' : ''}>
                <label class="form-check-label small" for="al-wh-${w.id}">
                    ${esc(w.label)}
                </label>
            </div>`).join('');
    }

    function refreshSmtpSelect(selectedId = null) {
        const sel = document.getElementById('al-smtp');
        sel.innerHTML = '<option value="">— select sender —</option>'
            + smtpSenders.map(s => `<option value="${s.id}" ${s.id == selectedId ? 'selected' : ''}>${esc(s.label)} (${esc(s.from_email)})</option>`).join('');
    }

    function setSvcMode(svc) {
        const isGc = svc === 'google_chat';
        document.getElementById('al-gc-section').classList.toggle('d-none', !isGc);
        document.getElementById('al-email-section').classList.toggle('d-none', isGc);
        document.getElementById('al-title-label').innerHTML = isGc
            ? 'Title <span class="text-muted">(optional — card header)</span>'
            : 'Subject <span class="text-danger">*</span>';
        // Set the radio
        document.getElementById(isGc ? 'al-svc-gc' : 'al-svc-em').checked = true;
    }

    function openAlertModal(id = null) {
        document.getElementById('al-id').value         = id || '';
        document.getElementById('al-title').value      = '';
        document.getElementById('al-message').value    = '';
        document.getElementById('al-recipients').value = '';
        document.getElementById('al-recurrence').value = 'none';
        document.getElementById('al-status').value     = 'active';
        document.getElementById('al-error').classList.add('d-none');
        document.getElementById('alertModalLabel').textContent = id ? 'Edit Alert' : 'Schedule Alert';
        document.getElementById('al-status-row').classList.toggle('d-none', !id);

        // Wire up service radio buttons
        document.querySelectorAll('input[name="al-svc"]').forEach(r => {
            r.onchange = () => setSvcMode(r.value);
        });

        refreshWebhookChecks([]);
        refreshSmtpSelect(null);
        updatePreview('al');

        if (id) {
            const a = alerts.find(x => x.id == id);
            if (a) {
                const svc = a.service_type || 'google_chat';
                setSvcMode(svc);
                if (svc === 'google_chat') {
                    const ids = a.webhook_ids ? JSON.parse(a.webhook_ids) : (a.webhook_id ? [+a.webhook_id] : []);
                    refreshWebhookChecks(ids);
                } else {
                    refreshSmtpSelect(a.smtp_sender_id);
                    const recs = a.email_recipients ? JSON.parse(a.email_recipients) : [];
                    document.getElementById('al-recipients').value = recs.join(', ');
                }
                document.getElementById('al-title').value      = a.title || '';
                document.getElementById('al-message').value    = a.message;
                document.getElementById('al-scheduled').value  = utcToLocal(a.scheduled_at);
                document.getElementById('al-recurrence').value = a.recurrence;
                document.getElementById('al-status').value     = a.status;
                updatePreview('al');
            }
        } else {
            // Default svc = active config panel's service
            setSvcMode(activeService);
            // Default time: 5 min from now in local timezone
            const d = new Date(Date.now() + 5 * 60000);
            const l = new Date(d - d.getTimezoneOffset() * 60000);
            document.getElementById('al-scheduled').value = l.toISOString().substring(0, 16);
            document.getElementById('al-scheduled').min   = new Date(Date.now() - d.getTimezoneOffset() * 60000).toISOString().substring(0, 16);
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('alertModal')).show();
    }
    function editAlert(id) { openAlertModal(id); }

    async function saveAlert() {
        const id        = document.getElementById('al-id').value;
        const svc       = document.querySelector('input[name="al-svc"]:checked')?.value || 'google_chat';
        const title     = document.getElementById('al-title').value.trim();
        const message   = document.getElementById('al-message').value.trim();
        const localDt   = document.getElementById('al-scheduled').value;
        const recurrence= document.getElementById('al-recurrence').value;
        const status    = document.getElementById('al-status').value;
        const errEl     = document.getElementById('al-error');
        errEl.classList.add('d-none');

        const scheduled_at = localToUtc(localDt);
        const body = { service_type: svc, title, message, scheduled_at, recurrence };
        if (id) { body.id = +id; body.status = status; }

        if (svc === 'google_chat') {
            body.webhook_ids = Array.from(
                document.querySelectorAll('input[name="al-webhooks"]:checked')
            ).map(c => +c.value);
        } else {
            body.smtp_sender_id    = +document.getElementById('al-smtp').value || 0;
            body.email_recipients  = document.getElementById('al-recipients').value;
        }

        const data = await api(id ? 'update_alert' : 'add_alert', body);
        if (data.error) { errEl.textContent = data.error; errEl.classList.remove('d-none'); return; }
        document.activeElement?.blur();
        bootstrap.Modal.getInstance(document.getElementById('alertModal')).hide();
        toast(id ? 'Alert updated.' : 'Alert scheduled.'); loadAll();
    }

    async function pauseAlert(id) {
        const data = await api('pause_alert', { id });
        if (data.error) { toast(data.error, 'danger'); return; }
        toast('Alert paused.'); loadAll();
    }
    async function resumeAlert(id) {
        const data = await api('resume_alert', { id });
        if (data.error) { toast(data.error, 'danger'); return; }
        toast('Alert resumed.'); loadAll();
    }
    async function deleteAlert(id) {
        if (!confirm('Delete this scheduled alert?')) return;
        const data = await api('delete_alert', { id });
        if (data.error) { toast(data.error, 'danger'); return; }
        toast('Alert deleted.'); loadAll();
    }

    // ── Dispatch Now ───────────────────────────────────────────────────────
    async function dispatchNow() {
        const btn = document.getElementById('as-dispatch-btn');
        const res = document.getElementById('as-dispatch-result');
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Dispatching…';
        res.innerHTML = '';
        const data = await api('dispatch_now', {});
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-bolt me-1"></i>Dispatch Now';
        if (data.error) {
            res.innerHTML = `<div class="alert alert-danger py-2 small mb-0">${esc(data.error)}</div>`;
            return;
        }
        res.innerHTML = `<div class="alert alert-success py-2 small mb-0">
            Dispatch complete: <strong>${data.sent}</strong> sent, <strong>${data.failed}</strong> failed.
        </div>`;
        loadAll();
    }

    function copyCronCmd() {
        navigator.clipboard.writeText(document.getElementById('as-cron-cmd').textContent)
            .then(() => toast('Cron command copied.'), () => toast('Copy failed — select manually.', 'warning'));
    }

    // ── Utilities ──────────────────────────────────────────────────────────
    function esc(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }

    function init() { loadAll(); }

    return {
        init, loadAll,
        switchService,
        applyFilter, applySvcFilter,
        openWebhookModal, editWebhook, saveWebhook, deleteWebhook, testWebhook,
        openSmtpModal, editSmtp, saveSmtp, deleteSmtp, testSmtp, openSmtpTest, sendTestFromList,
        openTemplateModal, editTemplate, saveTemplate, deleteTemplate,
        loadTemplate, showTemplatePicker, saveAsTemplate,
        openAlertModal, editAlert, saveAlert, deleteAlert, pauseAlert, resumeAlert,
        dispatchNow, copyCronCmd,
        fmt, fmtBlock, fmtBullet, fmtLink, fmtColor,
        updatePreview,
    };
})();

document.addEventListener('DOMContentLoaded', AS.init);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
