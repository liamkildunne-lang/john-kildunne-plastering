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
    $ensureCols('admins', [
        'mfa_enabled'       => "INTEGER NOT NULL DEFAULT 0",
        'mfa_secret'        => "TEXT NOT NULL DEFAULT ''",
        'mfa_provider'      => "TEXT NOT NULL DEFAULT ''",
        'mfa_recovery_json' => "TEXT NOT NULL DEFAULT '[]'",
        'mfa_enabled_at'    => "TEXT",
    ]);
    $ensureCols('photos', [
        'before_filename'   => "TEXT NOT NULL DEFAULT ''",
        'before_thumb_file' => "TEXT NOT NULL DEFAULT ''",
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

function photo_before_url(array $photo, bool $thumb = false): string
{
    $file = ($thumb && !empty($photo['before_thumb_file'])) ? (string)$photo['before_thumb_file'] : (string)($photo['before_filename'] ?? '');
    if ($file === '') return '';
    $safe = basename($file);
    $dir = trim((string)($photo['storage_dir'] ?? 'uploads/gallery'), '/');
    if (is_file(PUBLIC_ROOT . '/uploads/gallery/' . $safe)) {
        return '/uploads/gallery/' . $safe;
    }
    return '/' . $dir . '/' . $safe;
}

function delete_photo_before_files(array $photo): void
{
    $dir = trim((string)($photo['storage_dir'] ?? 'uploads/gallery'), '/');
    $dirs = array_unique(array_filter(['uploads/gallery', in_array($dir, ['uploads/gallery', 'assets/gallery'], true) ? $dir : '']));
    $files = array_unique(array_filter([$photo['before_filename'] ?? '', $photo['before_thumb_file'] ?? '']));
    foreach ($files as $f) {
        $safe = basename((string)$f);
        foreach ($dirs as $d) {
            $full = PUBLIC_ROOT . '/' . $d . '/' . $safe;
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }
}

function delete_photo_files(array $photo): void
{
    $dir = trim((string)($photo['storage_dir'] ?? 'uploads/gallery'), '/');
    // Only allow deleting from known safe gallery directories
    if (in_array($dir, ['uploads/gallery', 'assets/gallery'], true)) {
        $files = array_unique(array_filter([$photo['filename'] ?? '', $photo['thumb_file'] ?? '']));
        foreach ($files as $f) {
            $safe = basename((string)$f);
            $full = PUBLIC_ROOT . '/' . $dir . '/' . $safe;
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }
    delete_photo_before_files($photo);
}

function default_faqs(): array
{
    return [
        [
            'q' => 'How long does new plaster take to dry before I can paint?',
            'a' => 'A fresh skim coat over plasterboard or previously painted walls normally turns from dark pink to uniform light matte pink within 5 to 7 days in a well-ventilated room. Always apply a diluted mist coat (roughly 70% matte emulsion to 30% clean water) before your final coats so the paint bonds cleanly.',
        ],
        [
            'q' => 'Can you cover old Artex or textured ceilings?',
            'a' => 'Yes — overboarding or bonding and skimming over Artex is one of our most popular jobs in Thelwall and Warrington. It gives you a crisp, modern, glass-smooth ceiling without messy stripping.',
        ],
        [
            'q' => 'How tidy is the work and do you protect floors and stairs?',
            'a' => 'We pride ourselves on leaving every home clean and tidy. Carpets, wood floors, stairs, handrails, kitchen units, and door frames are fully covered with dust sheets and protective tape before mixing begins, and we clean up thoroughly at the end of each day.',
        ],
        [
            'q' => 'How does booking a quote work?',
            'a' => 'Just fill in the short booking form on this page with your postcode, what needs doing, and a preferred visit date — or ring John directly on 07832 109650. You can even attach a couple of photos from your phone. John will pop round, inspect the walls or ceilings, and send a clear, no-obligation written quote.',
        ],
        [
            'q' => 'Which areas around Thelwall do you cover?',
            'a' => 'Based right in Thelwall (WA4), we cover Grappenhall, Latchford, Stockton Heath, Appleton, Walton, Lymm, Woolston, Birchwood, Padgate, Great Sankey, wider Warrington, Knutsford, and Altrincham.',
        ],
        [
            'q' => 'How do I pay once the work is finished?',
            'a' => 'Once your plastering is complete and you are delighted with the finish, John sends a clear itemised invoice straight to your email with bank transfer details (cash is also accepted).',
        ],
    ];
}

function default_site_content(): array
{
    return [
        'announcement_enabled' => false,
        'announcement_text'    => '',
        'hero' => [
            'eyebrow'       => 'Thelwall • Warrington • Cheshire',
            'headline'      => 'Glass-Smooth Plastering & Rendering Built to Last',
            'lead'          => 'With over 35+ years of hands-on trade experience, John Kildunne delivers immaculate skimming, ceiling overboarding, plasterboarding, and external rendering across Warrington, Lymm, Stockton Heath, and surrounding Cheshire villages — always reliable, honest, and spotless when finished.',
            'cta_primary'   => 'Book a Free Quote Visit',
            'show_call_btn' => true,
        ],
        'sections' => [
            ['id' => 'trust',      'label' => 'Trust Bar',     'visible' => true],
            ['id' => 'services',   'label' => 'Services',      'visible' => true],
            ['id' => 'about',      'label' => 'About John',    'visible' => true],
            ['id' => 'work',       'label' => 'Our Work',      'visible' => true],
            ['id' => 'reviews',    'label' => 'Reviews',       'visible' => true],
            ['id' => 'book-quote', 'label' => 'Book a Quote',  'visible' => true],
            ['id' => 'areas',      'label' => 'Areas Covered', 'visible' => true],
            ['id' => 'faq',        'label' => 'FAQ',           'visible' => true],
        ],
        'headings' => [
            'services' => [
                'kicker'  => 'Plastering & Rendering Services',
                'heading' => 'Every Aspect of Internal & External Plastering',
                'intro'   => 'From a single patch repair or Artex ceiling to full house renovations and exterior silicone render, every job receives the same care and attention to detail.',
            ],
            'work' => [
                'kicker'  => 'Recent Projects',
                'heading' => 'Our Work Gallery',
                'intro'   => 'A selection of finished skimming, vaulted ceilings, renovations, and external rendering. Tap any photo to inspect the finish up close.',
            ],
            'reviews' => [
                'kicker'  => 'Customer Reviews',
                'heading' => 'What Local Homeowners Say',
                'intro'   => 'Known across Thelwall and Warrington for glass-smooth finishes, reliability, and leaving every home spotless.',
            ],
            'book_quote' => [
                'kicker'  => 'Book Online in 60 Seconds',
                'heading' => 'Book a Free Plastering Quote',
                'intro'   => "Tell John what needs doing and pick a preferred time for him to pop round. You'll receive a confirmation email straight away, followed by a clear written quote.",
            ],
            'areas' => [
                'kicker'  => 'Local Coverage',
                'heading' => 'Plastering Across Thelwall, Warrington & Cheshire',
                'intro'   => 'Based in Thelwall (WA4), we regularly work for homeowners, landlords, and local builders across the following towns and villages.',
            ],
            'faq' => [
                'kicker'  => 'Common Questions',
                'heading' => 'Frequently Asked Questions',
                'intro'   => 'Helpful answers about drying times, preparation, Artex ceilings, and booking a free quote with John.',
            ],
        ],
        'about' => [
            'kicker'      => 'About John Kildunne',
            'heading'     => 'Proper Traditional Craftsmanship in Thelwall',
            'badge_title' => 'Local Tradesman You Can Trust',
            'badge_text'  => 'Personal service from first phone call and quote visit straight through to the final trowel pass — never subbed out to strangers.',
            'para1'       => 'Based right in Thelwall (WA4), John Kildunne Plastering has built its reputation on word-of-mouth recommendations across Warrington, Lymm, Stockton Heath, Grappenhall, and Greater Manchester for more than three and a half decades.',
            'para2'       => "Good plastering makes every decorator's job effortless and transforms how light moves across a room. Floors, staircases, kitchens, and woodwork are always carefully sheeted and taped up, schedules are kept honestly, and every job is left tidy at the end of the day.",
            'highlights'  => [
                'On-time arrival & honest updates',
                'Full floor & furniture protection',
                'Clear written quotes & invoices',
                'Domestic & small commercial work',
            ],
        ],
        'services' => [
            [
                'title'         => 'Skimming & Re-Skimming',
                'description'   => 'Mirror-smooth British Gypsum multi-finish plastering over existing walls and ceilings, tired painted rooms, and new plasterboard — ready for your mist coat.',
                'service_value' => 'Skimming & Re-Skimming',
            ],
            [
                'title'         => 'Artex Ceiling Overboarding',
                'description'   => 'Transform dated, textured, or cracked Artex ceilings into crisp, modern flat ceilings cleanly overboarded, taped, and skimmed without the dust of stripping.',
                'service_value' => 'Artex Ceiling Overboarding',
            ],
            [
                'title'         => 'Plasterboarding & Dry Lining',
                'description'   => 'Precision boarding, dot-and-dab, thermal insulated boards, and stud partition prep for extensions, kitchen diners, loft conversions, and media walls.',
                'service_value' => 'Plasterboarding & Dry Lining',
            ],
            [
                'title'         => 'External Rendering',
                'description'   => 'Traditional sand & cement render alongside breathable modern monocouche and silicone render systems with sharp bell-cast beads and window reveals.',
                'service_value' => 'External Rendering',
            ],
            [
                'title'         => 'Full Renovations & Stairwells',
                'description'   => 'Hallways, stairs, landings, bay windows, and whole-house renovations managed neatly in stages so you can keep living comfortably around the work.',
                'service_value' => 'Full Renovation',
            ],
            [
                'title'         => 'Patch Repairs & Blown Plaster',
                'description'   => 'Hacking off hollow or damp-damaged plaster, bonding coats, leak repairs, chased electrical/plumbing fill-ins, and seamless blending into existing walls.',
                'service_value' => 'Patch Repair & Bonding',
            ],
        ],
        'faqs' => default_faqs(),
    ];
}

function get_site_content(): array
{
    $def = default_site_content();
    $raw = trim(get_setting('site_layout_json', ''));
    if ($raw === '') {
        return $def;
    }
    $saved = json_decode($raw, true);
    if (!is_array($saved)) {
        return $def;
    }

    $out = $def;
    $out['announcement_enabled'] = !empty($saved['announcement_enabled']);
    $out['announcement_text'] = trim((string)($saved['announcement_text'] ?? ''));

    if (!empty($saved['hero']) && is_array($saved['hero'])) {
        foreach (['eyebrow', 'headline', 'lead', 'cta_primary'] as $k) {
            if (array_key_exists($k, $saved['hero']) && trim((string)$saved['hero'][$k]) !== '') {
                $out['hero'][$k] = trim((string)$saved['hero'][$k]);
            }
        }
        if (array_key_exists('show_call_btn', $saved['hero'])) {
            $out['hero']['show_call_btn'] = !empty($saved['hero']['show_call_btn']);
        }
    }

    if (!empty($saved['sections']) && is_array($saved['sections'])) {
        $allowed = [];
        foreach ($def['sections'] as $sec) {
            $allowed[$sec['id']] = $sec;
        }
        $merged = [];
        $seen = [];
        foreach ($saved['sections'] as $sec) {
            if (!is_array($sec)) continue;
            $id = (string)($sec['id'] ?? '');
            if (!isset($allowed[$id]) || isset($seen[$id])) continue;
            $seen[$id] = true;
            $merged[] = [
                'id'      => $id,
                'label'   => $allowed[$id]['label'],
                'visible' => !array_key_exists('visible', $sec) || !empty($sec['visible']),
            ];
        }
        foreach ($def['sections'] as $sec) {
            if (!isset($seen[$sec['id']])) {
                $merged[] = $sec;
            }
        }
        if (!empty($merged)) {
            $out['sections'] = $merged;
        }
    }

    if (!empty($saved['headings']) && is_array($saved['headings'])) {
        foreach ($def['headings'] as $hk => $hv) {
            if (!empty($saved['headings'][$hk]) && is_array($saved['headings'][$hk])) {
                foreach (['kicker', 'heading', 'intro'] as $fk) {
                    if (array_key_exists($fk, $saved['headings'][$hk])) {
                        $val = trim((string)$saved['headings'][$hk][$fk]);
                        if ($val !== '') $out['headings'][$hk][$fk] = $val;
                    }
                }
            }
        }
    }

    if (!empty($saved['about']) && is_array($saved['about'])) {
        foreach (['kicker', 'heading', 'badge_title', 'badge_text', 'para1', 'para2'] as $k) {
            if (array_key_exists($k, $saved['about']) && trim((string)$saved['about'][$k]) !== '') {
                $out['about'][$k] = trim((string)$saved['about'][$k]);
            }
        }
        if (!empty($saved['about']['highlights']) && is_array($saved['about']['highlights'])) {
            $hl = array_values(array_filter(array_map(fn($x) => trim((string)$x), $saved['about']['highlights'])));
            if (!empty($hl)) {
                $out['about']['highlights'] = $hl;
            }
        }
    }

    if (array_key_exists('services', $saved) && is_array($saved['services'])) {
        $svcs = [];
        foreach ($saved['services'] as $sv) {
            if (!is_array($sv)) continue;
            $title = trim((string)($sv['title'] ?? ''));
            $desc = trim((string)($sv['description'] ?? ''));
            if ($title === '') continue;
            $svcs[] = [
                'title'         => $title,
                'description'   => $desc,
                'service_value' => trim((string)($sv['service_value'] ?? $title)) ?: $title,
            ];
        }
        if (!empty($svcs)) {
            $out['services'] = $svcs;
        }
    }

    if (array_key_exists('faqs', $saved) && is_array($saved['faqs'])) {
        $faqs = [];
        foreach ($saved['faqs'] as $f) {
            if (!is_array($f)) continue;
            $q = trim((string)($f['q'] ?? ''));
            $a = trim((string)($f['a'] ?? ''));
            if ($q === '' || $a === '') continue;
            $faqs[] = ['q' => $q, 'a' => $a];
        }
        if (!empty($faqs)) {
            $out['faqs'] = $faqs;
        }
    }

    return $out;
}

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/templates.php';
require_once __DIR__ . '/seo.php';
require_once __DIR__ . '/google_sync.php';
require_once __DIR__ . '/google_auth.php';
require_once __DIR__ . '/mfa.php';
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/pdf.php';
