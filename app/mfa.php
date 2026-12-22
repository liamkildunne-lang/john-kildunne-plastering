<?php
declare(strict_types=1);

/**
 * Pure-PHP RFC 6238 TOTP Multi-Factor Authentication supporting both
 * Google Authenticator and Microsoft Authenticator (zero external packages).
 */

const MFA_TRUST_COOKIE = 'jkp_mfa_trust';
const MFA_PENDING_TTL = 600; // 10 minutes to finish entering 6-digit code

function mfa_base32_encode(string $bytes): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    $len = strlen($bytes);
    for ($i = 0; $i < $len; $i++) {
        $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    $bitLen = strlen($bits);
    for ($i = 0; $i < $bitLen; $i += 5) {
        $chunk = substr($bits, $i, 5);
        if (strlen($chunk) < 5) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        }
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

function mfa_base32_decode(string $b32): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $clean = strtoupper((string)preg_replace('/[^A-Za-z2-7]/', '', $b32));
    if ($clean === '') return '';
    $bits = '';
    $len = strlen($clean);
    for ($i = 0; $i < $len; $i++) {
        $idx = strpos($alphabet, $clean[$i]);
        if ($idx === false) continue;
        $bits .= str_pad(decbin($idx), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    $bitLen = strlen($bits);
    for ($i = 0; $i + 8 <= $bitLen; $i += 8) {
        $out .= chr((int)bindec(substr($bits, $i, 8)));
    }
    return $out;
}

function mfa_generate_secret(int $byteLen = 20): string
{
    return mfa_base32_encode(random_bytes(max(10, $byteLen)));
}

function mfa_format_secret(string $secret): string
{
    $clean = strtoupper((string)preg_replace('/[^A-Za-z2-7]/', '', $secret));
    return trim(chunk_split($clean, 4, ' '));
}

function mfa_totp(string $secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string
{
    $key = mfa_base32_decode($secret);
    if ($key === '') return '';
    $counter = intdiv($timestamp ?? time(), $period);
    $binCounter = pack('N*', 0) . pack('N*', $counter);
    $hash = hash_hmac('sha1', $binCounter, $key, true);
    $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
    $value = (
        ((ord($hash[$offset]) & 0x7F) << 24) |
        ((ord($hash[$offset + 1]) & 0xFF) << 16) |
        ((ord($hash[$offset + 2]) & 0xFF) << 8) |
        (ord($hash[$offset + 3]) & 0xFF)
    );
    $mod = 10 ** $digits;
    return str_pad((string)($value % $mod), $digits, '0', STR_PAD_LEFT);
}

function mfa_verify_totp(string $secret, string $code, int $window = 1): bool
{
    $digits = (string)preg_replace('/[\s\-]/', '', $code);
    if (!preg_match('/^\d{6}$/', $digits) || trim($secret) === '') {
        return false;
    }
    $now = time();
    for ($i = -$window; $i <= $window; $i++) {
        $expected = mfa_totp($secret, $now + ($i * 30), 30, 6);
        if ($expected !== '' && hash_equals($expected, $digits)) {
            return true;
        }
    }
    return false;
}

function mfa_otpauth_uri(string $email, string $secret, string $issuer = 'John Kildunne Plastering'): string
{
    $encIssuer = rawurlencode($issuer);
    $encEmail = rawurlencode(trim($email));
    $cleanSecret = strtoupper((string)preg_replace('/[^A-Za-z2-7]/', '', $secret));
    return "otpauth://totp/{$encIssuer}:{$encEmail}?secret={$cleanSecret}&issuer={$encIssuer}&algorithm=SHA1&digits=6&period=30";
}

function mfa_generate_recovery_codes(int $count = 8): array
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $maxIdx = strlen($chars) - 1;
    $plain = [];
    $hashes = [];
    for ($i = 0; $i < $count; $i++) {
        $raw = '';
        for ($j = 0; $j < 8; $j++) {
            $raw .= $chars[random_int(0, $maxIdx)];
        }
        $formatted = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
        $plain[] = $formatted;
        $hashes[] = password_hash($raw, PASSWORD_DEFAULT);
    }
    return ['plain' => $plain, 'hashes' => $hashes];
}

function mfa_normalize_recovery_input(string $code): string
{
    return strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $code));
}

