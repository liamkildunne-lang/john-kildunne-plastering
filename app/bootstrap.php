<?php
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';
const PUBLIC_ROOT = APP_ROOT . '/public';

function load_config(): array
{
    static $cfg = null;
    if ($cfg !== null) return $cfg;

    $file = __DIR__ . '/config.php';
    $sample = __DIR__ . '/config.sample.php';
    $cfg = file_exists($file) ? require $file : require $sample;

    date_default_timezone_set($cfg['timezone'] ?? 'Europe/London');
    return $cfg;
}

function cfg(string $key, mixed $default = null): mixed
{
    $c = load_config();
    return $c[$key] ?? $default;
}

function base_url(): string
{
    $configured = rtrim((string)cfg('base_url', ''), '/');
    if (PHP_SAPI === 'cli-server' && !empty($_SERVER['HTTP_HOST'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return $scheme . '://' . $_SERVER['HTTP_HOST'];
    }
    if (!empty($_SERVER['HTTP_HOST']) && str_contains($_SERVER['HTTP_HOST'], 'localhost')) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return $scheme . '://' . $_SERVER['HTTP_HOST'];
    }
    return $configured ?: 'https://johnkildunneplastering.co.uk';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $path = (string)cfg('db_path', APP_ROOT . '/data/plastering.sqlite');
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0770, true);
    }

    $isNew = !file_exists($path);
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');

    // Run schema idempotently
    $schema = file_get_contents(__DIR__ . '/schema.sql');
    if ($schema !== false) {
        $pdo->exec($schema);
    }

    run_migrations($pdo);
    seed_defaults($pdo, $isNew);
    return $pdo;
}

function run_migrations(PDO $pdo): void
{
    $ensureCols = function (string $table, array $cols) use ($pdo): void {
        $existing = [];
        foreach ($pdo->query("PRAGMA table_info($table)")->fetchAll() as $col) {
            $existing[$col['name']] = true;
        }
        foreach ($cols as $name => $def) {
            if (!isset($existing[$name])) {
                $pdo->exec("ALTER TABLE $table ADD COLUMN $name $def");
            }
        }
    };
    $ensureCols('bookings', [
        'visit_date'    => "TEXT NOT NULL DEFAULT ''",
        'work_date'     => "TEXT NOT NULL DEFAULT ''",
        'work_end_date' => "TEXT NOT NULL DEFAULT ''",
        'quoted_amount' => "REAL NOT NULL DEFAULT 0",
        'customer_id'   => "INTEGER",
        'completed_at'  => "TEXT",
    ]);
    $ensureCols('quotes', [
        'work_date'     => "TEXT NOT NULL DEFAULT ''",
        'work_end_date' => "TEXT NOT NULL DEFAULT ''",
    ]);
}

function upsert_customer(string $name, string $phone = '', string $email = '', string $address = '', string $postcode = ''): ?int
{
    $name = trim($name);
    if ($name === '') return null;
    $phone = trim($phone);
    $email = trim($email);
    $address = trim($address);
    $postcode = strtoupper(trim($postcode));
    $normPhone = preg_replace('/\D/', '', $phone) ?? '';
    $normEmail = strtolower($email);

    $existing = null;
    if ($normEmail !== '') {
        $existing = q('SELECT * FROM customers WHERE LOWER(email) = ? LIMIT 1', [$normEmail])->fetch() ?: null;
    }
    if (!$existing && strlen($normPhone) >= 7) {
        foreach (q("SELECT * FROM customers WHERE phone != ''")->fetchAll() as $row) {
            if ((preg_replace('/\D/', '', (string)$row['phone']) ?? '') === $normPhone) {
                $existing = $row;
                break;
            }
        }
    }
    if (!$existing && $normEmail === '' && $normPhone === '') {
        $existing = q('SELECT * FROM customers WHERE LOWER(name) = ? LIMIT 1', [strtolower($name)])->fetch() ?: null;
    }

    $now = date('c');
    if ($existing) {
        $newPhone = $existing['phone'] !== '' ? $existing['phone'] : $phone;
        $newEmail = $existing['email'] !== '' ? $existing['email'] : $email;
        $newAddr  = $existing['address'] !== '' ? $existing['address'] : $address;
        $newPost  = $existing['postcode'] !== '' ? $existing['postcode'] : $postcode;
        if ($newPhone !== $existing['phone'] || $newEmail !== $existing['email'] || $newAddr !== $existing['address'] || $newPost !== $existing['postcode']) {
            q('UPDATE customers SET phone = ?, email = ?, address = ?, postcode = ?, updated_at = ? WHERE id = ?',
              [$newPhone, $newEmail, $newAddr, $newPost, $now, $existing['id']]);
        }
        return (int)$existing['id'];
    }

    q(
        'INSERT INTO customers (name, phone, email, address, postcode, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$name, $phone, $email, $address, $postcode, '', $now, $now]
    );
    return (int)db()->lastInsertId();
}

