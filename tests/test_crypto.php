<?php
require_once __DIR__ . '/../includes/crypto.php';

function test_crypto_key_hex(): string
{
    return str_repeat('0123456789abcdef', 4);
}

function test_crypto_legacy_encrypt(string $plaintext, string $keyHex): string
{
    $key = hex2bin($keyHex);
    $iv = random_bytes(16);
    $ct = openssl_encrypt($plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . $ct);
}

test('crypto v2 encrypt/decrypt round-trips and uses versioned format', function () {
    $keyHex = test_crypto_key_hex();
    $rawKey = crypto_key_validate($keyHex);
    assert_eq(32, strlen($rawKey));

    $samples = ['', 's3cr3t-password', "line1\nline2\x00binary\xff", str_repeat('a', 4096)];
    foreach ($samples as $plain) {
        $enc = encrypt_value_with_key($plain, $rawKey);
        assert_true(strpos($enc, 'v2:') === 0, 'ciphertext must carry the v2 prefix');
        assert_true($enc !== $plain, 'ciphertext must not contain plaintext');
        assert_eq($plain, decrypt_value_with_key($enc, $rawKey));
    }

    $a = encrypt_value_with_key('same', $rawKey);
    $b = encrypt_value_with_key('same', $rawKey);
    assert_true($a !== $b, 'each encryption must use a fresh nonce');
});

test('crypto decrypts legacy AES-256-CBC values', function () {
    $keyHex = test_crypto_key_hex();
    $rawKey = crypto_key_validate($keyHex);
    $legacy = test_crypto_legacy_encrypt('old-ssh-password', $keyHex);
    assert_true(!crypto_is_v2($legacy));
    assert_eq('old-ssh-password', decrypt_value_with_key($legacy, $rawKey));
});

test('crypto rejects tampered, truncated and malformed ciphertext', function () {
    $rawKey = crypto_key_validate(test_crypto_key_hex());
    $enc = encrypt_value_with_key('authenticated secret', $rawKey);
    $payload = base64_decode(substr($enc, 3), true);
    assert_true(is_string($payload));

    $throws = function (string $ciphertext, string $key) {
        try {
            decrypt_value_with_key($ciphertext, $key);
            return false;
        } catch (RuntimeException $e) {
            return true;
        }
    };

    // Flip a bit in the ciphertext body (last byte).
    $bad = $payload;
    $bad[strlen($bad) - 1] = chr(ord($bad[strlen($bad) - 1]) ^ 0x01);
    assert_true($throws('v2:' . base64_encode($bad), $rawKey), 'tampered ciphertext must fail');

    // Flip a bit in the GCM tag (bytes 12..27).
    $badTag = $payload;
    $badTag[12] = chr(ord($badTag[12]) ^ 0x80);
    assert_true($throws('v2:' . base64_encode($badTag), $rawKey), 'tampered tag must fail');

    // Wrong key must fail authentication.
    $otherKey = crypto_key_validate(str_repeat('f', 64));
    assert_true($throws($enc, $otherKey), 'wrong key must fail');

    // Truncated / malformed values.
    assert_true($throws('v2:', $rawKey));
    assert_true($throws('v2:!!!not-base64!!!', $rawKey));
    assert_true($throws('v2:' . base64_encode(substr($payload, 0, 20)), $rawKey));
    assert_true($throws('', $rawKey));
    assert_true($throws('not-a-ciphertext', $rawKey));
    // Legacy-shaped but invalid padding/wrong length.
    assert_true($throws(base64_encode(str_repeat('x', 16)), $rawKey));
});

test('crypto key validation requires 64 hex chars', function () {
    $good = str_repeat('aB', 32);
    assert_eq(32, strlen(crypto_key_validate($good)));

    foreach (['', 'CHANGE_ME_TO_RANDOM_64_CHAR_HEX', str_repeat('a', 63), str_repeat('a', 65), str_repeat('g', 64)] as $bad) {
        $threw = false;
        try {
            crypto_key_validate($bad);
        } catch (RuntimeException $e) {
            $threw = true;
        }
        assert_true($threw, 'invalid key must be rejected: ' . $bad);
    }
});

