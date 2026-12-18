<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    $name = get_current_user_name();
    ncc_log('INFO', 'auth', 'Logout', ['user' => $name, 'ip' => auth_client_ip()]);
    logout_session();
}
header('Location: /login.php');
exit;