function get_job_photos(?int $bookingId, ?int $quoteId = null, ?string $phase = null): array
{
    $conds = [];
    $params = [];
    if ($bookingId) {
        $conds[] = 'booking_id = ?';
        $params[] = $bookingId;
    }
    if ($quoteId) {
        $conds[] = 'quote_id = ?';
        $params[] = $quoteId;
    }
    if (empty($conds)) return [];
    $sql = 'SELECT * FROM job_photos WHERE (' . implode(' OR ', $conds) . ')';
    if ($phase !== null) {
        $sql .= ' AND phase = ?';
        $params[] = $phase;
    }
    $sql .= ' ORDER BY id ASC';
    $rows = q($sql, $params)->fetchAll();
    foreach ($rows as &$r) {
        $r['url'] = '/uploads/jobs/' . $r['filename'];
        $r['thumb_url'] = '/uploads/jobs/' . ($r['thumb_file'] ?: $r['filename']);
    }
    return $rows;
}

function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function get_setting(string $key, string $default = ''): string
{
    $row = q('SELECT value FROM settings WHERE key = ?', [$key])->fetch();
    return $row ? (string)$row['value'] : $default;
}

function set_setting(string $key, string $value): void
{
    q(
        'INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value',
        [$key, $value]
    );
}

function all_settings(): array
{
    $out = [];
    foreach (q('SELECT key, value FROM settings')->fetchAll() as $row) {
        $out[$row['key']] = $row['value'];
    }
    return $out;
}

