<?php
declare(strict_types=1);

/**
 * Standard Google OAuth 2.0 / OpenID Connect Sign-In for /admin/.
 * Uses cURL only (zero Composer dependencies).
 */
function google_oauth_config(): array
{
    $fileCfg = cfg('google_oauth', []);
    $clientId = trim(get_setting('google_oauth_client_id', ''));
    if ($clientId === '') {
        $clientId = trim((string)($fileCfg['client_id'] ?? ''));
    }
    $clientSecret = trim(get_setting('google_oauth_client_secret', ''));
    if ($clientSecret === '') {
        $clientSecret = trim((string)($fileCfg['client_secret'] ?? ''));
    }

    $allowedRaw = trim(get_setting('google_allowed_emails', ''));
    $allowed = [];
    if ($allowedRaw !== '') {
        $allowed = preg_split('/[\s,;]+/', $allowedRaw) ?: [];
    } elseif (!empty($fileCfg['allowed_emails']) && is_array($fileCfg['allowed_emails'])) {
        $allowed = $fileCfg['allowed_emails'];
    }
    $allowed = array_values(array_unique(array_filter(array_map(fn($e) => strtolower(trim((string)$e)), $allowed))));

    return [
        'enabled'        => ($clientId !== '' && $clientSecret !== ''),
        'client_id'      => $clientId,
        'client_secret'  => $clientSecret,
        'redirect_uri'   => base_url() . '/api/auth/google/callback',
        'allowed_emails' => $allowed,
    ];
}

function google_oauth_authorize_url(): string
{
    $g = google_oauth_config();
    if (!$g['enabled']) {
        throw new RuntimeException('not_configured');
    }
    start_app_session();
    $state = bin2hex(random_bytes(24));
    $_SESSION['google_oauth_state'] = $state;

    $params = [
        'client_id'     => $g['client_id'],
        'redirect_uri'  => $g['redirect_uri'],
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'prompt'        => 'select_account',
    ];
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

function google_oauth_handle_callback(string $code, string $state): array
{
    start_app_session();
    $expected = (string)($_SESSION['google_oauth_state'] ?? '');
    unset($_SESSION['google_oauth_state']);
    if ($expected === '' || $state === '' || !hash_equals($expected, $state)) {
        throw new RuntimeException('invalid_state');
    }

    $g = google_oauth_config();
    if (!$g['enabled']) {
        throw new RuntimeException('not_configured');
    }

    // Exchange authorization code for access token
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS     => http_build_query([
            'code'          => $code,
            'client_id'     => $g['client_id'],
            'client_secret' => $g['client_secret'],
            'redirect_uri'  => $g['redirect_uri'],
            'grant_type'    => 'authorization_code',
        ]),
    ]);
    $rawToken = curl_exec($ch);
    $tokenStatus = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $tokenData = is_string($rawToken) ? json_decode($rawToken, true) : null;
    if ($tokenStatus >= 400 || empty($tokenData['access_token'])) {
        throw new RuntimeException('oauth_failed');
    }

    // Fetch verified OpenID userinfo
    $ch = curl_init('https://openidconnect.googleapis.com/v1/userinfo');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tokenData['access_token']],
    ]);
    $rawInfo = curl_exec($ch);
    $infoStatus = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $info = is_string($rawInfo) ? json_decode($rawInfo, true) : null;
    if ($infoStatus >= 400 || empty($info['email']) || empty($info['email_verified'])) {
        throw new RuntimeException('oauth_failed');
    }

    $email = strtolower(trim((string)$info['email']));
    $name = trim((string)($info['name'] ?? 'John Kildunne')) ?: 'John Kildunne';

    // Build authorized email allowlist: configured allowed emails + primary business email + existing admins
    $allowSet = array_fill_keys($g['allowed_emails'], true);
    $bizEmail = strtolower(trim(get_setting('email', '')));
    if ($bizEmail !== '') {
        $allowSet[$bizEmail] = true;
    }
    foreach (q('SELECT email FROM admins')->fetchAll() as $row) {
        $allowSet[strtolower(trim((string)$row['email']))] = true;
    }
    if (!isset($allowSet[$email])) {
        throw new RuntimeException('not_authorized:' . $email);
    }

    $admin = q('SELECT id, email, name FROM admins WHERE LOWER(email) = ?', [$email])->fetch();
    $now = date('c');
    if ($admin) {
        q('UPDATE admins SET last_login_at = ? WHERE id = ?', [$now, $admin['id']]);
        $adminId = (int)$admin['id'];
    } else {
        $randomHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
        q(
            'INSERT INTO admins (email, name, password_hash, created_at, last_login_at) VALUES (?, ?, ?, ?, ?)',
            [(string)$info['email'], $name, $randomHash, $now, $now]
        );
        $adminId = (int)db()->lastInsertId();
        $admin = ['id' => $adminId, 'email' => (string)$info['email'], 'name' => $name];
    }

    session_regenerate_id(true);
    $_SESSION['admin_id'] = $adminId;
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $admin;
}
