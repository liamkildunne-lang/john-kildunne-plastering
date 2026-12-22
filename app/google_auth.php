<?php
declare(strict_types=1);

/**
 * Standard Google OAuth 2.0 / OpenID Connect Sign-In for /admin/ and the Android APK.
 * Uses SQLite-backed oauth_states + single-use app_login_tokens so external Chrome
 * sign-in hands back securely to the Android app via jkpadmin://auth?token=...
 * (RFC 8252 — avoids Google's 403 disallowed_useragent error inside WebView).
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

function google_oauth_authorize_url(bool $isApp = false): string
{
    $g = google_oauth_config();
    if (!$g['enabled']) {
        throw new RuntimeException('not_configured');
    }
    start_app_session();
    $state = bin2hex(random_bytes(24));
    $_SESSION['google_oauth_state'] = $state;
    $_SESSION['google_oauth_is_app'] = $isApp ? 1 : 0;

    // Clean expired states and persist in SQLite so app external-browser callbacks work without shared cookies
    $now = time();
    q('DELETE FROM oauth_states WHERE expires_at < ?', [$now]);
    q('INSERT INTO oauth_states (state, is_app, expires_at) VALUES (?, ?, ?)', [$state, $isApp ? 1 : 0, $now + 600]);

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
    $now = time();
    q('DELETE FROM oauth_states WHERE expires_at < ?', [$now]);

    $isApp = false;
    $stateValid = false;

    if ($state !== '') {
        $row = q('SELECT is_app, expires_at FROM oauth_states WHERE state = ?', [$state])->fetch();
        if ($row && (int)$row['expires_at'] >= $now) {
            $stateValid = true;
            $isApp = ((int)$row['is_app'] === 1);
            q('DELETE FROM oauth_states WHERE state = ?', [$state]);
        }
    }

    // Backward-compatible session check if DB state wasn't matched
    $expected = (string)($_SESSION['google_oauth_state'] ?? '');
    if (!$stateValid && $expected !== '' && $state !== '' && hash_equals($expected, $state)) {
        $stateValid = true;
        $isApp = !empty($_SESSION['google_oauth_is_app']);
    }
    unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_is_app']);

    if (!$stateValid) {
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

    // Strict John-only allowlist: configured allowed emails + primary business email + existing admins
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

    $admin = q('SELECT * FROM admins WHERE LOWER(email) = ?', [$email])->fetch();
    $isoNow = date('c');
    if ($admin) {
        q('UPDATE admins SET last_login_at = ? WHERE id = ?', [$isoNow, $admin['id']]);
        $adminId = (int)$admin['id'];
    } else {
        $randomHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
        q(
            'INSERT INTO admins (email, name, password_hash, created_at, last_login_at) VALUES (?, ?, ?, ?, ?)',
            [(string)$info['email'], $name, $randomHash, $isoNow, $isoNow]
        );
        $adminId = (int)db()->lastInsertId();
        $admin = q('SELECT * FROM admins WHERE id = ?', [$adminId])->fetch();
    }

    if ($isApp) {
        // Mint a single-use 120-second handoff token for the Android app WebView.
        // /api/auth/app-exchange enforces MFA inside the app WebView where the trusted device cookie lives.
        q('DELETE FROM app_login_tokens WHERE expires_at < ?', [$now]);
        $appToken = bin2hex(random_bytes(24));
        q('INSERT INTO app_login_tokens (token, admin_id, expires_at) VALUES (?, ?, ?)', [$appToken, $adminId, $now + 120]);
        return ['admin' => $admin, 'is_app' => true, 'app_token' => $appToken];
    }

    $loginRes = complete_admin_login($admin, true);
    return ['admin' => $admin, 'is_app' => false, 'mfa_required' => !empty($loginRes['mfa_required'])];
}

function render_app_handoff_page(string $deepLink, string $adminName): string
{
    $safeLink = h($deepLink);
    $jsLink = json_encode($deepLink, JSON_UNESCAPED_SLASHES);
    return '<!doctype html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Opening John Kildunne App…</title>'
        . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#04321b;color:#fff;font-family:Arial,sans-serif;padding:24px;text-align:center}'
        . '.card{background:#fff;color:#141c17;border-radius:14px;padding:30px 24px;max-width:380px;width:100%;border-top:5px solid #d69a20;box-shadow:0 18px 40px rgba(0,0,0,.35)}'
        . 'h1{font-size:22px;margin:0 0 10px;color:#04321b}p{font-size:14px;color:#354139;margin:0 0 20px;line-height:1.5}'
        . 'a.btn{display:block;background:#04321b;color:#fff;text-decoration:none;font-weight:700;padding:13px 20px;border-radius:8px;border-bottom:3px solid #d69a20}</style></head>'
        . '<body><div class="card"><h1>Signed in as ' . h($adminName) . '</h1>'
        . '<p>Returning you to the John Kildunne Plastering app…</p>'
        . '<a class="btn" href="' . $safeLink . '">Open John Kildunne App</a></div>'
        . '<script>setTimeout(function(){window.location.href=' . $jsLink . ';},120);</script></body></html>';
}
