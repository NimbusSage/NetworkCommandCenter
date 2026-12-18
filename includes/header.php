<?php
/**
 * Page header template
 * Variables expected: $page_title (string)
 */
$config = get_config();
$app_name = $config['app_name'];
require_once __DIR__ . '/nav_items.php';
$current_url = $_SERVER['REQUEST_URI'];
$csrf_token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title ?? 'Dashboard') ?> - <?= htmlspecialchars($app_name) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha384-t1nt8BQoYMLFN5p42tRAtuAAFQaCQODekUVeKKZrEnEyp4H2R0RHFz0KWpmj7i8g" crossorigin="anonymous" rel="stylesheet">
    <link href="/css/style.css" rel="stylesheet">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrf_token) ?>">
</head>
<body>
    <div class="d-flex" id="app-wrapper">
        <!-- Sidebar -->
        <nav id="sidebar" class="sidebar">
            <div class="sidebar-header">
                <i class="fa-solid fa-terminal"></i>
                <span class="sidebar-brand">NCC</span>
            </div>
            <ul class="sidebar-nav">
                <?php foreach (filter_nav_for_permissions($nav_config, 'user_can', get_current_user_role()) as $group): ?>
                    <li class="nav-category"><?= htmlspecialchars($group['category']) ?></li>
                    <?php foreach ($group['items'] as $item): ?>
                        <?php $active = (parse_url($current_url, PHP_URL_PATH) === $item['url']) ? 'active' : ''; ?>
                        <li class="nav-item">
                            <a href="<?= htmlspecialchars($item['url']) ?>" class="nav-link <?= $active ?>">
                                <i class="<?= htmlspecialchars($item['icon']) ?>"></i>
                                <span><?= htmlspecialchars($item['title']) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </ul>
            <div class="sidebar-footer">
                <div class="user-info" role="button" title="User settings"
                     data-bs-toggle="modal" data-bs-target="#userSettingsModal"
                     style="cursor:pointer;transition:opacity .15s"
                     onmouseenter="this.style.opacity='.75'" onmouseleave="this.style.opacity='1'">
                    <i class="fa-solid fa-user-shield"></i>
                    <span><?= htmlspecialchars(get_current_user_name()) ?></span>
                    <i class="fa-solid fa-pen-to-square ms-auto" style="font-size:.65rem;color:#6c757d"></i>
                </div>
 <form method="POST" action="/logout.php" class="mt-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                        <i class="fa-solid fa-right-from-bracket"></i> Logout
                    </button>
                </form>
            </div>
        </nav>

        <!-- User Settings Modal -->
        <div class="modal fade" id="userSettingsModal" tabindex="-1" aria-labelledby="userSettingsLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" style="max-width:420px">
                <div class="modal-content" style="background:#1a1d23;border:1px solid #2d3139">
                    <div class="modal-header" style="border-bottom:1px solid #2d3139">
                        <h6 class="modal-title" id="userSettingsLabel">
                            <i class="fa-solid fa-user-gear me-2" style="color:#6f42c1"></i>User Settings
                        </h6>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div id="user-alert" class="alert alert-sm py-2 d-none" style="font-size:.82rem"></div>
                        <p style="font-size:.8rem;color:#8b949e" class="mb-3">
                            Enter your current password to make any changes.
                        </p>
                        <div class="mb-3">
                            <label class="form-label" style="font-size:.8rem">Current Password <span class="text-danger">*</span></label>
                            <input type="password" id="user-cur-pw" class="form-control form-control-sm"
                                   placeholder="Required to save changes" autocomplete="current-password">
                        </div>
                        <hr style="border-color:#2d3139">
                        <div class="mb-3">
                            <label class="form-label" style="font-size:.8rem">New Username <span style="color:#6c757d">(leave blank to keep current)</span></label>
                            <input type="text" id="user-new-name" class="form-control form-control-sm"
                                   placeholder="<?= htmlspecialchars(get_current_user_name()) ?>" autocomplete="username">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" style="font-size:.8rem">New Password <span style="color:#6c757d">(leave blank to keep current)</span></label>
                            <input type="password" id="user-new-pw" class="form-control form-control-sm"
                                   placeholder="Min 8 characters" autocomplete="new-password">
                        </div>
                        <div class="mb-0">
                            <label class="form-label" style="font-size:.8rem">Confirm New Password</label>
                            <input type="password" id="user-new-pw2" class="form-control form-control-sm"
                                   placeholder="Repeat new password" autocomplete="new-password">
                        </div>
                        <div class="mt-3 pt-2" style="border-top:1px solid #2d3139;font-size:.78rem">
                            <a href="/security.php" class="text-decoration-none" style="color:#8b949e">
                                <i class="fa-solid fa-shield-halved me-1"></i>Security, 2FA &amp; recovery codes
                            </a>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid #2d3139">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-sm btn-primary" onclick="NCC_User.save()">
                            <i class="fa-solid fa-floppy-disk me-1"></i>Save Changes
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <script>
        const NCC_User = {
            async save() {
                const curPw   = document.getElementById('user-cur-pw').value;
                const newName = document.getElementById('user-new-name').value.trim();
                const newPw   = document.getElementById('user-new-pw').value;
                const newPw2  = document.getElementById('user-new-pw2').value;
                const alert   = document.getElementById('user-alert');

                const show = (msg, type='danger') => {
                    alert.className = `alert alert-${type} alert-sm py-2`;
                    alert.style.fontSize = '.82rem';
                    alert.textContent = msg;
                    alert.classList.remove('d-none');
                };

                if (!curPw) { show('Current password is required.'); return; }
                if (!newName && !newPw) { show('Enter a new username or password.'); return; }
                if (newPw && newPw.length < <?= (int)max(8, (int)($config['password_min_length'] ?? 10)) ?>) { show('New password is too short.'); return; }
                if (newPw && newPw !== newPw2) { show('New passwords do not match.'); return; }

                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                try {
                    const res  = await fetch('/api/user.php', {
                        method: 'POST',
                        headers: {'Content-Type':'application/json','X-CSRF-Token':csrf},
                        body: JSON.stringify({
                            action: 'update_profile',
                            current_password: curPw,
                            new_username: newName || null,
                            new_password: newPw   || null,
                        }),
                    });
                    const data = await res.json();
                    if (!res.ok || data.error) { show(data.error || 'Save failed.'); return; }
                    show('Settings saved successfully!', 'success');
                    document.getElementById('user-cur-pw').value  = '';
                    document.getElementById('user-new-pw').value  = '';
                    document.getElementById('user-new-pw2').value = '';
                    // Update displayed username if it changed
                    if (data.username) {
                        document.querySelectorAll('.user-info span').forEach(el => {
                            el.textContent = data.username;
                        });
                    }
                } catch (e) {
                    show('Network error: ' + e.message);
                }
            },
        };

        // Clear alert when modal is re-opened
        document.getElementById('userSettingsModal').addEventListener('show.bs.modal', () => {
            document.getElementById('user-alert').classList.add('d-none');
            document.getElementById('user-cur-pw').value  = '';
            document.getElementById('user-new-name').value = '';
            document.getElementById('user-new-pw').value  = '';
            document.getElementById('user-new-pw2').value = '';
        });
        </script>

        <!-- Main Content -->
        <main id="main-content" class="main-content">
            <header class="content-header">
                <button id="sidebar-toggle" class="btn btn-sm btn-outline-secondary d-md-none">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <h1 class="page-title"><?= htmlspecialchars($page_title ?? 'Dashboard') ?></h1>
            </header>
            <div class="content-body">
