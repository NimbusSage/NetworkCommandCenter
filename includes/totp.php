<?php
/**
 * RFC 6238 TOTP (SHA-1, 30 s steps, 6 digits) and recovery codes.
 * Pure PHP — no external dependency and no network calls.
 */

function totp_base32_alphabet(): string
{
    return 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
}

/** Encode raw bytes as RFC 4648 base32 without padding. */
function totp_base32_encode(string $bytes): string
{
    $alphabet = totp_base32_alphabet();
    $bits = '';
    $len = strlen($bytes);
    for ($i = 0; $i < $len; $i++) {
        $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $chunk = str_pad($chunk, 5, '0');
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

/** Decode base32 (case-insensitive, ignores spaces and '=' padding). Returns '' on invalid input. */
function totp_base32_decode(string $b32): string
{
    $b32 = strtoupper(preg_replace('/[\s=]+/', '', $b32) ?? '');
    if ($b32 === '' || preg_match('/[^A-Z2-7]/', $b32)) {
        return '';
    }
    $alphabet = totp_base32_alphabet();
    $bits = '';
    $len = strlen($b32);
    for ($i = 0; $i < $len; $i++) {
        $pos = strpos($alphabet, $b32[$i]);
        if ($pos === false) {
            return '';
        }
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    $bytes = intdiv(strlen($bits), 8);
    for ($i = 0; $i < $bytes; $i++) {
        $out .= chr(bindec(substr($bits, $i * 8, 8)));
    }
    return $out;
}

/** Generate a fresh 160-bit TOTP secret, base32 encoded. */
function totp_generate_secret(): string
{
    return totp_base32_encode(random_bytes(20));
}

/** Compute the 6-digit code for a given secret (base32) and time step. */
function totp_code(string $secretB32, int $step, int $digits = 6): string
{
    $key = totp_base32_decode($secretB32);
    if ($key === '') {
        return '';
    }
    $counter = pack('N2', intdiv($step, 4294967296), $step % 4294967296);
    $hash = hash_hmac('sha1', $counter, $key, true);
    $offset = ord($hash[19]) & 0x0f;
    $binary = ((ord($hash[$offset]) & 0x7f) << 24)
        | ((ord($hash[$offset + 1]) & 0xff) << 16)
        | ((ord($hash[$offset + 2]) & 0xff) << 8)
        | (ord($hash[$offset + 3]) & 0xff);
    $mod = 10 ** $digits;
    return str_pad((string)($binary % $mod), $digits, '0', STR_PAD_LEFT);
}

/**
 * Verify a TOTP code for the current time, allowing +/- $window steps.
 * $lastStep is the highest step already used (replay protection).
 * Returns ['ok' => bool, 'step' => int].
 */
function totp_verify(string $secretB32, string $code, int $lastStep = 0, int $window = 1, ?int $now = null): array
{
    $code = preg_replace('/\s+/', '', $code) ?? '';
    if (!preg_match('/^\d{6}$/', $code)) {
        return ['ok' => false, 'step' => 0];
    }
    $now = $now ?? time();
    $step = intdiv($now, 30);
    for ($delta = -$window; $delta <= $window; $delta++) {
        $candidate = $step + $delta;
        if ($candidate <= $lastStep) {
            continue;
        }
        $expected = totp_code($secretB32, $candidate);
        if ($expected !== '' && hash_equals($expected, $code)) {
            return ['ok' => true, 'step' => $candidate];
        }
    }
    return ['ok' => false, 'step' => 0];
}

/** Build an otpauth:// URI for authenticator apps. */
function totp_otpauth_uri(string $secretB32, string $account, string $issuer): string
{
    $label = rawurlencode($issuer . ':' . $account);
    $params = http_build_query([
        'secret'    => $secretB32,
        'issuer'    => $issuer,
        'algorithm' => 'SHA1',
        'digits'    => 6,
        'period'    => 30,
    ]);
    return 'otpauth://totp/' . $label . '?' . $params;
}

/** Normalise a recovery code (upper case, no spaces or dashes). */
function totp_normalise_recovery(string $code): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
}

/** Generate plain recovery codes (shown once) and hashes for storage. */
function totp_generate_recovery_codes(int $count = 8): array
{
    $plain = [];
    $hashes = [];
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no ambiguous chars
    for ($i = 0; $i < $count; $i++) {
        $raw = '';
        for ($j = 0; $j < 12; $j++) {
            $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $formatted = substr($raw, 0, 4) . '-' . substr($raw, 4, 4) . '-' . substr($raw, 8, 4);
        $plain[] = $formatted;
        $hashes[] = totp_hash_recovery($formatted);
    }
    return ['plain' => $plain, 'hashes' => $hashes];
}

/** Hash a recovery code for storage. Codes are random and high entropy, so SHA-256 is fine. */
function totp_hash_recovery(string $code): string
{
    return hash('sha256', totp_normalise_recovery($code));
}

/** Try to consume a recovery code from a JSON list of hashes. Returns [ok, remainingHashes]. */
function totp_consume_recovery(string $code, array $hashes): array
{
    $needle = totp_hash_recovery($code);
    foreach ($hashes as $i => $hash) {
        if (is_string($hash) && hash_equals($hash, $needle)) {
            unset($hashes[$i]);
            return [true, array_values($hashes)];
        }
    }
    return [false, $hashes];
}