test('crypto migration re-encrypts legacy values and is idempotent', function () {
    $keyHex = test_crypto_key_hex();
    $rawKey = crypto_key_validate($keyHex);
    $db = fresh_db();

    $legacyPass = test_crypto_legacy_encrypt('legacy-pass', $keyHex);
    $legacyTotp = test_crypto_legacy_encrypt('JBSWY3DPEHPK3PXP', $keyHex);
    $legacyCrm = test_crypto_legacy_encrypt('crm-key', $keyHex);
    $v2Already = encrypt_value_with_key('already-v2', $rawKey);

    $insert = function (string $sql, array $params) use ($db) {
        $stmt = $db->prepare($sql);
        foreach ($params as $i => $v) {
            $stmt->bindValue($i + 1, $v, SQLITE3_TEXT);
        }
        assert_true($stmt->execute() !== false, $db->lastErrorMsg());
    };

    $insert('INSERT INTO ssh_passwords (label, password_encrypted) VALUES (?, ?)', ['ssh', $legacyPass]);
    $insert('INSERT INTO push_credentials (label, password_encrypted) VALUES (?, ?)', ['push', $legacyPass]);
    $insert('INSERT INTO smtp_senders (label, host, username, password_encrypted, from_email) VALUES (?, ?, ?, ?, ?)', ['smtp', 'h', 'u', $legacyPass, 'a@b.co']);
    $insert('INSERT INTO uisp_servers (label, api_url, api_key_encrypted, crm_api_key_encrypted) VALUES (?, ?, ?, ?)', ['uisp', 'https://uisp.example', $legacyPass, $legacyCrm]);
    $insert('INSERT INTO users (username, password_hash, totp_secret_encrypted) VALUES (?, ?, ?)', ['alice', 'x', $legacyTotp]);
    $insert('INSERT INTO ssh_passwords (label, password_encrypted) VALUES (?, ?)', ['v2', $v2Already]);
    $insert('INSERT INTO ssh_passwords (label, password_encrypted) VALUES (?, ?)', ['empty', '']);

    $migrated = crypto_migrate_legacy_values($db, $rawKey);
    assert_eq(6, $migrated);

    $check = function (string $table, string $col, string $expected) use ($db, $rawKey) {
        $val = (string)$db->querySingle("SELECT {$col} FROM {$table} LIMIT 1");
        assert_true(crypto_is_v2($val), "{$table}.{$col} must be v2 after migration");
        assert_eq($expected, decrypt_value_with_key($val, $rawKey));
    };
    $check('ssh_passwords', 'password_encrypted', 'legacy-pass');
    $check('push_credentials', 'password_encrypted', 'legacy-pass');
    $check('smtp_senders', 'password_encrypted', 'legacy-pass');
    $check('uisp_servers', 'api_key_encrypted', 'legacy-pass');
    $check('uisp_servers', 'crm_api_key_encrypted', 'crm-key');
    $check('users', 'totp_secret_encrypted', 'JBSWY3DPEHPK3PXP');

    assert_eq(0, crypto_migrate_legacy_values($db, $rawKey), 'second run must be a no-op');
});

test('crypto migration leaves undecryptable legacy rows untouched', function () {
    $keyHex = test_crypto_key_hex();
    $rawKey = crypto_key_validate($keyHex);
    $db = fresh_db();
    $bad = base64_encode(random_bytes(48));
    $stmt = $db->prepare('INSERT INTO ssh_passwords (label, password_encrypted) VALUES (?, ?)');
    $stmt->bindValue(1, 'bad', SQLITE3_TEXT);
    $stmt->bindValue(2, $bad, SQLITE3_TEXT);
    $stmt->execute();
    $migrated = crypto_migrate_legacy_values($db, $rawKey);
    assert_eq(0, $migrated);
    assert_eq($bad, (string)$db->querySingle('SELECT password_encrypted FROM ssh_passwords LIMIT 1'));
});