function seed_defaults(PDO $pdo, bool $isNew): void
{
    $now = date('c');
    $defaults = [
        'business_name'       => 'John Kildunne Plastering',
        'tagline'             => 'Master Plastering & Rendering',
        'owner_name'          => 'John Kildunne',
        'phone'               => '07832 109650',
        'phone_e164'          => '+447832109650',
        'email'               => 'Johnkildunne@gmail.com',
        'street_address'      => '34 Alderley Rd',
        'locality'            => 'Thelwall',
        'town'                => 'Warrington',
        'county'              => 'Cheshire',
        'postcode'            => 'WA4 2JA',
        'years_experience'    => '35+',
        'areas_served'        => 'Thelwall, Grappenhall, Latchford, Stockton Heath, Lymm, Appleton, Walton, Woolston, Birchwood, Padgate, Great Sankey, Warrington, Knutsford, Altrincham',
        'opening_hours'       => 'Mon–Fri 07:30–17:30 | Sat 08:00–13:00',
        'google_business_url' => 'https://share.google/jldKAGl9YMtVJDNqP',
        'google_place_id'     => '',
        'google_kgmid'        => '/g/113h97c93',
        'google_api_key'      => '',
        'google_rating'       => '5.0',
        'google_review_count' => '24',
        'google_last_sync'    => '',
        'gsc_verification'    => '',
        'ga_measurement_id'   => '',
        'vat_registered'      => '0',
        'vat_number'          => '',
        'vat_rate'            => '20',
        'bank_name'           => '',
        'account_name'        => 'John Kildunne Plastering',
        'sort_code'           => '',
        'account_number'      => '',
        'payment_terms_days'  => '14',
        'quote_valid_days'    => '30',
        'booking_prefix'      => 'JKP-',
        'quote_prefix'        => 'Q-',
        'invoice_prefix'      => 'INV-',
        'next_booking_num'    => '1001',
        'next_quote_num'      => '1001',
        'next_invoice_num'    => '1001',
        'quote_terms'         => "Price includes all labour and materials unless stated otherwise.\nAny unforeseen issues discovered once work begins (e.g. blown plaster or damp) will be discussed and agreed before proceeding.\nFloors, stairs, and fixed items are fully protected with dust sheets; please clear smaller furniture where possible.\nFresh plaster typically takes 5–7 days to dry depending on ventilation. Apply a diluted mist coat before your final emulsion.",
        'invoice_notes'       => 'Thank you for choosing John Kildunne Plastering. Please use the invoice number as your bank transfer reference.',
        'smtp_host'           => '',
        'smtp_port'           => '465',
        'smtp_secure'         => 'ssl',
        'smtp_user'           => '',
        'smtp_pass'           => '',
        'smtp_from_name'      => 'John Kildunne Plastering',
        'google_oauth_client_id'     => '',
        'google_oauth_client_secret' => '',
        'google_allowed_emails'      => 'Johnkildunne@gmail.com',
    ];

    $ins = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)');
    foreach ($defaults as $k => $v) {
        $ins->execute([$k, $v]);
    }

    // Seed price list if empty
    $plCount = (int)$pdo->query('SELECT COUNT(*) FROM price_list')->fetchColumn();
    if ($plCount === 0) {
        $rates = [
            ['Skim walls (British Gypsum Multi-Finish)', 'm²', 10.00],
            ['Skim ceiling', 'm²', 12.00],
            ['Overboard & skim Artex ceiling', 'm²', 28.00],
            ['Plasterboard & skim walls', 'm²', 25.00],
            ['Plasterboard & skim ceiling', 'm²', 30.00],
            ['Bonding / backing coat & skim', 'm²', 20.00],
            ['Hack off blown plaster & re-plaster', 'm²', 35.00],
            ['External sand & cement render', 'm²', 38.00],
            ['External monocouche / silicone render', 'm²', 58.00],
            ['Decorative coving supplied & fitted', 'm', 14.00],
            ['Angle / stop beads & corner prep', 'm', 4.50],
            ['Plasterer day rate', 'day', 240.00],
            ['Patch repair & blending', 'item', 120.00],
            ['Materials (plaster, beads, PVA, boards)', 'item', 0.00],
            ['Waste & rubble removal', 'item', 120.00],
        ];
        $stmt = $pdo->prepare('INSERT INTO price_list (description, unit, rate, sort_order) VALUES (?, ?, ?, ?)');
        foreach ($rates as $i => $r) {
            $stmt->execute([$r[0], $r[1], $r[2], $i + 1]);
        }
    }

    // Seed starter showcase photos ONLY on brand new database so deleting all photos stays empty
    if ($isNew) {
        $samples = [
            ['skim-living-room.jpg', 'thumb-skim-living-room.jpg', 'assets/gallery', 'Full living room re-skim with crisp bay window reveals & taped floor protection', 'skimming', 'sample', 40],
            ['ceiling-overboard-skim.jpg', 'thumb-ceiling-overboard-skim.jpg', 'assets/gallery', 'Vaulted kitchen extension ceiling plasterboarded and glass-smooth skimmed', 'ceilings', 'sample', 30],
            ['external-silicone-render.jpg', 'thumb-external-silicone-render.jpg', 'assets/gallery', 'Crisp warm off-white silicone external render on detached Cheshire home', 'rendering', 'sample', 20],
            ['hallway-stairs-renovation.jpg', 'thumb-hallway-stairs-renovation.jpg', 'assets/gallery', 'Hall, stairs & landing renovation skim with clean oak handrail protection', 'renovations', 'sample', 10],
        ];
        $stmt = $pdo->prepare('INSERT INTO photos (filename, thumb_file, storage_dir, caption, category, source, is_visible, sort_order, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)');
        foreach ($samples as $s) {
            $stmt->execute([$s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], $now]);
        }

        // Seed editable public directory highlight testimonials (user can sync live Google reviews or edit/delete in Admin)
        $reviews = [
            ['Cylex UK Summary', 5, 'Customers praise the exceptional quality of John\'s work, noting glass-smooth professional finishes, punctuality, clear communication, and spotless cleanliness on every job.', 'Google & Directory Highlight', '', 'google', 30],
            ['Local Homeowner, Thelwall', 5, 'Reliable, friendly, and leaves the room spotless when finished. The walls dried like glass and our decorator commented how easy they were to paint.', 'Editable Sample — Replace via Google Sync', '', 'sample', 20],
            ['Local Homeowner, Stockton Heath', 5, 'Turned up on time every morning, quoted fairly, and transformed our old Artex ceilings into flawless flat plaster. Would not hesitate to recommend John.', 'Editable Sample — Replace via Google Sync', '', 'sample', 10],
        ];
        $rStmt = $pdo->prepare('INSERT INTO reviews (author_name, rating, review_text, relative_date, owner_reply, source, is_visible, sort_order, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)');
        foreach ($reviews as $rv) {
            $rStmt->execute([$rv[0], $rv[1], $rv[2], $rv[3], $rv[4], $rv[5], $rv[6], $now]);
        }
    }
}

