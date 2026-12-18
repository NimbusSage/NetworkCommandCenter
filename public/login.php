<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) {
    header('Location: /index.php');
    exit;
}

$error = '';
$setup_mode = !has_any_users();
$restart = isset($_GET['restart']);
if ($restart) {
    unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_started'], $_SESSION['pending_2fa_setup'], $_SESSION['pending_totp_secret']);
    header('Location: /login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($csrf)) {
        $error = 'Your session expired. Reload the page and try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($setup_mode) {
            $confirm = $_POST['password_confirm'] ?? '';
            $prob = auth_username_problem($username);
            if ($prob) {
                $error = $prob;
            } elseif (($pp = auth_password_problem($password)) !== null) {
                $error = $pp;
            } elseif ($password !== $confirm) {
                $error = 'Passwords do not match.';
            } else {
                create_user($username, $password, 'admin');
                $res = attempt_login($username, $password);
                if ($res['status'] === 'setup') {
                    header('Location: /totp_setup.php');
                    exit;
                }
                if ($res['status'] === 'ok') {
                    header('Location: /index.php');
                    exit;
                }
                $error = $res['error'] ?: 'Account created, but sign-in failed.';
            }
        } else {
            $res = attempt_login($username, $password);
            if ($res['status'] === 'mfa') {
                header('Location: /mfa.php');
                exit;
            }
            if ($res['status'] === 'setup') {
                header('Location: /totp_setup.php');
                exit;
            }
            if ($res['status'] === 'ok') {
                header('Location: /index.php');
                exit;
            }
            $error = $res['error'] ?: 'Sign-in failed.';
        }
    }
}

// A password was already accepted: continue the two-step flow.
if (auth_pending_user() !== null && !$setup_mode) {
    $pending = auth_pending_user();
    if ((int)$pending['totp_enabled'] === 0) {
        header('Location: /totp_setup.php');
    } else {
        header('Location: /mfa.php');
    }
    exit;
}

$config = get_config();
$app_name = $config['app_name'];
$csrf = generate_csrf_token();
$min_pw = max(8, (int)$config['password_min_length'] ?: 10);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $setup_mode ? 'Setup' : 'Sign in' ?> - <?= htmlspecialchars($app_name) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha384-t1nt8BQoYMLFN5p42tRAtuAAFQaCQODekUVeKKZrEnEyp4H2R0RHFz0KWpmj7i8g" crossorigin="anonymous" rel="stylesheet">
    <link href="/css/style.css" rel="stylesheet">
</head>
<body>
    <div class="login-wrapper">
        <div class="login-card">
            <h1><i class="fa-solid fa-terminal" style="color:var(--accent)"></i> NCC</h1>
            <p class="subtitle"><?= $setup_mode ? 'Create the administrator account' : 'Sign in to continue' ?></p>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2" style="font-size:0.85rem"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <div class="mb-3">
                    <label class="form-label" for="username">Username</label>
                    <input type="text" class="form-control" id="username" name="username"
                           value="<?= htmlspecialchars($username ?? '') ?>" required autofocus autocomplete="username">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password">Password</label>
                    <input type="password" class="form-control" id="password" name="password" required autocomplete="<?= $setup_mode ? 'new-password' : 'current-password' ?>">
                </div>
                <?php if ($setup_mode): ?>
                    <div class="mb-3">
                        <label class="form-label" for="password_confirm">Confirm password</label>
                        <input type="password" class="form-control" id="password_confirm" name="password_confirm" required autocomplete="new-password">
                        <div class="form-text" style="font-size:.75rem">At least <?= $min_pw ?> characters. You will set up two-factor authentication on the next step.</div>
                    </div>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fa-solid fa-<?= $setup_mode ? 'user-plus' : 'right-to-bracket' ?>"></i>
                    <?= $setup_mode ? 'Create account' : 'Sign in' ?>
                </button>
            </form>
            <?php if (!$setup_mode): ?>
                <div class="text-center mt-3" style="font-size:.78rem;color:#6c757d">
                    <i class="fa-solid fa-shield-halved me-1"></i>Protected by two-factor authentication
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
