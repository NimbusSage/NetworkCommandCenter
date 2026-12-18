<?php
/**
 * Encryption helpers for storing sensitive data (SSH/SMTP passwords, API keys,
 * TOTP secrets).
 *
 * New values use AES-256-GCM with a random 96-bit nonce and a 128-bit
 * authentication tag, prefixed with "v2:" so the format can evolve safely.
 * Values written by older versions (unauthenticated AES-256-CBC, base64 of
 * IV || ciphertext) are still readable and are migrated to v2 by
 * crypto_migrate_legacy_values().
 */

const NCC_CRYPTO_V2_PREFIX = 'v2:';
const NCC_CRYPTO_V2_AAD = 'ncc:crypto:v2';
const NCC_CRYPTO_V2_NONCE_BYTES = 12;
const NCC_CRYPTO_V2_TAG_BYTES = 16;

/** Validate a 64-character hex key and return the raw 32-byte key. */
function crypto_key_validate(string $keyHex): string
{
    if (!preg_match('/^[0-9a-fA-F]{64}$/', $keyHex)) {
        throw new RuntimeException('Invalid encryption key: expected 64 hex characters.');
    }
    $raw = hex2bin($keyHex);
    if ($raw === false || strlen($raw) !== 32) {
        throw new RuntimeException('Invalid encryption key: expected 64 hex characters.');
    }
    return $raw;
}

/** Raw encryption key from config/app.php. */
function crypto_key(): string
{
    $config = get_config();
    $keyHex = $config['encryption_key'] ?? '';
    if (!is_string($keyHex)) {
        throw new RuntimeException('Invalid encryption key: expected 64 hex characters.');
    }
    return crypto_key_validate($keyHex);
}

function crypto_is_v2(string $ciphertext): bool
{
    return strncmp($ciphertext, NCC_CRYPTO_V2_PREFIX, strlen(NCC_CRYPTO_V2_PREFIX)) === 0;
}

function encrypt_value_with_key(string $plaintext, string $rawKey): string
{
    if (strlen($rawKey) !== 32) {
        throw new RuntimeException('Invalid encryption key length.');
    }
    $nonce = random_bytes(NCC_CRYPTO_V2_NONCE_BYTES);
    $tag = '';
    $ciphertext = openssl_encrypt(
        $plaintext,
        'aes-256-gcm',
        $rawKey,
        OPENSSL_RAW_DATA,
        $nonce,
        $tag,
        NCC_CRYPTO_V2_AAD,
        NCC_CRYPTO_V2_TAG_BYTES
    );
    if ($ciphertext === false || strlen($tag) !== NCC_CRYPTO_V2_TAG_BYTES) {
        throw new RuntimeException('Encryption failed.');
    }
    return NCC_CRYPTO_V2_PREFIX . base64_encode($nonce . $tag . $ciphertext);
}

function decrypt_value_with_key(string $ciphertext, string $rawKey): string
{
    if (strlen($rawKey) !== 32) {
        throw new RuntimeException('Invalid encryption key length.');
    }

    if (crypto_is_v2($ciphertext)) {
        $encoded = substr($ciphertext, strlen(NCC_CRYPTO_V2_PREFIX));
        $raw = base64_decode($encoded, true);
        $minLength = NCC_CRYPTO_V2_NONCE_BYTES + NCC_CRYPTO_V2_TAG_BYTES;
        if ($raw === false || strlen($raw) < $minLength) {
            throw new RuntimeException('Unable to decrypt stored value.');
        }
        $nonce = substr($raw, 0, NCC_CRYPTO_V2_NONCE_BYTES);
        $tag = substr($raw, NCC_CRYPTO_V2_NONCE_BYTES, NCC_CRYPTO_V2_TAG_BYTES);
        $body = substr($raw, $minLength);
        $plaintext = openssl_decrypt(
            $body,
            'aes-256-gcm',
            $rawKey,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            NCC_CRYPTO_V2_AAD
        );
        if ($plaintext === false) {
            throw new RuntimeException('Unable to decrypt stored value.');
        }
        return $plaintext;
    }

    // Legacy unauthenticated AES-256-CBC format: base64(IV(16) || ciphertext).
    $raw = base64_decode($ciphertext, true);
    if ($raw === false || strlen($raw) < 32 || ((strlen($raw) - 16) % 16) !== 0) {
        throw new RuntimeException('Unable to decrypt stored value.');
    }
    $iv = substr($raw, 0, 16);
    $body = substr($raw, 16);
    $plaintext = openssl_decrypt($body, 'aes-256-cbc', $rawKey, OPENSSL_RAW_DATA, $iv);
    if ($plaintext === false) {
        throw new RuntimeException('Unable to decrypt stored value.');
    }
    return $plaintext;
}

function encrypt_value(string $plaintext): string
{
    return encrypt_value_with_key($plaintext, crypto_key());
}

function decrypt_value(string $ciphertext): string
{
    return decrypt_value_with_key($ciphertext, crypto_key());
}

/**
 * Re-encrypt legacy CBC values in the database to authenticated v2 values.
 * Safe to run repeatedly; returns the number of rows migrated. Rows that
 * cannot be decrypted with the current key are left untouched and logged.
 */
function crypto_migrate_legacy_values(SQLite3 $db, ?string $rawKey = null): int
{
    if ($rawKey === null) {
        $rawKey = crypto_key();
    }
    if (strlen($rawKey) !== 32) {
        throw new RuntimeException('Invalid encryption key length.');
    }

    $targets = [
        ['ssh_passwords', 'password_encrypted'],
        ['push_credentials', 'password_encrypted'],
        ['smtp_senders', 'password_encrypted'],
        ['uisp_servers', 'api_key_encrypted'],
        ['uisp_servers', 'crm_api_key_encrypted'],
        ['users', 'totp_secret_encrypted'],
    ];

    $migrated = 0;
    foreach ($targets as [$table, $column]) {
        // Identifiers come from the fixed allowlist above, never from input.
        $columns = [];
        $info = $db->query("PRAGMA table_info({$table})");
        if ($info === false) {
            continue;
        }
        while ($row = $info->fetchArray(SQLITE3_ASSOC)) {
            $columns[] = (string)$row['name'];
        }
        if (!in_array($column, $columns, true) || !in_array('id', $columns, true)) {
            continue;
        }

        $rows = $db->query("SELECT id, {$column} AS val FROM {$table} WHERE {$column} IS NOT NULL AND {$column} != ''");
        if ($rows === false) {
            continue;
        }
        $updates = [];
        while ($row = $rows->fetchArray(SQLITE3_ASSOC)) {
            $value = (string)$row['val'];
            if (crypto_is_v2($value)) {
                continue;
            }
            try {
                $plaintext = decrypt_value_with_key($value, $rawKey);
                $updates[] = [(int)$row['id'], encrypt_value_with_key($plaintext, $rawKey)];
            } catch (Throwable $e) {
                if (function_exists('ncc_log')) {
                    ncc_log('WARN', 'migration', 'Could not migrate legacy encrypted value', [
                        'table' => $table,
                        'column' => $column,
                        'id' => (int)$row['id'],
                    ]);
                }
            }
        }
        if (empty($updates)) {
            continue;
        }
        $stmt = $db->prepare("UPDATE {$table} SET {$column} = :v WHERE id = :id");
        foreach ($updates as [$id, $newValue]) {
            $stmt->reset();
            $stmt->bindValue(':v', $newValue, SQLITE3_TEXT);
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            if ($stmt->execute() !== false) {
                $migrated++;
            }
        }
    }
    return $migrated;
}
