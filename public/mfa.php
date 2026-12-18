<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) {
    header('Location: /index.php');
    exit;
}
$user = auth_pending_user();
if (!$user) {
    header('Location: /login.php');
    exit;
}
if ((int)$user['totp_enabled'] !== 1) {
    header('Location: /totp_setup.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($csrf)) {
        $error = 'Your session expired. Reload the page and try again.';
    } elseif (login_throttle_remaining($user['username'], auth_client_ip()) > 0) {
        $error = 'Too many attempts. Wait a few minutes and try again.';
    } else {
        $code = trim($_POST['code'] ?? '');
        $res = auth_verify_mfa($code);
        if ($res['ok']) {
            header('Location: /index.php');
            exit;
        }
        $error = $res['error'];
    }
}

$app_name = get_config()['app_name'];
$csrf = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Two-factor verification - <?= htmlspecialchars($app_name) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha384-t1nt8BQoYMLFN5p42tRAtuAAFQaCQODekUVeKKZrEnEyp4H2R0RHFz0KWpmj7i8g" crossorigin="anonymous" rel="stylesheet">
    <link href="/css/style.css" rel="stylesheet">
</head>
<body>
    <div class="login-wrapper">
        <div class="login-card">
            <h1><i class="fa-solid fa-shield-halved" style="color:var(--accent)"></i></h1>
            <p class="subtitle">Enter the 6-digit code from your authenticator app</p>
            <div class="text-center mb-3" style="font-size:.82rem;color:#8b949e">
                Signing in as <strong style="color:#dee2e6"><?= htmlspecialchars($user['username']) ?></strong>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2" style="font-size:0.85rem"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <div class="mb-3">
                    <label class="form-label" for="code">Authentication code or recovery code</label>
                    <input type="text" class="form-control" id="code" name="code" inputmode="text"
                           autocomplete="one-time-code" placeholder="123456 or recovery code" required autofocus>
                </div>
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fa-solid fa-right-to-bracket"></i> Verify and sign in
                </button>
            </form>
            <div class="text-center mt-3" style="font-size:.78rem">
                <a href="/login.php?restart=1" style="color:#8b949e">Use a different account</a>
            </div>
        </div>
    </div>
</body>
</html>
