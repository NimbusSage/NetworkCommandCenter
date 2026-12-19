<?php
require_once __DIR__ . '/../includes/auth.php';

test('pending TOTP re-enrolment is user-bound and expires', function () {
    $_SESSION = [];
    auth_totp_reenroll_start(7, 'JBSWY3DPEHPK3PXP', 1000);

    assert_eq('JBSWY3DPEHPK3PXP', auth_totp_reenroll_pending(7, 1001));
    assert_eq(null, auth_totp_reenroll_pending(8, 1001), 'another user must not read it');
    assert_eq('JBSWY3DPEHPK3PXP', auth_totp_reenroll_pending(7, 1002), 'a foreign check must not clear it');
    assert_eq(null, auth_totp_reenroll_pending(7, 1000 + auth_totp_reenroll_ttl() + 1), 'must expire');
    assert_eq(null, auth_totp_reenroll_pending(7, 1001), 'expired entry must be discarded');
});

test('re-enrolment can be cancelled and is dropped on session clear', function () {
    $_SESSION = [];
    auth_totp_reenroll_start(7, 'SECRET', 1000);
    auth_totp_reenroll_clear();
    assert_eq(null, auth_totp_reenroll_pending(7, 1001));

    auth_totp_reenroll_start(7, 'SECRET', 1000);
    auth_clear_session();
    assert_true(!isset($_SESSION['totp_reenroll']), 'logging out must drop the pending secret');
});