/* ---------- Formatting & helpers ---------- */

function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function money(float|int|string $n): string
{
    $v = (float)$n;
    return ($v < 0 ? '-£' : '£') . number_format(abs($v), 2);
}

function clean_phone(string $phone): string
{
    return preg_replace('/[^0-9+]/', '', $phone) ?? '';
}

function whatsapp_url(string $phone, string $message = ''): string
{
    $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
    if (str_starts_with($digits, '0')) {
        $digits = '44' . substr($digits, 1);
    } elseif (strlen($digits) === 10 && !str_starts_with($digits, '44')) {
        $digits = '44' . $digits;
    }
    $url = 'https://wa.me/' . $digits;
    if ($message !== '') $url .= '?text=' . rawurlencode($message);
    return $url;
}

function next_ref(string $settingPrefixKey, string $settingNumKey, string $fallbackPrefix): string
{
    $prefix = get_setting($settingPrefixKey, $fallbackPrefix);
    $num = (int)get_setting($settingNumKey, '1001');
    set_setting($settingNumKey, (string)($num + 1));
    return $prefix . $num;
}

function client_ip(): string
{
    return trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
}

function check_rate_limit(string $bucket, int $maxHits, int $windowSeconds): bool
{
    $ip = client_ip();
    $cutoff = time() - $windowSeconds;
    q('DELETE FROM rate_limits WHERE created_at < ?', [$cutoff]);
    $count = (int)q('SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND ip = ? AND created_at >= ?', [$bucket, $ip, $cutoff])->fetchColumn();
    if ($count >= $maxHits) {
        return false;
    }
    q('INSERT INTO rate_limits (bucket, ip, created_at) VALUES (?, ?, ?)', [$bucket, $ip, time()]);
    return true;
}

/* ---------- Sessions, CSRF & Admin Auth ---------- */

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('jkp_sess');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 14,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $isHttps,
    ]);
    session_start();
}

function csrf_token(): string
{
    start_app_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return (string)$_SESSION['csrf'];
}

