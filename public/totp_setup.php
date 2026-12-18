<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) {
    header('Location: /security.php');
    exit;
}
$user = auth_pending_user();
if (!$user) {
    header('Location: /login.php');
    exit;
}
if ((int)$user['totp_enabled'] === 1) {
    header('Location: /mfa.php');
    exit;
}

$app_name = get_config()['app_name'];
$secret = auth_pending_totp_secret();
$uri = totp_otpauth_uri($secret, $user['username'], $app_name);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($csrf)) {
        $error = 'Your session expired. Reload the page and try again.';
    } elseif (login_throttle_remaining($user['username'], auth_client_ip()) > 0) {
        $error = 'Too many attempts. Wait a few minutes and try again.';
    } else {
        $res = auth_complete_totp_enrollment(trim($_POST['code'] ?? ''));
        if ($res['ok']) {
            header('Location: /security.php?enrolled=1');
            exit;
        }
        $error = $res['error'];
    }
}

$csrf = generate_csrf_token();
$pretty_secret = trim(chunk_split($secret, 4, ' '));
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Set up two-factor authentication - <?= htmlspecialchars($app_name) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha384-t1nt8BQoYMLFN5p42tRAtuAAFQaCQODekUVeKKZrEnEyp4H2R0RHFz0KWpmj7i8g" crossorigin="anonymous" rel="stylesheet">
    <link href="/css/style.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js" integrity="sha384-lQXOAyZwHXE55JFyrOMB7nY2Wv+m5ZWNtJcHrd1rceRQXAYNLak8ukN5TjBTcIwz" crossorigin="anonymous"></script>
</head>
<body>
    <div class="login-wrapper">
        <div class="login-card" style="max-width:460px">
            <h1><i class="fa-solid fa-mobile-screen-button" style="color:var(--accent)"></i></h1>
            <p class="subtitle">Secure your account with two-factor authentication</p>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2" style="font-size:0.85rem"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <ol class="ps-3 mb-3" style="font-size:.84rem;color:#c9d1d9;line-height:1.7">
                <li>Open an authenticator app. Free open-source options: Aegis, Ente Auth or 2FAS.</li>
                <li>Scan the QR code below, or enter the setup key by hand.</li>
                <li>Enter the 6-digit code from the app to finish.</li>
            </ol>

            <div class="text-center mb-2">
                <div id="qr-code" style="display:inline-block;background:#fff;padding:10px;border-radius:8px"></div>
            </div>
            <div class="text-center mb-3" style="font-size:.78rem;color:#8b949e">
                Setup key: <code style="color:#dee2e6;font-size:.82rem;letter-spacing:.05em"><?= htmlspecialchars($pretty_secret) ?></code>
                <button type="button" class="btn btn-sm btn-link p-0 ms-1" style="font-size:.75rem"
                        onclick="navigator.clipboard.writeText('<?= htmlspecialchars($secret) ?>')">Copy</button>
            </div>

            <form method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <div class="mb-3">
                    <label class="form-label" for="code">Code from your app</label>
                    <input type="text" class="form-control form-control-lg text-center" id="code" name="code"
                           inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="123456" required autofocus>
                </div>
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fa-solid fa-check"></i> Turn on two-factor authentication
                </button>
            </form>
            <div class="text-center mt-3" style="font-size:.78rem">
                <a href="/login.php?restart=1" style="color:#8b949e">Use a different account</a>
            </div>
        </div>
    </div>
    <script>
        (function () {
            try {
                var qr = qrcode(0, 'M');
                qr.addData(<?= json_encode($uri, JSON_UNESCAPED_SLASHES) ?>);
                qr.make();
                document.getElementById('qr-code').innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
            } catch (e) {
                document.getElementById('qr-code').innerHTML =
                    '<div class="text-muted small p-3" style="color:#333">QR unavailable — enter the setup key by hand.</div>';
            }
        })();
    </script>
</body>
</html>
