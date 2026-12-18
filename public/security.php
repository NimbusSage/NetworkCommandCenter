<?php
/**
 * My Account — security, two-factor authentication, recovery codes and sessions.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_auth();

$db = get_db();
$uid = get_current_user_id();
$stmt = $db->prepare(
    'SELECT username, role, totp_enabled, totp_recovery_hashes, last_login_at, created_at
     FROM users WHERE id = :id LIMIT 1'
);
$stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
$me = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
if (!$me) {
    header('Location: /logout.php');
    exit;
}
$recoveryLeft = 0;
$recHashes = json_decode((string)$me['totp_recovery_hashes'], true);
if (is_array($recHashes)) {
    $recoveryLeft = count($recHashes);
}

$flashCodes = $_SESSION['flash_recovery_codes'] ?? null;
unset($_SESSION['flash_recovery_codes']);
$enrolled = isset($_GET['enrolled']);

$tokenHash = hash('sha256', (string)($_SESSION['session_token'] ?? ''));
$sessStmt = $db->prepare(
    "SELECT id, ip, user_agent, created_at, last_seen_at, token_hash
     FROM user_sessions
     WHERE user_id = :uid AND revoked_at IS NULL AND expires_at > CURRENT_TIMESTAMP
     ORDER BY last_seen_at DESC LIMIT 25"
);
$sessStmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
$sessions = [];
$res = $sessStmt->execute();
while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
    $r['current'] = hash_equals($tokenHash, (string)$r['token_hash']);
    unset($r['token_hash']);
    $sessions[] = $r;
}

$roles = ncc_roles();
$roleLabel = $roles[$me['role']] ?? $me['role'];
$minPw = max(8, (int)(get_config()['password_min_length'] ?? 10));
$page_title = 'My Account';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.sec-card { margin-bottom: 1rem; }
.sec-label { font-size:.72rem; text-transform:uppercase; letter-spacing:.06em; color:#6c757d; }
.sec-value { font-size:.9rem; color:#dee2e6; }
.code-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:.5rem; }
.recovery-code {
    font-family: 'SFMono-Regular', Consolas, Menlo, monospace;
    font-size: .95rem; letter-spacing: .04em; background:#0d1117;
    border:1px solid #2d3139; border-radius:6px; padding:.5rem .65rem; color:#7ee787; text-align:center;
}
.session-row { padding:.6rem 0; border-bottom:1px solid #2d3139; font-size:.82rem; }
.session-row:last-child { border-bottom:none; }
</style>

<div class="content-wrapper" style="max-width:980px">

    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0 fw-bold"><i class="fa-solid fa-shield-halved me-2 text-primary"></i>My Account</h4>
            <div class="text-muted small mt-1">Two-factor authentication, recovery codes, password and active sessions</div>
        </div>
    </div>

    <?php if ($enrolled && $flashCodes): ?>
        <div class="alert alert-warning">
            <div class="fw-semibold mb-1"><i class="fa-solid fa-key me-1"></i>Save your recovery codes now</div>
            <div class="small mb-2">Each code works once if you lose your authenticator app. This is the only time they are shown.</div>
            <div class="code-grid mb-2" id="flash-codes">
                <?php foreach ($flashCodes as $code): ?>
                    <div class="recovery-code"><?= htmlspecialchars($code) ?></div>
                <?php endforeach; ?>
            </div>
            <button class="btn btn-sm btn-outline-light" onclick="SEC.copyFlash()"><i class="fa-solid fa-copy me-1"></i>Copy all codes</button>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="ncc-card h-100">
                <div class="ncc-card-header"><span><i class="fa-solid fa-id-badge me-1"></i>Account</span></div>
                <div class="ncc-card-body">
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="sec-label">Username</div>
                            <div class="sec-value"><?= htmlspecialchars($me['username']) ?></div>
                        </div>
                        <div class="col-6">
                            <div class="sec-label">Role</div>
                            <div class="sec-value"><?= htmlspecialchars($roleLabel) ?></div>
                        </div>
                        <div class="col-6">
                            <div class="sec-label">Two-factor authentication</div>
                            <div class="sec-value">
                                <?php if ((int)$me['totp_enabled'] === 1): ?>
                                    <span class="badge bg-success">On</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Off</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="sec-label">Recovery codes left</div>
                            <div class="sec-value"><?= $recoveryLeft ?></div>
                        </div>
                        <div class="col-12">
                            <div class="sec-label">Last sign-in</div>
                            <div class="sec-value"><?= htmlspecialchars($me['last_login_at'] ?? '—') ?> UTC</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="ncc-card h-100">
                <div class="ncc-card-header"><span><i class="fa-solid fa-key me-1"></i>Recovery codes</span></div>
                <div class="ncc-card-body">
                    <p class="small text-muted mb-3">
                        Use a recovery code if you cannot get a code from your authenticator app. Generating new codes replaces
                        every old code immediately.
                    </p>
                    <div class="mb-2">
                        <label class="form-label small">Current password</label>
                        <input type="password" id="rec-pw" class="form-control form-control-sm" autocomplete="current-password" placeholder="Required">
                    </div>
                    <button class="btn btn-sm btn-outline-warning" onclick="SEC.regenRecovery()">
                        <i class="fa-solid fa-rotate me-1"></i>Generate new recovery codes
                    </button>
                    <div id="recovery-output" class="mt-3"></div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="ncc-card h-100">
                <div class="ncc-card-header"><span><i class="fa-solid fa-lock me-1"></i>Change password</span></div>
                <div class="ncc-card-body">
                    <div id="pw-alert" class="alert alert-sm py-2 d-none" style="font-size:.82rem"></div>
                    <div class="mb-2">
                        <label class="form-label small">Current password</label>
                        <input type="password" id="pw-cur" class="form-control form-control-sm" autocomplete="current-password">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">New password</label>
                        <input type="password" id="pw-new" class="form-control form-control-sm" autocomplete="new-password" placeholder="At least <?= $minPw ?> characters">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Confirm new password</label>
                        <input type="password" id="pw-new2" class="form-control form-control-sm" autocomplete="new-password">
                    </div>
                    <button class="btn btn-sm btn-primary" onclick="SEC.changePassword()">
                        <i class="fa-solid fa-floppy-disk me-1"></i>Update password
                    </button>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="ncc-card h-100">
                <div class="ncc-card-header">
                    <span><i class="fa-solid fa-desktop me-1"></i>Active sessions</span>
                </div>
                <div class="ncc-card-body">
                    <?php foreach ($sessions as $s): ?>
                        <div class="session-row">
                            <div class="d-flex justify-content-between gap-2">
                                <div>
                                    <strong><?= htmlspecialchars($s['ip'] ?: 'unknown IP') ?></strong>
                                    <?php if ($s['current']): ?><span class="badge bg-primary ms-1">This session</span><?php endif; ?>
                                    <div class="text-muted" style="font-size:.74rem;word-break:break-all"><?= htmlspecialchars($s['user_agent'] ?: 'Unknown browser') ?></div>
                                </div>
                                <div class="text-end text-muted" style="font-size:.72rem;white-space:nowrap">
                                    Since <?= htmlspecialchars($s['created_at']) ?><br>
                                    Last seen <?= htmlspecialchars($s['last_seen_at']) ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$sessions): ?>
                        <div class="text-muted small">No active sessions.</div>
                    <?php endif; ?>
                    <div class="mt-3">
                        <div class="input-group input-group-sm" style="max-width:340px">
                            <input type="password" id="sess-pw" class="form-control" placeholder="Current password" autocomplete="current-password">
                            <button class="btn btn-outline-danger" onclick="SEC.revokeOthers()">Sign out other sessions</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const SEC = {
    csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',
    async post(body) {
        const r = await fetch('/api/user.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrf },
            body: JSON.stringify(body),
        });
        const d = await r.json().catch(() => ({}));
        if (!r.ok || d.error) throw new Error(d.error || 'Request failed.');
        return d;
    },
    copyFlash() {
        const codes = [...document.querySelectorAll('#flash-codes .recovery-code')].map(el => el.textContent.trim());
        navigator.clipboard.writeText(codes.join('\n')).then(() => NCC.toast('Recovery codes copied', 'success'));
    },
    async regenRecovery() {
        const pw = document.getElementById('rec-pw').value;
        if (!pw) { alert('Enter your current password.'); return; }
        if (!confirm('Generate new recovery codes? All old codes stop working.')) return;
        try {
            const d = await this.post({ action: 'regenerate_recovery', current_password: pw });
            const out = document.getElementById('recovery-output');
            const grid = document.createElement('div');
            grid.className = 'code-grid';
            d.codes.forEach(code => {
                const el = document.createElement('div');
                el.className = 'recovery-code';
                el.textContent = code;
                grid.appendChild(el);
            });
            out.innerHTML = '<div class="small text-warning mb-2">Save these now. They will not be shown again.</div>';
            out.appendChild(grid);
            document.getElementById('rec-pw').value = '';
            NCC.toast('New recovery codes generated', 'success');
        } catch (e) { alert(e.message); }
    },
    async changePassword() {
        const cur = document.getElementById('pw-cur').value;
        const nw = document.getElementById('pw-new').value;
        const nw2 = document.getElementById('pw-new2').value;
        const alert = document.getElementById('pw-alert');
        const show = (msg, type = 'danger') => {
            alert.className = `alert alert-${type} alert-sm py-2`;
            alert.style.fontSize = '.82rem';
            alert.textContent = msg;
            alert.classList.remove('d-none');
        };
        if (!cur) { show('Current password is required.'); return; }
        if (nw.length < <?= $minPw ?>) { show('New password must be at least <?= $minPw ?> characters.'); return; }
        if (nw !== nw2) { show('New passwords do not match.'); return; }
        try {
            await this.post({ action: 'update_profile', current_password: cur, new_password: nw });
            show('Password updated. Other sessions were signed out.', 'success');
            document.getElementById('pw-cur').value = '';
            document.getElementById('pw-new').value = '';
            document.getElementById('pw-new2').value = '';
        } catch (e) { show(e.message); }
    },
    async revokeOthers() {
        const pw = document.getElementById('sess-pw').value;
        if (!pw) { alert('Enter your current password.'); return; }
        try {
            await this.post({ action: 'revoke_other_sessions', current_password: pw });
            document.getElementById('sess-pw').value = '';
            NCC.toast('Other sessions signed out', 'success');
            setTimeout(() => location.reload(), 500);
        } catch (e) { alert(e.message); }
    },
};
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