function verify_csrf(): void
{
    start_app_session();
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? '');
    if (empty($_SESSION['csrf']) || !is_string($sent) || !hash_equals((string)$_SESSION['csrf'], $sent)) {
        json_out(['error' => 'Security token expired. Please refresh the page and try again.'], 403);
    }
}

function has_admin(): bool
{
    return (int)q('SELECT COUNT(*) FROM admins')->fetchColumn() > 0;
}

function current_admin(): ?array
{
    start_app_session();
    $id = $_SESSION['admin_id'] ?? null;
    if (!$id) return null;
    $row = q('SELECT id, email, name, last_login_at FROM admins WHERE id = ?', [(int)$id])->fetch();
    return $row ?: null;
}

function require_admin(): array
{
    $admin = current_admin();
    if (!$admin) {
        json_out(['error' => 'Please sign in to continue.'], 401);
    }
    return $admin;
}

/* ---------- JSON I/O ---------- */

function json_body(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------- Image upload & resize helper (PHP GD) ---------- */

function save_resized_image(string $srcPath, string $destDir, string $baseName, int $maxDim = 1400, int $thumbDim = 640): ?array
{
    if (!is_dir($destDir)) @mkdir($destDir, 0775, true);
    $info = @getimagesize($srcPath);
    if (!$info) return null;
    $mime = $info['mime'] ?? '';
    $src = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($srcPath),
        'image/png'  => @imagecreatefrompng($srcPath),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : null,
        'image/gif'  => @imagecreatefromgif($srcPath),
        default      => null,
    };
    if (!$src) return null;

    // Auto-rotate phone photos based on EXIF orientation if available
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($srcPath);
        $orient = (int)($exif['Orientation'] ?? 1);
        $src = match ($orient) {
            3 => imagerotate($src, 180, 0) ?: $src,
            6 => imagerotate($src, -90, 0) ?: $src,
            8 => imagerotate($src, 90, 0) ?: $src,
            default => $src,
        };
    }

    $w = imagesx($src);
    $h = imagesy($src);

    $writeVariant = function (int $limit, string $fileName, int $quality) use ($src, $w, $h, $destDir): bool {
        $scale = min(1.0, $limit / max(1, $w, $h));
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $ok = imagejpeg($dst, rtrim($destDir, '/') . '/' . $fileName, $quality);
        imagedestroy($dst);
        return $ok;
    };

    $mainFile = $baseName . '.jpg';
    $thumbFile = 'thumb-' . $baseName . '.jpg';
    $okMain = $writeVariant($maxDim, $mainFile, 85);
    $okThumb = $writeVariant($thumbDim, $thumbFile, 80);
    imagedestroy($src);

    if (!$okMain) return null;
    return [
        'filename'   => $mainFile,
        'thumb_file' => $okThumb ? $thumbFile : $mainFile,
    ];
}

function photo_url(array $photo, bool $thumb = false): string
{
    $dir = trim((string)($photo['storage_dir'] ?? 'uploads/gallery'), '/');
    $file = ($thumb && !empty($photo['thumb_file'])) ? $photo['thumb_file'] : $photo['filename'];
    return '/' . $dir . '/' . $file;
}

function delete_photo_files(array $photo): void
{
    $dir = trim((string)($photo['storage_dir'] ?? 'uploads/gallery'), '/');
    // Only allow deleting from known safe gallery directories
    if (!in_array($dir, ['uploads/gallery', 'assets/gallery'], true)) return;
    $files = array_unique(array_filter([$photo['filename'] ?? '', $photo['thumb_file'] ?? '']));
    foreach ($files as $f) {
        $safe = basename($f);
        $full = PUBLIC_ROOT . '/' . $dir . '/' . $safe;
        if (is_file($full)) {
            @unlink($full);
        }
    }
}

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/templates.php';
require_once __DIR__ . '/seo.php';
require_once __DIR__ . '/google_sync.php';
require_once __DIR__ . '/google_auth.php';
require_once __DIR__ . '/pdf.php';