function mfa_verify_and_consume_recovery(int $adminId, string $code): bool
{
    $norm = mfa_normalize_recovery_input($code);
    if (strlen($norm) !== 8) return false;
    $row = q('SELECT mfa_recovery_json FROM admins WHERE id = ?', [$adminId])->fetch();
    if (!$row) return false;
    $hashes = json_decode((string)($row['mfa_recovery_json'] ?? '[]'), true);
    if (!is_array($hashes)) return false;

    foreach ($hashes as $idx => $hash) {
        if (is_string($hash) && password_verify($norm, $hash)) {
            array_splice($hashes, (int)$idx, 1);
            q('UPDATE admins SET mfa_recovery_json = ? WHERE id = ?', [json_encode(array_values($hashes)), $adminId]);
            return true;
        }
    }
    return false;
}

function mfa_recovery_count(array $admin): int
{
    $hashes = json_decode((string)($admin['mfa_recovery_json'] ?? '[]'), true);
    return is_array($hashes) ? count($hashes) : 0;
}

function mfa_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function mfa_is_device_trusted(int $adminId): bool
{
    $tok = (string)($_COOKIE[MFA_TRUST_COOKIE] ?? '');
    if (strlen($tok) < 20) return false;
    $now = time();
    q('DELETE FROM mfa_trusted_devices WHERE expires_at < ?', [$now]);
    $hash = hash('sha256', $tok);
    $row = q(
        'SELECT token_hash FROM mfa_trusted_devices WHERE token_hash = ? AND admin_id = ? AND expires_at >= ?',
        [$hash, $adminId, $now]
    )->fetch();
    return (bool)$row;
}

function mfa_trust_this_device(int $adminId, int $days = 30): void
{
    $now = time();
    $expires = $now + ($days * 86400);
    $tok = bin2hex(random_bytes(32));
    $hash = hash('sha256', $tok);
    $ua = trim((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Device'));
    $label = substr($ua, 0, 120);
    q('DELETE FROM mfa_trusted_devices WHERE expires_at < ?', [$now]);
    q(
        'INSERT INTO mfa_trusted_devices (token_hash, admin_id, label, expires_at, created_at) VALUES (?, ?, ?, ?, ?)',
        [$hash, $adminId, $label, $expires, date('c')]
    );
    setcookie(MFA_TRUST_COOKIE, $tok, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => mfa_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function mfa_revoke_trusted_devices(int $adminId): void
{
    q('DELETE FROM mfa_trusted_devices WHERE admin_id = ?', [$adminId]);
    setcookie(MFA_TRUST_COOKIE, '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'secure'   => mfa_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function mfa_trusted_device_count(int $adminId): int
{
    $now = time();
    q('DELETE FROM mfa_trusted_devices WHERE expires_at < ?', [$now]);
    return (int)q(
        'SELECT COUNT(*) FROM mfa_trusted_devices WHERE admin_id = ? AND expires_at >= ?',
        [$adminId, $now]
    )->fetchColumn();
}

function mfa_pending_admin(): ?array
{
    start_app_session();
    $pid = (int)($_SESSION['mfa_pending_admin_id'] ?? 0);
    $pat = (int)($_SESSION['mfa_pending_at'] ?? 0);
    if ($pid <= 0 || (time() - $pat) > MFA_PENDING_TTL) {
        unset($_SESSION['mfa_pending_admin_id'], $_SESSION['mfa_pending_at']);
        return null;
    }
    $row = q('SELECT * FROM admins WHERE id = ?', [$pid])->fetch();
    if (!$row || empty($row['mfa_enabled'])) {
        unset($_SESSION['mfa_pending_admin_id'], $_SESSION['mfa_pending_at']);
        return null;
    }
    return $row;
}

function complete_admin_login(array $admin, bool $allowMfaChallenge = true): array
{
    start_app_session();
    $adminId = (int)$admin['id'];

    if ($allowMfaChallenge && !empty($admin['mfa_enabled']) && !mfa_is_device_trusted($adminId)) {
        session_regenerate_id(true);
        unset($_SESSION['admin_id']);
        $_SESSION['mfa_pending_admin_id'] = $adminId;
        $_SESSION['mfa_pending_at'] = time();
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(24));
        }
        return [
            'mfa_required' => true,
            'email'        => (string)$admin['email'],
            'mfa_provider' => (string)($admin['mfa_provider'] ?? ''),
        ];
    }

    session_regenerate_id(true);
    unset($_SESSION['mfa_pending_admin_id'], $_SESSION['mfa_pending_at']);
    $_SESSION['admin_id'] = $adminId;
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    q('UPDATE admins SET last_login_at = ? WHERE id = ?', [date('c'), $adminId]);
    return ['mfa_required' => false];
}
