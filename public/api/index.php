<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$route = preg_replace('#^/api/?#', '', $uriPath);
$route = trim((string)$route, '/');

// Support query fallback for convenience
if ($route === '' && isset($_GET['r'])) {
    $route = trim((string)$_GET['r'], '/');
}

/* ---------- Helper functions for quote & invoice totals ---------- */

function compute_items(array $rawItems, float $vatRate): array
{
    $items = [];
    $sub = 0.0;
    foreach ($rawItems as $i => $it) {
        $desc = trim((string)($it['description'] ?? ''));
        if ($desc === '') continue;
        $qty = max(0, (float)($it['qty'] ?? 1));
        $unit = trim((string)($it['unit'] ?? 'item')) ?: 'item';
        $rate = max(0, (float)($it['unit_rate'] ?? $it['rate'] ?? 0));
        $line = round($qty * $rate, 2);
        $sub += $line;
        $items[] = [
            'description' => $desc,
            'qty'         => $qty,
            'unit'        => $unit,
            'unit_rate'   => $rate,
            'line_total'  => $line,
            'sort_order'  => $i + 1,
        ];
    }
    $sub = round($sub, 2);
    $vatAmt = round($sub * ($vatRate / 100), 2);
    $total = round($sub + $vatAmt, 2);
    return ['items' => $items, 'subtotal' => $sub, 'vat_rate' => $vatRate, 'vat_amount' => $vatAmt, 'total' => $total];
}

function hydrate_quote(array $row): array
{
    $row['items'] = q('SELECT * FROM quote_items WHERE quote_id = ? ORDER BY sort_order, id', [$row['id']])->fetchAll();
    $row['view_url'] = base_url() . '/view.php?type=quote&token=' . urlencode($row['token']);
    $row['pdf_url'] = base_url() . '/api/pdf?type=quote&token=' . urlencode($row['token']);
    $bid = !empty($row['booking_id']) ? (int)$row['booking_id'] : null;
    $before = get_job_photos($bid, (int)$row['id'], 'before');
    if ($bid) {
        $bk = q('SELECT photos_json FROM bookings WHERE id = ?', [$bid])->fetch();
        if ($bk) {
            foreach ((json_decode((string)$bk['photos_json'], true) ?: []) as $legacyUrl) {
                $before[] = ['id' => 0, 'phase' => 'before', 'url' => $legacyUrl, 'thumb_url' => $legacyUrl, 'caption' => 'Customer quote photo', 'legacy' => true];
            }
        }
    }
    $row['before_photos'] = $before;
    $row['after_photos'] = get_job_photos($bid, (int)$row['id'], 'after');
    $inv = q('SELECT id, invoice_number, status, total, amount_paid FROM invoices WHERE quote_id = ? ORDER BY id DESC LIMIT 1', [$row['id']])->fetch();
    $row['invoice_id'] = $inv ? (int)$inv['id'] : null;
    $row['invoice_number'] = $inv ? (string)$inv['invoice_number'] : null;
    return $row;
}

function enrich_booking(array $b): array
{
    $bid = (int)$b['id'];
    $b['photos'] = json_decode((string)($b['photos_json'] ?? '[]'), true) ?: [];
    $before = [];
    foreach ($b['photos'] as $legacyUrl) {
        $before[] = ['id' => 0, 'phase' => 'before', 'url' => $legacyUrl, 'thumb_url' => $legacyUrl, 'caption' => 'Customer upload', 'legacy' => true];
    }
    foreach (get_job_photos($bid, null, 'before') as $jp) {
        $before[] = $jp;
    }
    $b['before_photos'] = $before;
    $b['after_photos'] = get_job_photos($bid, null, 'after');
    $b['whatsapp_url'] = whatsapp_url((string)$b['phone'], "Hi {$b['customer_name']}, it's John Kildunne Plastering regarding your quote request ({$b['ref']}).");
    $lq = q('SELECT id, quote_number, total, status, token FROM quotes WHERE booking_id = ? ORDER BY id DESC LIMIT 1', [$bid])->fetch();
    $b['latest_quote_id'] = $lq ? (int)$lq['id'] : null;
    $b['latest_quote_number'] = $lq ? $lq['quote_number'] : null;
    $b['latest_quote_total'] = $lq ? (float)$lq['total'] : 0.0;
    $li = q('SELECT id, invoice_number, total, amount_paid, status FROM invoices WHERE booking_id = ? ORDER BY id DESC LIMIT 1', [$bid])->fetch();
    $b['latest_invoice_id'] = $li ? (int)$li['id'] : null;
    $b['latest_invoice_number'] = $li ? $li['invoice_number'] : null;
    $b['latest_invoice_balance'] = $li ? max(0.0, round((float)$li['total'] - (float)$li['amount_paid'], 2)) : 0.0;
    return $b;
}

function hydrate_invoice(array $row): array
{
    $row['items'] = q('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order, id', [$row['id']])->fetchAll();
    $row['payments'] = q('SELECT * FROM invoice_payments WHERE invoice_id = ? ORDER BY paid_date DESC, id DESC', [$row['id']])->fetchAll();
    $paid = round(array_reduce($row['payments'], fn($acc, $p) => $acc + (float)$p['amount'], 0.0), 2);
    $row['amount_paid'] = $paid;
    $row['balance'] = max(0.0, round((float)$row['total'] - $paid, 2));
    if ($row['balance'] <= 0.004 && (float)$row['total'] > 0) {
        $row['computed_status'] = 'paid';
    } elseif ($row['due_date'] !== '' && $row['due_date'] < date('Y-m-d') && $row['balance'] > 0.004) {
        $row['computed_status'] = 'overdue';
    } elseif ($paid > 0) {
        $row['computed_status'] = 'part_paid';
    } else {
        $row['computed_status'] = $row['status'] === 'sent' ? 'unpaid' : 'draft';
    }
    $row['view_url'] = base_url() . '/view.php?type=invoice&token=' . urlencode($row['token']);
    $row['pdf_url'] = base_url() . '/api/pdf?type=invoice&token=' . urlencode($row['token']);
    $row['quote_number'] = null;
    if (!empty($row['quote_id'])) {
        $qn = q('SELECT quote_number FROM quotes WHERE id = ?', [$row['quote_id']])->fetchColumn();
        if ($qn !== false) $row['quote_number'] = (string)$qn;
    }
    return $row;
}

function hydrate_photo(array $p): array
{
    $p['url'] = photo_url($p, false);
    $p['thumb_url'] = photo_url($p, true);
    $p['before_url'] = photo_before_url($p, false);
    $p['before_thumb_url'] = photo_before_url($p, true);
    $p['has_before'] = !empty($p['before_filename']);
    return $p;
}

function recalc_invoice_paid(int $invoiceId): void
{
    $inv = q('SELECT total, status, paid_at FROM invoices WHERE id = ?', [$invoiceId])->fetch();
    if (!$inv) return;
    $paid = round((float)q('SELECT COALESCE(SUM(amount), 0) FROM invoice_payments WHERE invoice_id = ?', [$invoiceId])->fetchColumn(), 2);
    $total = (float)$inv['total'];
    $status = $inv['status'];
    $paidAt = $inv['paid_at'];
    if ($paid >= $total - 0.004 && $total > 0) {
        $status = 'paid';
        $paidAt = $paidAt ?: date('c');
    } elseif ($paid > 0) {
        $status = 'part_paid';
        $paidAt = null;
    } elseif ($status === 'paid' || $status === 'part_paid') {
        $status = 'sent';
        $paidAt = null;
    }
    q('UPDATE invoices SET amount_paid = ?, status = ?, paid_at = ?, updated_at = ? WHERE id = ?', [$paid, $status, $paidAt, date('c'), $invoiceId]);
}

/* ---------- Public Routes ---------- */

try {
    // 1. Customer Quote Booking Submission
    if ($route === 'book-quote' && $method === 'POST') {
        // Honeypot check
        if (!empty($_POST['website_url'])) {
            json_out(['ok' => true, 'ref' => 'JKP-OK']);
        }
        if (!check_rate_limit('book_quote', 8, 3600)) {
            json_out(['error' => 'Too many requests from your connection. Please call John directly on ' . get_setting('phone', '07832 109650') . '.'], 429);
        }

        $name = trim((string)($_POST['customer_name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $postcode = strtoupper(trim((string)($_POST['postcode'] ?? '')));
        $service = trim((string)($_POST['service_type'] ?? 'Skimming & Re-Skimming'));
        $scope = trim((string)($_POST['room_scope'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $prefDate = trim((string)($_POST['preferred_date'] ?? ''));
        $prefSlot = trim((string)($_POST['preferred_slot'] ?? 'Flexible'));
        $altDate = trim((string)($_POST['alt_date'] ?? ''));

        if ($name === '' || mb_strlen($name) < 2) json_out(['error' => 'Please enter your name.'], 422);
        if ($phone === '' || strlen(preg_replace('/\D/', '', $phone) ?? '') < 7) json_out(['error' => 'Please enter a valid phone number so John can contact you.'], 422);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(['error' => 'Please enter a valid email address (used for your quote and invoice).'], 422);
        if ($postcode === '' && $address === '') json_out(['error' => 'Please enter your postcode or area so John knows where the job is.'], 422);

        // Save up to 4 optional job photos
        $savedPhotos = [];
        $destDir = PUBLIC_ROOT . '/uploads/bookings';
        if (!empty($_FILES['photos']['name']) && is_array($_FILES['photos']['name'])) {
            $count = min(4, count($_FILES['photos']['name']));
            for ($i = 0; $i < $count; $i++) {
                if (($_FILES['photos']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                if (($_FILES['photos']['size'][$i] ?? 0) > 12 * 1024 * 1024) continue;
                $tmp = $_FILES['photos']['tmp_name'][$i];
                $base = 'bk-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));
                $res = save_resized_image($tmp, $destDir, $base, 1280, 480);
                if ($res) {
                    $savedPhotos[] = '/uploads/bookings/' . $res['filename'];
                }
            }
        }

        $ref = next_ref('booking_prefix', 'next_booking_num', 'JKP-');
        $now = date('c');
        $custId = upsert_customer($name, $phone, $email, $address, $postcode);
        q(
            'INSERT INTO bookings (ref, customer_name, phone, email, address, postcode, service_type, room_scope, description, preferred_date, preferred_slot, alt_date, customer_id, photos_json, status, source, ip_address, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ref, $name, $phone, $email, $address, $postcode, $service, $scope, $desc, $prefDate, $prefSlot, $altDate, $custId, json_encode($savedPhotos), 'new', 'website', client_ip(), $now, $now]
        );
        $booking = q('SELECT * FROM bookings WHERE ref = ?', [$ref])->fetch();
        send_booking_emails($booking);

        json_out([
            'ok' => true,
            'ref' => $ref,
            'message' => 'Thank you! Your quote request has been received. John will be in touch shortly to confirm your visit.',
        ], 201);
    }

    // 2. Customer Accepts Quote Online
    if ($route === 'quote/accept' && $method === 'POST') {
        $in = json_body();
        $token = trim((string)($in['token'] ?? ''));
        $byName = trim((string)($in['name'] ?? ''));
        if ($token === '') json_out(['error' => 'Missing quote token.'], 400);
        $quote = q('SELECT * FROM quotes WHERE token = ?', [$token])->fetch();
        if (!$quote) json_out(['error' => 'Quote not found.'], 404);
        if ($quote['status'] === 'accepted') json_out(['ok' => true, 'already' => true]);

        $now = date('c');
        $by = $byName !== '' ? $byName : $quote['customer_name'];
        q('UPDATE quotes SET status = ?, accepted_at = ?, accepted_by = ?, updated_at = ? WHERE id = ?', ['accepted', $now, $by, $now, $quote['id']]);
        if (!empty($quote['booking_id'])) {
            q('UPDATE bookings SET status = ?, updated_at = ? WHERE id = ?', ['booked', $now, $quote['booking_id']]);
        }

        // Notify John
        $adminEmail = get_setting('email', 'Johnkildunne@gmail.com');
        $body = '<p><strong>' . h($by) . '</strong> has accepted quote <strong>' . h($quote['quote_number']) . '</strong> (' . money((float)$quote['total']) . ') online.</p>';
        send_mail($adminEmail, "Quote Accepted: {$quote['quote_number']} — {$quote['customer_name']}", "$by accepted quote {$quote['quote_number']} (" . money((float)$quote['total']) . ") online.", email_shell('Quote Accepted!', $body, 'Open Admin Portal', base_url() . '/admin/#quotes'));

        json_out(['ok' => true, 'accepted_at' => $now, 'accepted_by' => $by]);
    }

    // 3. Dynamic sitemap.xml
    if ($route === 'sitemap.xml' && $method === 'GET') {
        header('Content-Type: application/xml; charset=utf-8');
        $base = base_url();
        $lastmod = date('Y-m-d');
        echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        echo "  <url><loc>" . h($base . '/') . "</loc><lastmod>$lastmod</lastmod><changefreq>weekly</changefreq><priority>1.0</priority></url>\n";
        echo "</urlset>\n";
        exit;
    }

    // 3b. Direct A4 PDF download for Quotes & Invoices (accessible by unguessable token)
    if ($route === 'pdf' && $method === 'GET') {
        $type = ($_GET['type'] ?? '') === 'quote' ? 'quote' : 'invoice';
        $token = trim((string)($_GET['token'] ?? ''));
        if ($token === '') json_out(['error' => 'Missing document token.'], 400);

        $payments = [];
        if ($type === 'quote') {
            $doc = q('SELECT * FROM quotes WHERE token = ?', [$token])->fetch();
            if (!$doc) json_out(['error' => 'Quote not found.'], 404);
            $items = q('SELECT * FROM quote_items WHERE quote_id = ? ORDER BY sort_order, id', [$doc['id']])->fetchAll();
            $docNum = $doc['quote_number'];
        } else {
            $doc = q('SELECT * FROM invoices WHERE token = ?', [$token])->fetch();
            if (!$doc) json_out(['error' => 'Invoice not found.'], 404);
            $items = q('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order, id', [$doc['id']])->fetchAll();
            $payments = q('SELECT * FROM invoice_payments WHERE invoice_id = ? ORDER BY paid_date DESC, id DESC', [$doc['id']])->fetchAll();
            $docNum = $doc['invoice_number'];
        }

        $pdfBytes = render_document_pdf($type, $doc, $items, $payments, all_settings());
        $slugName = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', (string)$doc['customer_name']), '-');
        $fileName = ucfirst($type) . '-' . $docNum . ($slugName !== '' ? "-$slugName" : '') . '.pdf';
        $disp = !empty($_GET['inline']) ? 'inline' : 'attachment';

        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disp . '; filename="' . $fileName . '"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('Cache-Control: private, no-store');
        echo $pdfBytes;
        exit;
    }

    // 4. Auth status / Setup / Login / Google OAuth / Logout
    if ($route === 'auth/status' && $method === 'GET') {
        $admin = current_admin();
        $pending = $admin === null ? mfa_pending_admin() : null;
        $g = google_oauth_config();
        json_out([
            'has_admin' => has_admin(),
            'authenticated' => $admin !== null,
            'admin' => $admin,
            'mfa_pending' => $pending !== null,
            'mfa_pending_email' => $pending ? (string)$pending['email'] : '',
            'mfa_pending_provider' => $pending ? (string)($pending['mfa_provider'] ?? '') : '',
            'csrf' => csrf_token(),
            'default_email' => get_setting('email', 'Johnkildunne@gmail.com'),
            'google_oauth_enabled' => $g['enabled'],
            'google_redirect_uri' => $g['redirect_uri'],
        ]);
    }

    if ($route === 'auth/google' && $method === 'GET') {
        $g = google_oauth_config();
        if (!$g['enabled']) {
            header('Location: /admin/?auth_error=not_configured', true, 302);
            exit;
        }
        $isApp = !empty($_GET['app']);
        header('Location: ' . google_oauth_authorize_url($isApp), true, 302);
        exit;
    }

    if ($route === 'auth/google/callback' && $method === 'GET') {
        if (!empty($_GET['error'])) {
            header('Location: /admin/?auth_error=cancelled', true, 302);
            exit;
        }
        $code = trim((string)($_GET['code'] ?? ''));
        $state = trim((string)($_GET['state'] ?? ''));
        try {
            $res = google_oauth_handle_callback($code, $state);
            if (!empty($res['is_app']) && !empty($res['app_token'])) {
                header('Content-Type: text/html; charset=utf-8');
                echo render_app_handoff_page('jkpadmin://auth?token=' . rawurlencode((string)$res['app_token']), (string)($res['admin']['name'] ?? 'John Kildunne'));
                exit;
            }
            header('Location: /admin/', true, 302);
            exit;
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            if ($msg === 'invalid_state') {
                $err = 'invalid_state';
            } elseif (str_starts_with($msg, 'not_authorized:')) {
                $err = 'not_authorized';
            } elseif ($msg === 'not_configured') {
                $err = 'not_configured';
            } else {
                $err = 'oauth_failed';
            }
            header('Location: /admin/?auth_error=' . $err, true, 302);
            exit;
        }
    }

    if ($route === 'auth/app-exchange' && $method === 'GET') {
        $token = trim((string)($_GET['token'] ?? ''));
        $now = time();
        q('DELETE FROM app_login_tokens WHERE expires_at < ?', [$now]);
        $row = $token !== '' ? q('SELECT token, admin_id, expires_at FROM app_login_tokens WHERE token = ?', [$token])->fetch() : null;
        if (!$row || (int)$row['expires_at'] < $now) {
            header('Location: /app/index.html?auth_error=invalid_state', true, 302);
            exit;
        }
        q('DELETE FROM app_login_tokens WHERE token = ?', [$token]);
        $adminRow = q('SELECT * FROM admins WHERE id = ?', [(int)$row['admin_id']])->fetch();
        if (!$adminRow) {
            header('Location: /app/index.html?auth_error=invalid_state', true, 302);
            exit;
        }
        complete_admin_login($adminRow, true);
        header('Location: /app/index.html', true, 302);
        exit;
    }

    if ($route === 'auth/setup' && $method === 'POST') {
        if (has_admin()) json_out(['error' => 'Admin account is already set up. Please sign in.'], 409);
        $in = json_body();
        $email = trim((string)($in['email'] ?? get_setting('email', 'Johnkildunne@gmail.com')));
        $name = trim((string)($in['name'] ?? 'John Kildunne'));
        $pass = (string)($in['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(['error' => 'Please enter a valid email address.'], 422);
        if (strlen($pass) < 8) json_out(['error' => 'Password must be at least 8 characters long.'], 422);

        $hash = password_hash($pass, PASSWORD_DEFAULT);
        q('INSERT INTO admins (email, name, password_hash, created_at, last_login_at) VALUES (?, ?, ?, ?, ?)', [$email, $name, $hash, date('c'), date('c')]);
        $id = (int)db()->lastInsertId();
        start_app_session();
        session_regenerate_id(true);
        $_SESSION['admin_id'] = $id;
        json_out(['ok' => true, 'csrf' => csrf_token(), 'admin' => ['id' => $id, 'email' => $email, 'name' => $name]]);
    }

    if ($route === 'auth/login' && $method === 'POST') {
        if (!check_rate_limit('admin_login', 12, 900)) {
            json_out(['error' => 'Too many login attempts. Please wait 15 minutes and try again.'], 429);
        }
        $in = json_body();
        $email = trim((string)($in['email'] ?? ''));
        $pass = (string)($in['password'] ?? '');
        $admin = q('SELECT * FROM admins WHERE email = ?', [$email])->fetch();
        if (!$admin || !password_verify($pass, (string)$admin['password_hash'])) {
            json_out(['error' => 'Incorrect email or password.'], 401);
        }
        $loginRes = complete_admin_login($admin, true);
        if (!empty($loginRes['mfa_required'])) {
            json_out([
                'ok' => true,
                'mfa_required' => true,
                'email' => (string)$admin['email'],
                'mfa_provider' => (string)($admin['mfa_provider'] ?? ''),
                'csrf' => csrf_token(),
            ]);
        }
        json_out([
            'ok' => true,
            'mfa_required' => false,
            'csrf' => csrf_token(),
            'admin' => ['id' => (int)$admin['id'], 'email' => $admin['email'], 'name' => $admin['name']],
        ]);
    }

    if ($route === 'auth/mfa/verify' && $method === 'POST') {
        if (!check_rate_limit('mfa_verify', 10, 900)) {
            json_out(['error' => 'Too many verification attempts. Please wait 15 minutes and try again.'], 429);
        }
        $pending = mfa_pending_admin();
        if (!$pending) {
            json_out(['error' => 'Your sign-in session expired. Please sign in again.'], 401);
        }
        $in = json_body();
        $code = trim((string)($in['code'] ?? ''));
        $trustDevice = !empty($in['trust_device']);
        $adminId = (int)$pending['id'];

        $usedRecovery = false;
        $valid = mfa_verify_totp((string)$pending['mfa_secret'], $code, 1);
        if (!$valid) {
            $valid = mfa_verify_and_consume_recovery($adminId, $code);
            if ($valid) $usedRecovery = true;
        }
        if (!$valid) {
            json_out(['error' => 'Invalid 6-digit authenticator or recovery code. Check the time on your phone and try again.'], 401);
        }
        if ($trustDevice) {
            mfa_trust_this_device($adminId, 30);
        }
        complete_admin_login($pending, false);
        json_out([
            'ok' => true,
            'used_recovery' => $usedRecovery,
            'csrf' => csrf_token(),
            'admin' => ['id' => $adminId, 'email' => $pending['email'], 'name' => $pending['name']],
        ]);
    }

    if ($route === 'auth/mfa/cancel' && $method === 'POST') {
        start_app_session();
        unset($_SESSION['mfa_pending_admin_id'], $_SESSION['mfa_pending_at']);
        json_out(['ok' => true]);
    }

    if ($route === 'auth/logout' && $method === 'POST') {
        start_app_session();
        $_SESSION = [];
        session_destroy();
        json_out(['ok' => true]);
    }

    /* ---------- Protected Admin Routes ---------- */

    if (str_starts_with($route, 'admin/')) {
        $admin = require_admin();
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            verify_csrf();
        }

        // MFA Setup & Management (Google Authenticator / Microsoft Authenticator)
        if ($route === 'admin/mfa/status' && $method === 'GET') {
            $row = q('SELECT * FROM admins WHERE id = ?', [(int)$admin['id']])->fetch();
            json_out([
                'mfa_enabled' => !empty($row['mfa_enabled']),
                'mfa_provider' => (string)($row['mfa_provider'] ?? ''),
                'mfa_enabled_at' => $row['mfa_enabled_at'] ?? null,
                'recovery_remaining' => mfa_recovery_count($row ?: []),
                'trusted_devices' => mfa_trusted_device_count((int)$admin['id']),
            ]);
        }

        if ($route === 'admin/mfa/setup' && $method === 'POST') {
            $in = json_body();
            $provider = strtolower(trim((string)($in['provider'] ?? 'google')));
            if (!in_array($provider, ['google', 'microsoft'], true)) $provider = 'google';
            $secret = mfa_generate_secret(20);
            start_app_session();
            $_SESSION['mfa_setup_secret'] = $secret;
            $_SESSION['mfa_setup_provider'] = $provider;
            $uri = mfa_otpauth_uri((string)$admin['email'], $secret, 'John Kildunne Plastering');
            json_out([
                'ok' => true,
                'provider' => $provider,
                'secret' => $secret,
                'formatted_secret' => mfa_format_secret($secret),
                'otpauth_uri' => $uri,
                'qr_svg' => qr_svg($uri, 5, 4),
            ]);
        }

        if ($route === 'admin/mfa/enable' && $method === 'POST') {
            $in = json_body();
            $code = trim((string)($in['code'] ?? ''));
            start_app_session();
            $secret = (string)($_SESSION['mfa_setup_secret'] ?? '');
            $provider = (string)($_SESSION['mfa_setup_provider'] ?? 'google');
            if ($secret === '') {
                json_out(['error' => 'No active MFA setup found. Click Set up again.'], 422);
            }
            if (!mfa_verify_totp($secret, $code, 1)) {
                json_out(['error' => 'That 6-digit code did not match. Enter the latest code shown in your Authenticator app.'], 422);
            }
            $recovery = mfa_generate_recovery_codes(8);
            $adminId = (int)$admin['id'];
            q(
                'UPDATE admins SET mfa_enabled = 1, mfa_secret = ?, mfa_provider = ?, mfa_recovery_json = ?, mfa_enabled_at = ? WHERE id = ?',
                [$secret, $provider, json_encode($recovery['hashes']), date('c'), $adminId]
            );
            unset($_SESSION['mfa_setup_secret'], $_SESSION['mfa_setup_provider']);
            mfa_trust_this_device($adminId, 30);
            json_out([
                'ok' => true,
                'provider' => $provider,
                'recovery_codes' => $recovery['plain'],
            ]);
        }

        if (($route === 'admin/mfa/disable' || $route === 'admin/mfa/recovery') && $method === 'POST') {
            $in = json_body();
            $adminId = (int)$admin['id'];
            $row = q('SELECT * FROM admins WHERE id = ?', [$adminId])->fetch();
            $code = trim((string)($in['code'] ?? ''));
            $password = (string)($in['password'] ?? '');
            $verified = false;
            if ($code !== '' && !empty($row['mfa_secret'])) {
                $verified = mfa_verify_totp((string)$row['mfa_secret'], $code, 1);
            }
            if (!$verified && $password !== '') {
                $verified = password_verify($password, (string)$row['password_hash']);
            }
            if (!$verified) {
                json_out(['error' => 'Enter a valid 6-digit Authenticator code or your current password to confirm.'], 403);
            }
            if ($route === 'admin/mfa/disable') {
                q("UPDATE admins SET mfa_enabled = 0, mfa_secret = '', mfa_provider = '', mfa_recovery_json = '[]', mfa_enabled_at = NULL WHERE id = ?", [$adminId]);
                mfa_revoke_trusted_devices($adminId);
                json_out(['ok' => true]);
            }
            $recovery = mfa_generate_recovery_codes(8);
            q('UPDATE admins SET mfa_recovery_json = ? WHERE id = ?', [json_encode($recovery['hashes']), $adminId]);
            json_out(['ok' => true, 'recovery_codes' => $recovery['plain']]);
        }

        if ($route === 'admin/mfa/revoke-devices' && $method === 'POST') {
            mfa_revoke_trusted_devices((int)$admin['id']);
            json_out(['ok' => true]);
        }

        // Website Editor (reorder/show-hide sections, edit copy, services, FAQs, announcement)
        if ($route === 'admin/website' && $method === 'GET') {
            json_out(['content' => get_site_content(), 'defaults' => default_site_content()]);
        }
        if ($route === 'admin/website' && $method === 'POST') {
            $in = json_body();
            if (!is_array($in)) json_out(['error' => 'Invalid website content payload.'], 422);
            set_setting('site_layout_json', json_encode($in, JSON_UNESCAPED_UNICODE));
            json_out(['ok' => true, 'content' => get_site_content()]);
        }
        if ($route === 'admin/website/reset' && $method === 'POST') {
            set_setting('site_layout_json', '');
            json_out(['ok' => true, 'content' => get_site_content()]);
        }

        // Dashboard Overview
        if ($route === 'admin/dashboard' && $method === 'GET') {
            $monthStart = date('Y-m-01');
            $newBookings = (int)q("SELECT COUNT(*) FROM bookings WHERE status = 'new'")->fetchColumn();
            $visitBookings = (int)q("SELECT COUNT(*) FROM bookings WHERE status = 'visit_booked'")->fetchColumn();
            $openQuotes = (int)q("SELECT COUNT(*) FROM quotes WHERE status IN ('draft','sent')")->fetchColumn();
            $openQuotesVal = (float)q("SELECT COALESCE(SUM(total), 0) FROM quotes WHERE status IN ('draft','sent')")->fetchColumn();

            $unpaidInvoices = q("SELECT id, total, amount_paid, due_date, status FROM invoices WHERE status != 'paid'")->fetchAll();
            $owedTotal = 0.0;
            $overdueTotal = 0.0;
            $overdueCount = 0;
            $today = date('Y-m-d');
            foreach ($unpaidInvoices as $inv) {
                $bal = max(0.0, (float)$inv['total'] - (float)$inv['amount_paid']);
                if ($bal <= 0.004) continue;
                $owedTotal += $bal;
                if ($inv['due_date'] !== '' && $inv['due_date'] < $today) {
                    $overdueTotal += $bal;
                    $overdueCount++;
                }
            }
            $paidThisMonth = (float)q('SELECT COALESCE(SUM(amount), 0) FROM invoice_payments WHERE paid_date >= ?', [$monthStart])->fetchColumn();
            $recentBookings = q("SELECT * FROM bookings WHERE status NOT IN ('archived','paid') ORDER BY CASE status WHEN 'new' THEN 0 WHEN 'visit_booked' THEN 1 WHEN 'quoted' THEN 2 WHEN 'booked' THEN 3 ELSE 4 END, created_at DESC LIMIT 10")->fetchAll();
            $recentBookings = array_map('enrich_booking', $recentBookings);
            $photosCount = (int)q('SELECT COUNT(*) FROM photos WHERE is_visible = 1')->fetchColumn();
            $samplePhotos = (int)q("SELECT COUNT(*) FROM photos WHERE source = 'sample'")->fetchColumn();
            $mailPassSet = trim(mail_config()['smtp_pass']) !== '';

            json_out([
                'stats' => [
                    'new_bookings'    => $newBookings,
                    'visits_booked'   => $visitBookings,
                    'open_quotes'     => $openQuotes,
                    'open_quotes_val' => round($openQuotesVal, 2),
                    'owed_total'      => round($owedTotal, 2),
                    'overdue_total'   => round($overdueTotal, 2),
                    'overdue_count'   => $overdueCount,
                    'paid_this_month' => round($paidThisMonth, 2),
                    'photos_visible'  => $photosCount,
                    'sample_photos'   => $samplePhotos,
                ],
                'recent_bookings' => $recentBookings,
                'mail_configured' => $mailPassSet,
                'google_configured' => trim(get_setting('google_api_key')) !== '',
            ]);
        }

        // Interactive Reports & Slicers dataset
        if ($route === 'admin/reports' && $method === 'GET') {
            $today = date('Y-m-d');
            $bookings = q('SELECT id, ref, customer_name, service_type, work_date, preferred_date, quoted_amount, status, created_at FROM bookings ORDER BY created_at DESC')->fetchAll();
            $quotes = q('SELECT id, quote_number, booking_id, customer_name, job_title, issue_date, valid_until, work_date, total, status, accepted_at, created_at FROM quotes ORDER BY issue_date DESC, id DESC')->fetchAll();
            $invoices = q('SELECT id, invoice_number, booking_id, quote_id, token, customer_name, customer_email, customer_phone, job_title, issue_date, due_date, subtotal, vat_amount, total, amount_paid, status, paid_at, created_at FROM invoices ORDER BY issue_date DESC, id DESC')->fetchAll();
            $payments = q('SELECT id, invoice_id, amount, method, paid_date, reference, created_at FROM invoice_payments ORDER BY paid_date DESC, id DESC')->fetchAll();

            $bookingService = [];
            $servicesSet = [];
            $customersSet = [];
            foreach ($bookings as $bk) {
                $svc = trim((string)($bk['service_type'] ?? '')) ?: 'Plastering';
                $bookingService[(int)$bk['id']] = $svc;
                $servicesSet[$svc] = true;
                $cn = trim((string)($bk['customer_name'] ?? ''));
                if ($cn !== '') $customersSet[$cn] = true;
            }

            $quoteBooking = [];
            foreach ($quotes as &$qr) {
                $bid = (int)($qr['booking_id'] ?? 0);
                if ($bid > 0) $quoteBooking[(int)$qr['id']] = $bid;
                $qr['service_type'] = $bid > 0 && isset($bookingService[$bid]) ? $bookingService[$bid] : 'Plastering';
                $qr['total'] = round((float)$qr['total'], 2);
                $servicesSet[$qr['service_type']] = true;
                $cn = trim((string)($qr['customer_name'] ?? ''));
                if ($cn !== '') $customersSet[$cn] = true;
            }
            unset($qr);

            $payMethodsByInv = [];
            foreach ($payments as $p) {
                $iid = (int)$p['invoice_id'];
                $m = trim((string)$p['method']) ?: 'Bank transfer';
                $payMethodsByInv[$iid][$m] = true;
            }

            $invById = [];
            foreach ($invoices as &$inv) {
                $iid = (int)$inv['id'];
                $bid = (int)($inv['booking_id'] ?? 0);
                if ($bid <= 0 && !empty($inv['quote_id']) && isset($quoteBooking[(int)$inv['quote_id']])) {
                    $bid = $quoteBooking[(int)$inv['quote_id']];
                }
                $svc = $bid > 0 && isset($bookingService[$bid]) ? $bookingService[$bid] : 'Plastering';
                $total = round((float)$inv['total'], 2);
                $paid = round((float)$inv['amount_paid'], 2);
                $bal = round(max(0.0, $total - $paid), 2);
                if ($bal <= 0.004) {
                    $compStatus = 'paid';
                } elseif (!empty($inv['due_date']) && $inv['due_date'] < $today) {
                    $compStatus = 'overdue';
                } elseif ($paid > 0.004) {
                    $compStatus = 'part_paid';
                } else {
                    $compStatus = 'unpaid';
                }

                $inv['service_type'] = $svc;
                $inv['total'] = $total;
                $inv['amount_paid'] = $paid;
                $inv['balance'] = $bal;
                $inv['computed_status'] = $compStatus;
                $inv['payment_methods'] = array_keys($payMethodsByInv[$iid] ?? []);
                $inv['view_url'] = '/view.php?type=invoice&token=' . rawurlencode((string)$inv['token']);
                $inv['pdf_url'] = '/api/pdf?type=invoice&token=' . rawurlencode((string)$inv['token']);

                $servicesSet[$svc] = true;
                $cn = trim((string)($inv['customer_name'] ?? ''));
                if ($cn !== '') $customersSet[$cn] = true;
                $invById[$iid] = $inv;
            }
            unset($inv);

            foreach ($payments as &$p) {
                $inv = $invById[(int)$p['invoice_id']] ?? null;
                $p['amount'] = round((float)$p['amount'], 2);
                $p['invoice_number'] = $inv ? $inv['invoice_number'] : '';
                $p['customer_name'] = $inv ? $inv['customer_name'] : '';
                $p['service_type'] = $inv ? $inv['service_type'] : 'Plastering';
            }
            unset($p);

            $services = array_keys($servicesSet);
            natcasesort($services);
            $customerNames = array_keys($customersSet);
            natcasesort($customerNames);

            json_out([
                'bookings' => $bookings,
                'quotes' => $quotes,
                'invoices' => $invoices,
                'payments' => $payments,
                'services' => array_values($services),
                'customers' => array_values($customerNames),
                'today' => $today,
            ]);
        }

        // Customers Contacts Directory
        if ($route === 'admin/customers' && $method === 'GET') {
            // Auto-backfill customers from existing bookings, quotes, and invoices if missing
            foreach (q('SELECT customer_name, phone, email, address, postcode FROM bookings')->fetchAll() as $bk) {
                upsert_customer((string)$bk['customer_name'], (string)$bk['phone'], (string)$bk['email'], (string)$bk['address'], (string)$bk['postcode']);
            }
            foreach (q('SELECT customer_name, customer_phone, customer_email, customer_addr FROM quotes')->fetchAll() as $qr) {
                upsert_customer((string)$qr['customer_name'], (string)$qr['customer_phone'], (string)$qr['customer_email'], (string)$qr['customer_addr'], '');
            }
            foreach (q('SELECT customer_name, customer_phone, customer_email, customer_addr FROM invoices')->fetchAll() as $ir) {
                upsert_customer((string)$ir['customer_name'], (string)$ir['customer_phone'], (string)$ir['customer_email'], (string)$ir['customer_addr'], '');
            }

            $customers = q('SELECT * FROM customers ORDER BY LOWER(name) ASC, id DESC')->fetchAll();
            $allBookings = q('SELECT id, customer_id, customer_name, phone, email, status FROM bookings')->fetchAll();
            $allQuotes = q('SELECT id, customer_name, customer_phone, customer_email, total FROM quotes')->fetchAll();
            $allInvoices = q('SELECT id, customer_name, customer_phone, customer_email, total, amount_paid FROM invoices')->fetchAll();

            $match = function (array $c, string $name, string $phone, string $email): bool {
                $ce = strtolower(trim((string)$c['email']));
                $ie = strtolower(trim($email));
                if ($ce !== '' && $ie !== '' && $ce === $ie) return true;
                $cp = preg_replace('/\D/', '', (string)$c['phone']) ?? '';
                $ip = preg_replace('/\D/', '', $phone) ?? '';
                if (strlen($cp) >= 7 && strlen($ip) >= 7 && $cp === $ip) return true;
                return strtolower(trim((string)$c['name'])) === strtolower(trim($name));
            };

            foreach ($customers as &$c) {
                $bCnt = 0; $qCnt = 0; $iCnt = 0; $invoiced = 0.0; $owed = 0.0;
                foreach ($allBookings as $bk) {
                    if ($bk['customer_id'] == $c['id'] || $match($c, (string)$bk['customer_name'], (string)$bk['phone'], (string)$bk['email'])) $bCnt++;
                }
                foreach ($allQuotes as $qr) {
                    if ($match($c, (string)$qr['customer_name'], (string)$qr['customer_phone'], (string)$qr['customer_email'])) $qCnt++;
                }
                foreach ($allInvoices as $ir) {
                    if ($match($c, (string)$ir['customer_name'], (string)$ir['customer_phone'], (string)$ir['customer_email'])) {
                        $iCnt++;
                        $invoiced += (float)$ir['total'];
                        $owed += max(0.0, (float)$ir['total'] - (float)$ir['amount_paid']);
                    }
                }
                $c['bookings_count'] = $bCnt;
                $c['quotes_count'] = $qCnt;
                $c['invoices_count'] = $iCnt;
                $c['total_invoiced'] = round($invoiced, 2);
                $c['total_owed'] = round($owed, 2);
                $c['whatsapp_url'] = $c['phone'] ? whatsapp_url((string)$c['phone'], "Hi {$c['name']}, it's John Kildunne Plastering.") : '';
            }
            json_out(['customers' => $customers]);
        }

        if ($route === 'admin/customers' && $method === 'POST') {
            $in = json_body();
            $name = trim((string)($in['name'] ?? ''));
            if ($name === '') json_out(['error' => 'Customer name is required.'], 422);
            $phone = trim((string)($in['phone'] ?? ''));
            $email = trim((string)($in['email'] ?? ''));
            $address = trim((string)($in['address'] ?? ''));
            $postcode = strtoupper(trim((string)($in['postcode'] ?? '')));
            $notes = trim((string)($in['notes'] ?? ''));
            $id = !empty($in['id']) ? (int)$in['id'] : 0;
            $now = date('c');

            if ($id > 0) {
                $existing = q('SELECT id FROM customers WHERE id = ?', [$id])->fetch();
                if (!$existing) json_out(['error' => 'Customer not found.'], 404);
                q(
                    'UPDATE customers SET name = ?, phone = ?, email = ?, address = ?, postcode = ?, notes = ?, updated_at = ? WHERE id = ?',
                    [$name, $phone, $email, $address, $postcode, $notes, $now, $id]
                );
            } else {
                q(
                    'INSERT INTO customers (name, phone, email, address, postcode, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$name, $phone, $email, $address, $postcode, $notes, $now, $now]
                );
                $id = (int)db()->lastInsertId();
            }
            json_out(['ok' => true, 'customer' => q('SELECT * FROM customers WHERE id = ?', [$id])->fetch()], 201);
        }

        if (preg_match('#^admin/customers/(\d+)$#', $route, $m) && $method === 'DELETE') {
            q('DELETE FROM customers WHERE id = ?', [(int)$m[1]]);
            json_out(['ok' => true]);
        }

        // Before & After Job Photos
        if ($route === 'admin/job-photos' && $method === 'POST') {
            $destDir = PUBLIC_ROOT . '/uploads/jobs';
            if (!is_dir($destDir)) @mkdir($destDir, 0775, true);
            $bookingId = !empty($_POST['booking_id']) ? (int)$_POST['booking_id'] : null;
            $quoteId = !empty($_POST['quote_id']) ? (int)$_POST['quote_id'] : null;
            $phase = (($_POST['phase'] ?? 'before') === 'after') ? 'after' : 'before';
            $caption = trim((string)($_POST['caption'] ?? ''));
            $publish = !empty($_POST['publish_to_gallery']);
            $now = date('c');

            $files = $_FILES['photos'] ?? null;
            if (!$files || empty($files['name'])) {
                json_out(['error' => 'Please choose or snap at least one photo.'], 422);
            }
            $names = is_array($files['name']) ? $files['name'] : [$files['name']];
            $tmps = is_array($files['tmp_name']) ? $files['tmp_name'] : [$files['tmp_name']];
            $errs = is_array($files['error']) ? $files['error'] : [$files['error']];
            $added = [];
            $galleryDir = PUBLIC_ROOT . '/uploads/gallery';
            if ($publish && !is_dir($galleryDir)) @mkdir($galleryDir, 0775, true);

            for ($i = 0; $i < count($names); $i++) {
                if (($errs[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                $base = 'job-' . $phase . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));
                $saved = save_resized_image($tmps[$i], $destDir, $base, 1400, 640);
                if (!$saved) continue;

                q(
                    'INSERT INTO job_photos (booking_id, quote_id, phase, filename, thumb_file, caption, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$bookingId, $quoteId, $phase, $saved['filename'], $saved['thumb_file'], $caption, $now]
                );
                $jpId = (int)db()->lastInsertId();
                $jp = q('SELECT * FROM job_photos WHERE id = ?', [$jpId])->fetch();
                $jp['url'] = '/uploads/jobs/' . $jp['filename'];
                $jp['thumb_url'] = '/uploads/jobs/' . ($jp['thumb_file'] ?: $jp['filename']);
                $added[] = $jp;

                if ($publish) {
                    $gBase = 'fin-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));
                    @copy($destDir . '/' . $saved['filename'], $galleryDir . '/' . $gBase . '.jpg');
                    @copy($destDir . '/' . $saved['thumb_file'], $galleryDir . '/thumb-' . $gBase . '.jpg');
                    q(
                        'INSERT INTO photos (filename, thumb_file, storage_dir, caption, category, source, is_visible, sort_order, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)',
                        [$gBase . '.jpg', 'thumb-' . $gBase . '.jpg', 'uploads/gallery', $caption ?: 'Completed plastering project by John Kildunne', 'skimming', 'upload', 70, $now]
                    );
                }
            }
            if (empty($added)) json_out(['error' => 'Could not process uploaded photo(s). Use JPG, PNG, or WebP.'], 422);
            json_out(['ok' => true, 'added' => $added], 201);
        }

        if (preg_match('#^admin/job-photos/(\d+)/publish$#', $route, $m) && $method === 'POST') {
            $jp = q('SELECT * FROM job_photos WHERE id = ?', [(int)$m[1]])->fetch();
            if (!$jp) json_out(['error' => 'Photo not found.'], 404);
            $srcMain = PUBLIC_ROOT . '/uploads/jobs/' . basename((string)$jp['filename']);
            $srcThumb = PUBLIC_ROOT . '/uploads/jobs/' . basename((string)($jp['thumb_file'] ?: $jp['filename']));
            if (!is_file($srcMain)) json_out(['error' => 'Photo file missing on disk.'], 404);
            $galleryDir = PUBLIC_ROOT . '/uploads/gallery';
            if (!is_dir($galleryDir)) @mkdir($galleryDir, 0775, true);
            $gBase = 'fin-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));
            @copy($srcMain, $galleryDir . '/' . $gBase . '.jpg');
            if (is_file($srcThumb)) @copy($srcThumb, $galleryDir . '/thumb-' . $gBase . '.jpg');
            $cap = trim((string)($jp['caption'] ?? '')) ?: 'Completed plastering work by John Kildunne';
            q(
                'INSERT INTO photos (filename, thumb_file, storage_dir, caption, category, source, is_visible, sort_order, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)',
                [$gBase . '.jpg', is_file($srcThumb) ? 'thumb-' . $gBase . '.jpg' : $gBase . '.jpg', 'uploads/gallery', $cap, 'skimming', 'upload', 70, date('c')]
            );
            json_out(['ok' => true]);
        }

        if (preg_match('#^admin/job-photos/(\d+)$#', $route, $m) && $method === 'DELETE') {
            $jp = q('SELECT * FROM job_photos WHERE id = ?', [(int)$m[1]])->fetch();
            if (!$jp) json_out(['error' => 'Photo not found.'], 404);
            foreach (array_unique(array_filter([$jp['filename'], $jp['thumb_file']])) as $f) {
                $full = PUBLIC_ROOT . '/uploads/jobs/' . basename((string)$f);
                if (is_file($full)) @unlink($full);
            }
            q('DELETE FROM job_photos WHERE id = ?', [(int)$m[1]]);
            json_out(['ok' => true]);
        }

        // Close Off Job
        if (preg_match('#^admin/bookings/(\d+)/close$#', $route, $m) && $method === 'POST') {
            $id = (int)$m[1];
            $booking = q('SELECT * FROM bookings WHERE id = ?', [$id])->fetch();
            if (!$booking) json_out(['error' => 'Booking not found.'], 404);
            $in = json_body();
            $status = in_array(($in['status'] ?? 'completed'), ['completed', 'paid'], true) ? (string)$in['status'] : 'completed';
            $now = date('c');
            $notes = trim((string)($in['completion_notes'] ?? ''));
            $mergedNotes = (string)$booking['admin_notes'];
            if ($notes !== '') {
                $mergedNotes = trim($mergedNotes . ($mergedNotes !== '' ? "\n" : '') . '[Closed ' . date('d/m/Y') . '] ' . $notes);
            }
            q('UPDATE bookings SET status = ?, completed_at = ?, admin_notes = ?, updated_at = ? WHERE id = ?', [$status, $now, $mergedNotes, $now, $id]);

            if ($status === 'paid' && !empty($in['mark_invoice_paid'])) {
                foreach (q("SELECT * FROM invoices WHERE booking_id = ? AND status != 'paid'", [$id])->fetchAll() as $inv) {
                    $bal = max(0.0, round((float)$inv['total'] - (float)$inv['amount_paid'], 2));
                    if ($bal > 0.004) {
                        q('INSERT INTO invoice_payments (invoice_id, amount, method, paid_date, reference, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                          [$inv['id'], $bal, trim((string)($in['pay_method'] ?? 'Bank transfer')), date('Y-m-d'), $inv['invoice_number'], 'Marked paid on job close-off', $now]);
                        recalc_invoice_paid((int)$inv['id']);
                    }
                }
            }
            json_out(['ok' => true, 'booking' => enrich_booking(q('SELECT * FROM bookings WHERE id = ?', [$id])->fetch())]);
        }

        // Work Calendar & Daily Quoted Money
        if ($route === 'admin/calendar' && $method === 'GET') {
            $month = trim((string)($_GET['month'] ?? date('Y-m')));
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
                $month = date('Y-m');
            }
            $firstDay = $month . '-01';
            $dtFirst = new DateTimeImmutable($firstDay);
            $lastDay = $dtFirst->format('Y-m-t');
            $daysInMonth = (int)$dtFirst->format('t');

            $days = [];
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $iso = sprintf('%s-%02d', $month, $d);
                $days[$iso] = ['date' => $iso, 'quoted_total' => 0.0, 'confirmed_total' => 0.0, 'work_count' => 0, 'visit_count' => 0, 'events' => []];
            }

            $confirmedStatuses = ['accepted', 'booked', 'completed', 'invoiced', 'paid'];
            $addSpan = function (string $startIso, string $endIso, array $ev) use (&$days, $firstDay, $lastDay, $confirmedStatuses): void {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startIso)) return;
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endIso) || $endIso < $startIso) $endIso = $startIso;
                $sDt = new DateTimeImmutable($startIso);
                $eDt = new DateTimeImmutable($endIso);
                $span = min(31, (int)$sDt->diff($eDt)->days + 1);
                $fullAmt = (float)($ev['full_amount'] ?? 0);
                $dailyAmt = $span > 0 ? round($fullAmt / $span, 2) : 0.0;
                $isConfirmed = in_array((string)($ev['status'] ?? ''), $confirmedStatuses, true);

                for ($i = 0; $i < $span; $i++) {
                    $cur = $sDt->modify("+$i days")->format('Y-m-d');
                    if ($cur < $firstDay || $cur > $lastDay || !isset($days[$cur])) continue;
                    $item = $ev;
                    $item['day_index'] = $i + 1;
                    $item['days_span'] = $span;
                    $item['daily_amount'] = $dailyAmt;
                    $item['is_confirmed'] = $isConfirmed;
                    $days[$cur]['events'][] = $item;
                    $days[$cur]['work_count']++;
                    $days[$cur]['quoted_total'] = round($days[$cur]['quoted_total'] + $dailyAmt, 2);
                    if ($isConfirmed) {
                        $days[$cur]['confirmed_total'] = round($days[$cur]['confirmed_total'] + $dailyAmt, 2);
                    }
                }
            };

            // 1. Quotes with scheduled work dates overlapping this month
            $scheduledBookingIds = [];
            $qRows = q(
                "SELECT * FROM quotes WHERE work_date != '' AND work_date <= ? AND COALESCE(NULLIF(work_end_date,''), work_date) >= ? ORDER BY work_date, id",
                [$lastDay, $firstDay]
            )->fetchAll();
            foreach ($qRows as $qr) {
                if (!empty($qr['booking_id'])) {
                    $scheduledBookingIds[(int)$qr['booking_id']] = true;
                }
                $addSpan((string)$qr['work_date'], (string)($qr['work_end_date'] ?: $qr['work_date']), [
                    'kind'           => 'work',
                    'source'         => 'quote',
                    'quote_id'       => (int)$qr['id'],
                    'booking_id'     => $qr['booking_id'] ? (int)$qr['booking_id'] : null,
                    'ref'            => $qr['quote_number'],
                    'customer_name'  => $qr['customer_name'],
                    'customer_phone' => $qr['customer_phone'],
                    'customer_addr'  => $qr['customer_addr'],
                    'job_title'      => $qr['job_title'],
                    'status'         => $qr['status'],
                    'work_date'      => $qr['work_date'],
                    'work_end_date'  => $qr['work_end_date'] ?: $qr['work_date'],
                    'full_amount'    => (float)$qr['total'],
                    'view_url'       => base_url() . '/view.php?type=quote&token=' . urlencode($qr['token']),
                    'pdf_url'        => base_url() . '/api/pdf?type=quote&token=' . urlencode($qr['token']),
                ]);
            }

            // 2. Bookings with work dates (not already represented by a scheduled linked quote) or quote visits
            $bRows = q("SELECT * FROM bookings WHERE status != 'archived' ORDER BY id")->fetchAll();
            $latestQuoteByBooking = [];
            foreach (q('SELECT id, booking_id, total, token, quote_number, status FROM quotes WHERE booking_id IS NOT NULL ORDER BY id DESC')->fetchAll() as $lq) {
                $bid = (int)$lq['booking_id'];
                if (!isset($latestQuoteByBooking[$bid])) $latestQuoteByBooking[$bid] = $lq;
            }

            foreach ($bRows as $b) {
                $bid = (int)$b['id'];
                $lq = $latestQuoteByBooking[$bid] ?? null;
                $amount = (float)($b['quoted_amount'] ?? 0);
                if ($amount <= 0 && $lq) {
                    $amount = (float)$lq['total'];
                }

                // Work event from booking directly if no linked quote already holds a work_date
                if (!empty($b['work_date']) && !isset($scheduledBookingIds[$bid])) {
                    $end = !empty($b['work_end_date']) ? (string)$b['work_end_date'] : (string)$b['work_date'];
                    if ($b['work_date'] <= $lastDay && $end >= $firstDay) {
                        $addSpan((string)$b['work_date'], $end, [
                            'kind'           => 'work',
                            'source'         => 'booking',
                            'quote_id'       => $lq ? (int)$lq['id'] : null,
                            'booking_id'     => $bid,
                            'ref'            => $b['ref'],
                            'customer_name'  => $b['customer_name'],
                            'customer_phone' => $b['phone'],
                            'customer_addr'  => trim($b['address'] . ' ' . $b['postcode']),
                            'job_title'      => $b['service_type'],
                            'status'         => $b['status'],
                            'work_date'      => $b['work_date'],
                            'work_end_date'  => $end,
                            'full_amount'    => $amount,
                            'view_url'       => $lq ? base_url() . '/view.php?type=quote&token=' . urlencode($lq['token']) : '',
                            'pdf_url'        => $lq ? base_url() . '/api/pdf?type=quote&token=' . urlencode($lq['token']) : '',
                        ]);
                    }
                }

                // Quote visit event (confirmed visit_date, or requested preferred_date for new/visit_booked)
                $visitIso = '';
                $confirmedVisit = false;
                if (!empty($b['visit_date'])) {
                    $visitIso = (string)$b['visit_date'];
                    $confirmedVisit = true;
                } elseif (!empty($b['preferred_date']) && in_array($b['status'], ['new', 'visit_booked'], true)) {
                    $visitIso = (string)$b['preferred_date'];
                    $confirmedVisit = ($b['status'] === 'visit_booked');
                }
                if ($visitIso !== '' && isset($days[$visitIso])) {
                    $days[$visitIso]['events'][] = [
                        'kind'            => 'visit',
                        'confirmed'       => $confirmedVisit,
                        'booking_id'      => $bid,
                        'ref'             => $b['ref'],
                        'customer_name'   => $b['customer_name'],
                        'customer_phone'  => $b['phone'],
                        'customer_addr'   => trim($b['address'] . ' ' . $b['postcode']),
                        'service_type'    => $b['service_type'],
                        'preferred_slot'  => $b['preferred_slot'],
                        'confirmed_visit' => $b['confirmed_visit'],
                        'status'          => $b['status'],
                        'quoted_amount'   => $amount,
                        'daily_amount'    => 0.0,
                        'full_amount'     => $amount,
                    ];
                    $days[$visitIso]['visit_count']++;
                }
            }

            $monthQuoted = 0.0;
            $monthConfirmed = 0.0;
            $workDays = 0;
            $visitTotal = 0;
            foreach ($days as $day) {
                $monthQuoted += $day['quoted_total'];
                $monthConfirmed += $day['confirmed_total'];
                if ($day['work_count'] > 0) $workDays++;
                $visitTotal += $day['visit_count'];
            }

            // 3. Unscheduled quotes & jobs (blank work_date) for scheduling queue at bottom of calendar
            $unscheduled = [];
            $unscheduledBookingIds = [];
            $uQuotes = q("SELECT * FROM quotes WHERE TRIM(COALESCE(work_date, '')) = '' AND status != 'invoiced' ORDER BY created_at DESC, id DESC")->fetchAll();
            foreach ($uQuotes as $uq) {
                if (!empty($uq['booking_id'])) {
                    $unscheduledBookingIds[(int)$uq['booking_id']] = true;
                }
                $unscheduled[] = [
                    'source'         => 'quote',
                    'id'             => (int)$uq['id'],
                    'quote_id'       => (int)$uq['id'],
                    'booking_id'     => $uq['booking_id'] ? (int)$uq['booking_id'] : null,
                    'ref'            => $uq['quote_number'],
                    'customer_name'  => $uq['customer_name'],
                    'customer_phone' => $uq['customer_phone'],
                    'customer_addr'  => $uq['customer_addr'],
                    'job_title'      => $uq['job_title'] ?: 'Plastering Quote',
                    'status'         => $uq['status'],
                    'amount'         => (float)$uq['total'],
                    'created_at'     => $uq['created_at'],
                ];
            }
            $uBookings = q("SELECT * FROM bookings WHERE TRIM(COALESCE(work_date, '')) = '' AND status NOT IN ('completed','invoiced','paid','archived') ORDER BY created_at DESC, id DESC")->fetchAll();
            foreach ($uBookings as $ub) {
                $bid = (int)$ub['id'];
                if (isset($unscheduledBookingIds[$bid])) continue;
                $unscheduled[] = [
                    'source'         => 'booking',
                    'id'             => $bid,
                    'quote_id'       => null,
                    'booking_id'     => $bid,
                    'ref'            => $ub['ref'],
                    'customer_name'  => $ub['customer_name'],
                    'customer_phone' => $ub['phone'],
                    'customer_addr'  => trim($ub['address'] . ' ' . $ub['postcode']),
                    'job_title'      => $ub['service_type'] ?: 'Plastering Job',
                    'status'         => $ub['status'],
                    'amount'         => (float)($ub['quoted_amount'] ?? 0),
                    'created_at'     => $ub['created_at'],
                ];
            }

            json_out([
                'month'                 => $month,
                'first_day'             => $firstDay,
                'last_day'              => $lastDay,
                'days_in_month'         => $daysInMonth,
                'month_quoted_total'    => round($monthQuoted, 2),
                'month_confirmed_total' => round($monthConfirmed, 2),
                'work_days_count'       => $workDays,
                'visit_count'           => $visitTotal,
                'days'                  => $days,
                'unscheduled'           => $unscheduled,
            ]);
        }

        // Bookings CRUD
        if ($route === 'admin/bookings' && $method === 'GET') {
            $status = trim((string)($_GET['status'] ?? ''));
            if ($status !== '' && $status !== 'all') {
                $rows = q('SELECT * FROM bookings WHERE status = ? ORDER BY created_at DESC', [$status])->fetchAll();
            } else {
                $rows = q('SELECT * FROM bookings ORDER BY created_at DESC')->fetchAll();
            }
            $rows = array_map('enrich_booking', $rows);
            json_out(['bookings' => $rows]);
        }

        if ($route === 'admin/bookings' && $method === 'POST') {
            $in = json_body();
            $name = trim((string)($in['customer_name'] ?? ''));
            if ($name === '') json_out(['error' => 'Customer name is required.'], 422);
            $ref = next_ref('booking_prefix', 'next_booking_num', 'JKP-');
            $now = date('c');
            $workDate = trim((string)($in['work_date'] ?? ''));
            $workEndDate = trim((string)($in['work_end_date'] ?? ''));
            if ($workDate !== '' && ($workEndDate === '' || $workEndDate < $workDate)) $workEndDate = $workDate;
            $visitDate = trim((string)($in['visit_date'] ?? ''));
            $quotedAmt = max(0.0, round((float)($in['quoted_amount'] ?? 0), 2));
            $phone = trim((string)($in['phone'] ?? ''));
            $email = trim((string)($in['email'] ?? ''));
            $addr = trim((string)($in['address'] ?? ''));
            $post = strtoupper(trim((string)($in['postcode'] ?? '')));
            $custId = upsert_customer($name, $phone, $email, $addr, $post);
            q(
                'INSERT INTO bookings (ref, customer_name, phone, email, address, postcode, service_type, room_scope, description, preferred_date, preferred_slot, confirmed_visit, visit_date, work_date, work_end_date, quoted_amount, customer_id, status, admin_notes, source, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $ref,
                    $name,
                    $phone,
                    $email,
                    $addr,
                    $post,
                    trim((string)($in['service_type'] ?? 'Skimming & Re-Skimming')),
                    trim((string)($in['room_scope'] ?? '')),
                    trim((string)($in['description'] ?? '')),
                    trim((string)($in['preferred_date'] ?? $visitDate)),
                    trim((string)($in['preferred_slot'] ?? 'Flexible')),
                    trim((string)($in['confirmed_visit'] ?? '')),
                    $visitDate,
                    $workDate,
                    $workEndDate,
                    $quotedAmt,
                    $custId,
                    trim((string)($in['status'] ?? ($workDate !== '' ? 'booked' : ($visitDate !== '' ? 'visit_booked' : 'new')))),
                    trim((string)($in['admin_notes'] ?? '')),
                    'manual',
                    $now,
                    $now,
                ]
            );
            $created = q('SELECT * FROM bookings WHERE ref = ?', [$ref])->fetch();
            $mailRes = null;
            $confirmedVisit = trim((string)($in['confirmed_visit'] ?? ''));
            if (!empty($in['send_visit_email']) && $confirmedVisit !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $mailRes = send_visit_confirmation_email($created, $confirmedVisit);
            }
            json_out(['ok' => true, 'booking' => enrich_booking($created), 'mail' => $mailRes], 201);
        }

        if (preg_match('#^admin/bookings/(\d+)$#', $route, $m)) {
            $id = (int)$m[1];
            if ($method === 'PUT' || $method === 'PATCH' || $method === 'POST') {
                $booking = q('SELECT * FROM bookings WHERE id = ?', [$id])->fetch();
                if (!$booking) json_out(['error' => 'Booking not found.'], 404);
                $in = json_body();
                $status = trim((string)($in['status'] ?? $booking['status']));
                $notes = (string)($in['admin_notes'] ?? $booking['admin_notes']);
                $visit = trim((string)($in['confirmed_visit'] ?? $booking['confirmed_visit']));
                $visitDate = array_key_exists('visit_date', $in) ? trim((string)$in['visit_date']) : (string)($booking['visit_date'] ?? '');
                $workDate = array_key_exists('work_date', $in) ? trim((string)$in['work_date']) : (string)($booking['work_date'] ?? '');
                $workEndDate = array_key_exists('work_end_date', $in) ? trim((string)$in['work_end_date']) : (string)($booking['work_end_date'] ?? '');
                if ($workDate !== '' && ($workEndDate === '' || $workEndDate < $workDate)) $workEndDate = $workDate;
                $quotedAmt = array_key_exists('quoted_amount', $in) ? max(0.0, round((float)$in['quoted_amount'], 2)) : (float)($booking['quoted_amount'] ?? 0);

                q(
                    'UPDATE bookings SET status = ?, admin_notes = ?, confirmed_visit = ?, visit_date = ?, work_date = ?, work_end_date = ?, quoted_amount = ?, updated_at = ? WHERE id = ?',
                    [$status, $notes, $visit, $visitDate, $workDate, $workEndDate, $quotedAmt, date('c'), $id]
                );

                $mailRes = null;
                if (!empty($in['send_visit_email']) && $visit !== '' && filter_var($booking['email'], FILTER_VALIDATE_EMAIL)) {
                    $mailRes = send_visit_confirmation_email($booking, $visit);
                }
                json_out(['ok' => true, 'booking' => q('SELECT * FROM bookings WHERE id = ?', [$id])->fetch(), 'mail' => $mailRes]);
            }
            if ($method === 'DELETE') {
                $booking = q('SELECT * FROM bookings WHERE id = ?', [$id])->fetch();
                if ($booking) {
                    $photos = json_decode((string)$booking['photos_json'], true) ?: [];
                    foreach ($photos as $p) {
                        $full = PUBLIC_ROOT . '/uploads/bookings/' . basename((string)$p);
                        if (is_file($full)) @unlink($full);
                    }
                    q('DELETE FROM bookings WHERE id = ?', [$id]);
                }
                json_out(['ok' => true]);
            }
        }

        // Quotes CRUD & Email & Convert to Invoice
        if ($route === 'admin/quotes' && $method === 'GET') {
            $rows = q('SELECT * FROM quotes ORDER BY created_at DESC')->fetchAll();
            $rows = array_map('hydrate_quote', $rows);
            json_out(['quotes' => $rows]);
        }

        if ($route === 'admin/quotes' && $method === 'POST') {
            $in = json_body();
            $vatRate = !empty($in['vat_rate']) ? (float)$in['vat_rate'] : 0.0;
            $calc = compute_items($in['items'] ?? [], $vatRate);
            if (empty($calc['items'])) json_out(['error' => 'Please add at least one line item to the quote.'], 422);
            $custName = trim((string)($in['customer_name'] ?? ''));
            if ($custName === '') json_out(['error' => 'Customer name is required.'], 422);
            upsert_customer($custName, trim((string)($in['customer_phone'] ?? '')), trim((string)($in['customer_email'] ?? '')), trim((string)($in['customer_addr'] ?? '')), '');

            $now = date('c');
            $issue = trim((string)($in['issue_date'] ?? date('Y-m-d')));
            $validDays = (int)get_setting('quote_valid_days', '30');
            $validUntil = trim((string)($in['valid_until'] ?? date('Y-m-d', strtotime("+$validDays days"))));
            $workDate = trim((string)($in['work_date'] ?? ''));
            $workEndDate = trim((string)($in['work_end_date'] ?? ''));
            if ($workDate !== '' && ($workEndDate === '' || $workEndDate < $workDate)) $workEndDate = $workDate;
            $id = !empty($in['id']) ? (int)$in['id'] : 0;
            $bookingId = !empty($in['booking_id']) ? (int)$in['booking_id'] : null;

            if ($id > 0) {
                $existing = q('SELECT * FROM quotes WHERE id = ?', [$id])->fetch();
                if (!$existing) json_out(['error' => 'Quote not found.'], 404);
                $bookingId = $bookingId ?: ($existing['booking_id'] ? (int)$existing['booking_id'] : null);
                q(
                    'UPDATE quotes SET customer_name=?, customer_email=?, customer_phone=?, customer_addr=?, job_title=?, issue_date=?, valid_until=?, work_date=?, work_end_date=?, subtotal=?, vat_rate=?, vat_amount=?, total=?, notes=?, terms=?, updated_at=? WHERE id=?',
                    [
                        $custName, trim((string)($in['customer_email'] ?? '')), trim((string)($in['customer_phone'] ?? '')),
                        trim((string)($in['customer_addr'] ?? '')), trim((string)($in['job_title'] ?? '')),
                        $issue, $validUntil, $workDate, $workEndDate, $calc['subtotal'], $calc['vat_rate'], $calc['vat_amount'], $calc['total'],
                        trim((string)($in['notes'] ?? '')), trim((string)($in['terms'] ?? get_setting('quote_terms'))), $now, $id,
                    ]
                );
                q('DELETE FROM quote_items WHERE quote_id = ?', [$id]);
            } else {
                $num = next_ref('quote_prefix', 'next_quote_num', 'Q-');
                $token = bin2hex(random_bytes(16));
                q(
                    'INSERT INTO quotes (quote_number, booking_id, token, customer_name, customer_email, customer_phone, customer_addr, job_title, issue_date, valid_until, work_date, work_end_date, subtotal, vat_rate, vat_amount, total, notes, terms, status, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $num, $bookingId, $token, $custName, trim((string)($in['customer_email'] ?? '')),
                        trim((string)($in['customer_phone'] ?? '')), trim((string)($in['customer_addr'] ?? '')),
                        trim((string)($in['job_title'] ?? '')), $issue, $validUntil, $workDate, $workEndDate,
                        $calc['subtotal'], $calc['vat_rate'], $calc['vat_amount'], $calc['total'],
                        trim((string)($in['notes'] ?? '')), trim((string)($in['terms'] ?? get_setting('quote_terms'))), 'draft', $now, $now,
                    ]
                );
                $id = (int)db()->lastInsertId();
            }
            $itStmt = db()->prepare('INSERT INTO quote_items (quote_id, description, qty, unit, unit_rate, line_total, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($calc['items'] as $it) {
                $itStmt->execute([$id, $it['description'], $it['qty'], $it['unit'], $it['unit_rate'], $it['line_total'], $it['sort_order']]);
            }
            // Keep linked booking's schedule & quoted total in sync with calendar
            if ($bookingId) {
                if ($workDate !== '') {
                    q('UPDATE bookings SET work_date = ?, work_end_date = ?, quoted_amount = ?, updated_at = ? WHERE id = ?', [$workDate, $workEndDate, $calc['total'], $now, $bookingId]);
                } else {
                    q('UPDATE bookings SET quoted_amount = ?, updated_at = ? WHERE id = ?', [$calc['total'], $now, $bookingId]);
                }
            }
            $quote = hydrate_quote(q('SELECT * FROM quotes WHERE id = ?', [$id])->fetch());
            json_out(['ok' => true, 'quote' => $quote]);
        }

        if (preg_match('#^admin/quotes/(\d+)/send$#', $route, $m) && $method === 'POST') {
            $id = (int)$m[1];
            $row = q('SELECT * FROM quotes WHERE id = ?', [$id])->fetch();
            if (!$row) json_out(['error' => 'Quote not found.'], 404);
            if (!filter_var($row['customer_email'], FILTER_VALIDATE_EMAIL)) {
                json_out(['error' => 'Add a valid customer email address before emailing this quote.'], 422);
            }
            $quote = hydrate_quote($row);
            $mail = send_quote_email($quote, $quote['items'], true);
            if ($mail['ok']) {
                $now = date('c');
                q("UPDATE quotes SET status = CASE WHEN status = 'draft' THEN 'sent' ELSE status END, sent_at = ?, updated_at = ? WHERE id = ?", [$now, $now, $id]);
                if (!empty($row['booking_id'])) {
                    q("UPDATE bookings SET status = CASE WHEN status IN ('new','visit_booked') THEN 'quoted' ELSE status END, updated_at = ? WHERE id = ?", [$now, $row['booking_id']]);
                }
            }
            json_out(['ok' => $mail['ok'], 'mail' => $mail, 'quote' => hydrate_quote(q('SELECT * FROM quotes WHERE id = ?', [$id])->fetch())]);
        }

        if (preg_match('#^admin/quotes/(\d+)/status$#', $route, $m) && $method === 'POST') {
            $id = (int)$m[1];
            $quote = q('SELECT * FROM quotes WHERE id = ?', [$id])->fetch();
            if (!$quote) json_out(['error' => 'Quote not found.'], 404);
            $in = json_body();
            $status = trim((string)($in['status'] ?? ''));
            if (!in_array($status, ['draft', 'sent', 'accepted', 'completed', 'invoiced'], true)) {
                json_out(['error' => 'Invalid quote status.'], 422);
            }
            $now = date('c');
            q('UPDATE quotes SET status = ?, updated_at = ? WHERE id = ?', [$status, $now, $id]);
            if ($status === 'completed' && !empty($quote['booking_id'])) {
                q("UPDATE bookings SET status = CASE WHEN status NOT IN ('invoiced','paid') THEN 'completed' ELSE status END, completed_at = COALESCE(completed_at, ?), updated_at = ? WHERE id = ?", [$now, $now, $quote['booking_id']]);
            }
            json_out(['ok' => true, 'quote' => hydrate_quote(q('SELECT * FROM quotes WHERE id = ?', [$id])->fetch())]);
        }

        if (preg_match('#^admin/quotes/(\d+)/schedule$#', $route, $m) && $method === 'POST') {
            $id = (int)$m[1];
            $quote = q('SELECT * FROM quotes WHERE id = ?', [$id])->fetch();
            if (!$quote) json_out(['error' => 'Quote not found.'], 404);
            $in = json_body();
            $workDate = trim((string)($in['work_date'] ?? ''));
            $workEndDate = trim((string)($in['work_end_date'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate)) {
                json_out(['error' => 'Please pick a valid work start date.'], 422);
            }
            if ($workEndDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $workEndDate) || $workEndDate < $workDate) {
                $workEndDate = $workDate;
            }
            $now = date('c');
            q('UPDATE quotes SET work_date = ?, work_end_date = ?, updated_at = ? WHERE id = ?', [$workDate, $workEndDate, $now, $id]);
            if (!empty($quote['booking_id'])) {
                q(
                    "UPDATE bookings SET work_date = ?, work_end_date = ?, quoted_amount = CASE WHEN quoted_amount <= 0 THEN ? ELSE quoted_amount END, status = CASE WHEN status IN ('new','visit_booked','quoted') THEN 'booked' ELSE status END, updated_at = ? WHERE id = ?",
                    [$workDate, $workEndDate, (float)$quote['total'], $now, $quote['booking_id']]
                );
            }
            json_out(['ok' => true, 'quote' => hydrate_quote(q('SELECT * FROM quotes WHERE id = ?', [$id])->fetch())]);
        }

        if (preg_match('#^admin/quotes/(\d+)/to-invoice$#', $route, $m) && $method === 'POST') {
            $id = (int)$m[1];
            $quote = q('SELECT * FROM quotes WHERE id = ?', [$id])->fetch();
            if (!$quote) json_out(['error' => 'Quote not found.'], 404);
            $in = json_body();
            $existingInv = q('SELECT * FROM invoices WHERE quote_id = ? ORDER BY id DESC LIMIT 1', [$id])->fetch();
            if ($existingInv && empty($in['force_new'])) {
                q("UPDATE quotes SET status = 'invoiced', updated_at = ? WHERE id = ?", [date('c'), $id]);
                json_out([
                    'ok' => true,
                    'already_exists' => true,
                    'invoice' => hydrate_invoice($existingInv),
                    'quote' => hydrate_quote(q('SELECT * FROM quotes WHERE id = ?', [$id])->fetch()),
                ]);
            }
            $items = q('SELECT * FROM quote_items WHERE quote_id = ? ORDER BY sort_order, id', [$id])->fetchAll();

            $num = next_ref('invoice_prefix', 'next_invoice_num', 'INV-');
            $token = bin2hex(random_bytes(16));
            $termsDays = max(0, (int)get_setting('payment_terms_days', '14'));
            $issue = date('Y-m-d');
            $due = date('Y-m-d', strtotime("+$termsDays days"));
            $now = date('c');
            q(
                'INSERT INTO invoices (invoice_number, booking_id, quote_id, token, customer_name, customer_email, customer_phone, customer_addr, job_title, issue_date, due_date, subtotal, vat_rate, vat_amount, total, amount_paid, notes, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)',
                [
                    $num, $quote['booking_id'], $quote['id'], $token,
                    $quote['customer_name'], $quote['customer_email'], $quote['customer_phone'], $quote['customer_addr'],
                    $quote['job_title'], $issue, $due,
                    $quote['subtotal'], $quote['vat_rate'], $quote['vat_amount'], $quote['total'],
                    get_setting('invoice_notes'), 'draft', $now, $now,
                ]
            );
            $invId = (int)db()->lastInsertId();
            $stmt = db()->prepare('INSERT INTO invoice_items (invoice_id, description, qty, unit, unit_rate, line_total, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($items as $it) {
                $stmt->execute([$invId, $it['description'], $it['qty'], $it['unit'], $it['unit_rate'], $it['line_total'], $it['sort_order']]);
            }
            q("UPDATE quotes SET status = 'invoiced', updated_at = ? WHERE id = ?", [$now, $id]);
            if (!empty($quote['booking_id'])) {
                q("UPDATE bookings SET status = 'invoiced', completed_at = COALESCE(completed_at, ?), updated_at = ? WHERE id = ?", [$now, $now, $quote['booking_id']]);
            }
            json_out([
                'ok' => true,
                'already_exists' => false,
                'invoice' => hydrate_invoice(q('SELECT * FROM invoices WHERE id = ?', [$invId])->fetch()),
                'quote' => hydrate_quote(q('SELECT * FROM quotes WHERE id = ?', [$id])->fetch()),
            ], 201);
        }

        if (preg_match('#^admin/quotes/(\d+)$#', $route, $m) && $method === 'DELETE') {
            $id = (int)$m[1];
            $quote = q('SELECT id FROM quotes WHERE id = ?', [$id])->fetch();
            if (!$quote) json_out(['error' => 'Quote not found.'], 404);
            $photos = q('SELECT filename, thumb_file FROM job_photos WHERE quote_id = ? AND booking_id IS NULL', [$id])->fetchAll();
            foreach ($photos as $jp) {
                foreach (array_unique(array_filter([$jp['filename'], $jp['thumb_file']])) as $f) {
                    $full = PUBLIC_ROOT . '/uploads/jobs/' . basename((string)$f);
                    if (is_file($full)) @unlink($full);
                }
            }
            q('DELETE FROM quotes WHERE id = ?', [$id]);
            json_out(['ok' => true, 'deleted_id' => $id]);
        }

        // Invoices CRUD, Send, Payments, CSV Export
        if ($route === 'admin/invoices/export' && $method === 'GET') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="john-kildunne-invoices-' . date('Y-m-d') . '.csv"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Invoice Number', 'Issue Date', 'Due Date', 'Customer', 'Email', 'Job', 'Subtotal', 'VAT', 'Total', 'Paid', 'Balance', 'Status']);
            foreach (q('SELECT * FROM invoices ORDER BY issue_date DESC, id DESC')->fetchAll() as $row) {
                $inv = hydrate_invoice($row);
                fputcsv($out, [
                    $inv['invoice_number'], $inv['issue_date'], $inv['due_date'],
                    $inv['customer_name'], $inv['customer_email'], $inv['job_title'],
                    number_format((float)$inv['subtotal'], 2, '.', ''),
                    number_format((float)$inv['vat_amount'], 2, '.', ''),
                    number_format((float)$inv['total'], 2, '.', ''),
                    number_format((float)$inv['amount_paid'], 2, '.', ''),
                    number_format((float)$inv['balance'], 2, '.', ''),
                    $inv['computed_status'],
                ]);
            }
            fclose($out);
            exit;
        }

        if ($route === 'admin/invoices' && $method === 'GET') {
            $rows = q('SELECT * FROM invoices ORDER BY created_at DESC')->fetchAll();
            json_out(['invoices' => array_map('hydrate_invoice', $rows)]);
        }

        if ($route === 'admin/invoices' && $method === 'POST') {
            $in = json_body();
            $vatRate = !empty($in['vat_rate']) ? (float)$in['vat_rate'] : 0.0;
            $calc = compute_items($in['items'] ?? [], $vatRate);
            if (empty($calc['items'])) json_out(['error' => 'Please add at least one line item to the invoice.'], 422);
            $custName = trim((string)($in['customer_name'] ?? ''));
            if ($custName === '') json_out(['error' => 'Customer name is required.'], 422);

            // Allow John to enter/update his bank details straight from the Invoice form
            if (!empty($in['bank_details']) && is_array($in['bank_details'])) {
                foreach (['bank_name', 'account_name', 'sort_code', 'account_number'] as $bk) {
                    if (array_key_exists($bk, $in['bank_details'])) {
                        set_setting($bk, trim((string)$in['bank_details'][$bk]));
                    }
                }
            }

            $custEmail = trim((string)($in['customer_email'] ?? ''));
            $custPhone = trim((string)($in['customer_phone'] ?? ''));
            $custAddr  = trim((string)($in['customer_addr'] ?? ''));
            upsert_customer($custName, $custPhone, $custEmail, $custAddr, '');

            $now = date('c');
            $termsDays = max(0, (int)get_setting('payment_terms_days', '14'));
            $issue = trim((string)($in['issue_date'] ?? date('Y-m-d')));
            $due = trim((string)($in['due_date'] ?? date('Y-m-d', strtotime("+$termsDays days"))));
            $customNum = trim((string)($in['invoice_number'] ?? ''));
            $id = !empty($in['id']) ? (int)$in['id'] : 0;

            if ($id > 0) {
                $existing = q('SELECT * FROM invoices WHERE id = ?', [$id])->fetch();
                if (!$existing) json_out(['error' => 'Invoice not found.'], 404);
                $numToSave = $existing['invoice_number'];
                if ($customNum !== '' && $customNum !== $existing['invoice_number']) {
                    $dup = q('SELECT id FROM invoices WHERE invoice_number = ? AND id != ?', [$customNum, $id])->fetch();
                    if ($dup) json_out(['error' => "Invoice number '$customNum' is already used."], 422);
                    $numToSave = $customNum;
                }
                q(
                    'UPDATE invoices SET invoice_number=?, customer_name=?, customer_email=?, customer_phone=?, customer_addr=?, job_title=?, issue_date=?, due_date=?, subtotal=?, vat_rate=?, vat_amount=?, total=?, notes=?, updated_at=? WHERE id=?',
                    [
                        $numToSave, $custName, $custEmail, $custPhone, $custAddr,
                        trim((string)($in['job_title'] ?? '')),
                        $issue, $due, $calc['subtotal'], $calc['vat_rate'], $calc['vat_amount'], $calc['total'],
                        trim((string)($in['notes'] ?? get_setting('invoice_notes'))), $now, $id,
                    ]
                );
                q('DELETE FROM invoice_items WHERE invoice_id = ?', [$id]);
            } else {
                if ($customNum !== '') {
                    $dup = q('SELECT id FROM invoices WHERE invoice_number = ?', [$customNum])->fetch();
                    if ($dup) json_out(['error' => "Invoice number '$customNum' is already used."], 422);
                    $num = $customNum;
                } else {
                    $num = next_ref('invoice_prefix', 'next_invoice_num', 'INV-');
                }
                $token = bin2hex(random_bytes(16));
                $bookingId = !empty($in['booking_id']) ? (int)$in['booking_id'] : null;
                $quoteId = !empty($in['quote_id']) ? (int)$in['quote_id'] : null;
                q(
                    'INSERT INTO invoices (invoice_number, booking_id, quote_id, token, customer_name, customer_email, customer_phone, customer_addr, job_title, issue_date, due_date, subtotal, vat_rate, vat_amount, total, amount_paid, notes, status, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)',
                    [
                        $num, $bookingId, $quoteId, $token, $custName, $custEmail, $custPhone, $custAddr,
                        trim((string)($in['job_title'] ?? '')), $issue, $due,
                        $calc['subtotal'], $calc['vat_rate'], $calc['vat_amount'], $calc['total'],
                        trim((string)($in['notes'] ?? get_setting('invoice_notes'))), 'draft', $now, $now,
                    ]
                );
                $id = (int)db()->lastInsertId();
                if ($bookingId) {
                    q("UPDATE bookings SET status = 'invoiced', updated_at = ? WHERE id = ?", [$now, $bookingId]);
                }
            }
            $itStmt = db()->prepare('INSERT INTO invoice_items (invoice_id, description, qty, unit, unit_rate, line_total, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($calc['items'] as $it) {
                $itStmt->execute([$id, $it['description'], $it['qty'], $it['unit'], $it['unit_rate'], $it['line_total'], $it['sort_order']]);
            }
            recalc_invoice_paid($id);
            json_out(['ok' => true, 'invoice' => hydrate_invoice(q('SELECT * FROM invoices WHERE id = ?', [$id])->fetch())]);
        }

        if (preg_match('#^admin/invoices/(\d+)/send$#', $route, $m) && $method === 'POST') {
            $id = (int)$m[1];
            $row = q('SELECT * FROM invoices WHERE id = ?', [$id])->fetch();
            if (!$row) json_out(['error' => 'Invoice not found.'], 404);
            if (!filter_var($row['customer_email'], FILTER_VALIDATE_EMAIL)) {
                json_out(['error' => 'Add a valid customer email address before emailing this invoice.'], 422);
            }
            $inv = hydrate_invoice($row);
            $mail = send_invoice_email($inv, $inv['items'], true);
            if ($mail['ok']) {
                $now = date('c');
                q("UPDATE invoices SET status = CASE WHEN status = 'draft' THEN 'sent' ELSE status END, sent_at = ?, updated_at = ? WHERE id = ?", [$now, $now, $id]);
                if (!empty($row['booking_id'])) {
                    q("UPDATE bookings SET status = CASE WHEN status NOT IN ('paid') THEN 'invoiced' ELSE status END, updated_at = ? WHERE id = ?", [$now, $row['booking_id']]);
                }
            }
            json_out(['ok' => $mail['ok'], 'mail' => $mail, 'invoice' => hydrate_invoice(q('SELECT * FROM invoices WHERE id = ?', [$id])->fetch())]);
        }

        if (preg_match('#^admin/invoices/(\d+)/payments$#', $route, $m) && $method === 'POST') {
            $id = (int)$m[1];
            $row = q('SELECT * FROM invoices WHERE id = ?', [$id])->fetch();
            if (!$row) json_out(['error' => 'Invoice not found.'], 404);
            $in = json_body();
            $amt = round((float)($in['amount'] ?? 0), 2);
            if ($amt <= 0) json_out(['error' => 'Payment amount must be greater than zero.'], 422);
            q(
                'INSERT INTO invoice_payments (invoice_id, amount, method, paid_date, reference, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $id, $amt, trim((string)($in['method'] ?? 'Bank transfer')),
                    trim((string)($in['paid_date'] ?? date('Y-m-d'))),
                    trim((string)($in['reference'] ?? $row['invoice_number'])),
                    trim((string)($in['notes'] ?? '')), date('c'),
                ]
            );
            recalc_invoice_paid($id);
            $updated = hydrate_invoice(q('SELECT * FROM invoices WHERE id = ?', [$id])->fetch());
            if ($updated['computed_status'] === 'paid' && !empty($row['booking_id'])) {
                q("UPDATE bookings SET status = 'paid', updated_at = ? WHERE id = ?", [date('c'), $row['booking_id']]);
            }
            json_out(['ok' => true, 'invoice' => $updated]);
        }

        if (preg_match('#^admin/invoices/(\d+)$#', $route, $m) && $method === 'DELETE') {
            $id = (int)$m[1];
            $inv = q('SELECT id, quote_id, booking_id FROM invoices WHERE id = ?', [$id])->fetch();
            if (!$inv) json_out(['error' => 'Invoice not found.'], 404);
            q('DELETE FROM invoices WHERE id = ?', [$id]);
            $now = date('c');
            if (!empty($inv['quote_id'])) {
                $remQ = (int)q('SELECT COUNT(*) FROM invoices WHERE quote_id = ?', [$inv['quote_id']])->fetchColumn();
                if ($remQ === 0) {
                    q("UPDATE quotes SET status = CASE WHEN status = 'invoiced' THEN 'completed' ELSE status END, updated_at = ? WHERE id = ?", [$now, $inv['quote_id']]);
                }
            }
            if (!empty($inv['booking_id'])) {
                $remB = (int)q('SELECT COUNT(*) FROM invoices WHERE booking_id = ?', [$inv['booking_id']])->fetchColumn();
                if ($remB === 0) {
                    q("UPDATE bookings SET status = CASE WHEN status = 'invoiced' THEN 'completed' ELSE status END, updated_at = ? WHERE id = ?", [$now, $inv['booking_id']]);
                }
            }
            json_out(['ok' => true, 'deleted_id' => $id]);
        }

        // Gallery / Photos Manager (upload, before/after pairs, Google sync, hide/show, caption, DELETE)
        if ($route === 'admin/photos' && $method === 'GET') {
            $rows = q('SELECT * FROM photos ORDER BY sort_order DESC, id DESC')->fetchAll();
            json_out(['photos' => array_map('hydrate_photo', $rows)]);
        }

        if ($route === 'admin/photos/before-after' && $method === 'POST') {
            $destDir = PUBLIC_ROOT . '/uploads/gallery';
            if (!is_dir($destDir)) @mkdir($destDir, 0775, true);
            $beforeFile = $_FILES['before_photo'] ?? null;
            $afterFile  = $_FILES['after_photo'] ?? null;
            if (!$beforeFile || ($beforeFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                json_out(['error' => 'Please select a Before photo.'], 422);
            }
            if (!$afterFile || ($afterFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                json_out(['error' => 'Please select an After (completed work) photo.'], 422);
            }
            $category = trim((string)($_POST['category'] ?? 'skimming')) ?: 'skimming';
            $caption  = trim((string)($_POST['caption'] ?? '')) ?: 'Before & after plastering transformation';
            $stamp = date('YmdHis') . '-' . bin2hex(random_bytes(4));
            $savedBefore = save_resized_image((string)$beforeFile['tmp_name'], $destDir, 'ba-before-' . $stamp, 1400, 680);
            $savedAfter  = save_resized_image((string)$afterFile['tmp_name'], $destDir, 'ba-after-' . $stamp, 1400, 680);
            if (!$savedBefore || !$savedAfter) {
                if ($savedBefore) {
                    @unlink($destDir . '/' . $savedBefore['filename']);
                    @unlink($destDir . '/' . $savedBefore['thumb_file']);
                }
                if ($savedAfter) {
                    @unlink($destDir . '/' . $savedAfter['filename']);
                    @unlink($destDir . '/' . $savedAfter['thumb_file']);
                }
                json_out(['error' => 'Could not process uploaded images (use JPG, PNG, or WebP).'], 422);
            }
            $now = date('c');
            q(
                'INSERT INTO photos (filename, thumb_file, before_filename, before_thumb_file, storage_dir, caption, category, source, is_visible, sort_order, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)',
                [$savedAfter['filename'], $savedAfter['thumb_file'], $savedBefore['filename'], $savedBefore['thumb_file'], 'uploads/gallery', $caption, $category, 'upload', 80, $now]
            );
            $pid = (int)db()->lastInsertId();
            $row = q('SELECT * FROM photos WHERE id = ?', [$pid])->fetch();
            json_out(['ok' => true, 'photo' => hydrate_photo($row)], 201);
        }

        if ($route === 'admin/photos' && $method === 'POST') {
            $destDir = PUBLIC_ROOT . '/uploads/gallery';
            $category = trim((string)($_POST['category'] ?? 'skimming'));
            $caption = trim((string)($_POST['caption'] ?? ''));
            $added = [];
            $now = date('c');

            $files = $_FILES['photos'] ?? null;
            if (!$files || empty($files['name'])) {
                json_out(['error' => 'Please select at least one photo to upload.'], 422);
            }
            $names = is_array($files['name']) ? $files['name'] : [$files['name']];
            $tmps = is_array($files['tmp_name']) ? $files['tmp_name'] : [$files['tmp_name']];
            $errs = is_array($files['error']) ? $files['error'] : [$files['error']];

            for ($i = 0; $i < count($names); $i++) {
                if (($errs[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                $base = 'work-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));
                $saved = save_resized_image($tmps[$i], $destDir, $base, 1400, 680);
                if ($saved) {
                    q(
                        'INSERT INTO photos (filename, thumb_file, storage_dir, caption, category, source, is_visible, sort_order, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)',
                        [$saved['filename'], $saved['thumb_file'], 'uploads/gallery', $caption ?: 'John Kildunne Plastering recent work', $category, 'upload', 60, $now]
                    );
                    $pid = (int)db()->lastInsertId();
                    $row = q('SELECT * FROM photos WHERE id = ?', [$pid])->fetch();
                    $added[] = hydrate_photo($row);
                }
            }
            if (empty($added)) json_out(['error' => 'Could not process uploaded images (use JPG, PNG, or WebP).'], 422);
            json_out(['ok' => true, 'added' => $added], 201);
        }

        if ($route === 'admin/photos/delete-samples' && $method === 'POST') {
            $samples = q("SELECT * FROM photos WHERE source = 'sample'")->fetchAll();
            foreach ($samples as $p) {
                delete_photo_files($p);
                q('DELETE FROM photos WHERE id = ?', [$p['id']]);
            }
            json_out(['ok' => true, 'deleted' => count($samples)]);
        }

        if (preg_match('#^admin/photos/(\d+)/before/delete$#', $route, $m) && $method === 'POST') {
            $id = (int)$m[1];
            $p = q('SELECT * FROM photos WHERE id = ?', [$id])->fetch();
            if (!$p) json_out(['error' => 'Photo not found.'], 404);
            delete_photo_before_files($p);
            q("UPDATE photos SET before_filename = '', before_thumb_file = '' WHERE id = ?", [$id]);
            json_out(['ok' => true, 'photo' => hydrate_photo(q('SELECT * FROM photos WHERE id = ?', [$id])->fetch())]);
        }

        if (preg_match('#^admin/photos/(\d+)/before$#', $route, $m)) {
            $id = (int)$m[1];
            $p = q('SELECT * FROM photos WHERE id = ?', [$id])->fetch();
            if (!$p) json_out(['error' => 'Photo not found.'], 404);
            if ($method === 'DELETE') {
                delete_photo_before_files($p);
                q("UPDATE photos SET before_filename = '', before_thumb_file = '' WHERE id = ?", [$id]);
                json_out(['ok' => true, 'photo' => hydrate_photo(q('SELECT * FROM photos WHERE id = ?', [$id])->fetch())]);
            }
            if ($method === 'POST') {
                $beforeFile = $_FILES['before_photo'] ?? null;
                if (!$beforeFile || ($beforeFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    json_out(['error' => 'Please select a Before photo to attach.'], 422);
                }
                $destDir = PUBLIC_ROOT . '/uploads/gallery';
                if (!is_dir($destDir)) @mkdir($destDir, 0775, true);
                $stamp = date('YmdHis') . '-' . bin2hex(random_bytes(4));
                $savedBefore = save_resized_image((string)$beforeFile['tmp_name'], $destDir, 'ba-before-' . $stamp, 1400, 680);
                if (!$savedBefore) {
                    json_out(['error' => 'Could not process uploaded image (use JPG, PNG, or WebP).'], 422);
                }
                delete_photo_before_files($p);
                q('UPDATE photos SET before_filename = ?, before_thumb_file = ? WHERE id = ?', [$savedBefore['filename'], $savedBefore['thumb_file'], $id]);
                json_out(['ok' => true, 'photo' => hydrate_photo(q('SELECT * FROM photos WHERE id = ?', [$id])->fetch())]);
            }
        }

        if (preg_match('#^admin/photos/(\d+)/delete$#', $route, $m) && $method === 'POST') {
            $id = (int)$m[1];
            $p = q('SELECT * FROM photos WHERE id = ?', [$id])->fetch();
            if (!$p) json_out(['error' => 'Photo not found.'], 404);
            delete_photo_files($p);
            q('DELETE FROM photos WHERE id = ?', [$id]);
            json_out(['ok' => true, 'deleted_id' => $id]);
        }

        if (preg_match('#^admin/photos/(\d+)$#', $route, $m)) {
            $id = (int)$m[1];
            if ($method === 'PUT' || $method === 'PATCH' || $method === 'POST') {
                $p = q('SELECT * FROM photos WHERE id = ?', [$id])->fetch();
                if (!$p) json_out(['error' => 'Photo not found.'], 404);
                $in = json_body();
                q(
                    'UPDATE photos SET caption = ?, category = ?, is_visible = ?, sort_order = ? WHERE id = ?',
                    [
                        (string)($in['caption'] ?? $p['caption']),
                        (string)($in['category'] ?? $p['category']),
                        isset($in['is_visible']) ? ($in['is_visible'] ? 1 : 0) : (int)$p['is_visible'],
                        isset($in['sort_order']) ? (int)$in['sort_order'] : (int)$p['sort_order'],
                        $id,
                    ]
                );
                $row = q('SELECT * FROM photos WHERE id = ?', [$id])->fetch();
                json_out(['ok' => true, 'photo' => hydrate_photo($row)]);
            }
            if ($method === 'DELETE') {
                $p = q('SELECT * FROM photos WHERE id = ?', [$id])->fetch();
                if (!$p) json_out(['error' => 'Photo not found.'], 404);
                delete_photo_files($p);
                q('DELETE FROM photos WHERE id = ?', [$id]);
                json_out(['ok' => true, 'deleted_id' => $id]);
            }
        }

        // Reviews Manager
        if ($route === 'admin/reviews' && $method === 'GET') {
            json_out([
                'reviews' => q('SELECT * FROM reviews ORDER BY sort_order DESC, id DESC')->fetchAll(),
                'google_rating' => get_setting('google_rating', '5.0'),
                'google_review_count' => (int)get_setting('google_review_count', '0'),
                'google_business_url' => get_setting('google_business_url', 'https://share.google/jldKAGl9YMtVJDNqP'),
                'google_last_sync' => get_setting('google_last_sync', ''),
            ]);
        }

        if ($route === 'admin/reviews' && $method === 'POST') {
            $in = json_body();
            $author = trim((string)($in['author_name'] ?? ''));
            $text = trim((string)($in['review_text'] ?? ''));
            $rating = max(1, min(5, (int)($in['rating'] ?? 5)));
            if ($author === '' || $text === '') json_out(['error' => 'Reviewer name and review text are required.'], 422);
            q(
                'INSERT INTO reviews (author_name, rating, review_text, relative_date, owner_reply, source, is_visible, sort_order, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)',
                [$author, $rating, $text, trim((string)($in['relative_date'] ?? 'Google Review')), trim((string)($in['owner_reply'] ?? '')), trim((string)($in['source'] ?? 'google')), 80, date('c')]
            );
            json_out(['ok' => true, 'review' => q('SELECT * FROM reviews WHERE id = ?', [(int)db()->lastInsertId()])->fetch()], 201);
        }

        if (preg_match('#^admin/reviews/(\d+)$#', $route, $m)) {
            $id = (int)$m[1];
            if ($method === 'PUT' || $method === 'PATCH') {
                $r = q('SELECT * FROM reviews WHERE id = ?', [$id])->fetch();
                if (!$r) json_out(['error' => 'Review not found.'], 404);
                $in = json_body();
                q(
                    'UPDATE reviews SET author_name=?, rating=?, review_text=?, relative_date=?, owner_reply=?, is_visible=? WHERE id=?',
                    [
                        (string)($in['author_name'] ?? $r['author_name']),
                        max(1, min(5, (int)($in['rating'] ?? $r['rating']))),
                        (string)($in['review_text'] ?? $r['review_text']),
                        (string)($in['relative_date'] ?? $r['relative_date']),
                        (string)($in['owner_reply'] ?? $r['owner_reply']),
                        isset($in['is_visible']) ? ($in['is_visible'] ? 1 : 0) : (int)$r['is_visible'],
                        $id,
                    ]
                );
                json_out(['ok' => true, 'review' => q('SELECT * FROM reviews WHERE id = ?', [$id])->fetch()]);
            }
            if ($method === 'DELETE') {
                q('DELETE FROM reviews WHERE id = ?', [$id]);
                json_out(['ok' => true]);
            }
        }

        // Google Places API Sync
        if ($route === 'admin/google-sync' && $method === 'POST') {
            $in = json_body();
            $apiKey = trim((string)($in['api_key'] ?? get_setting('google_api_key')));
            $placeId = trim((string)($in['place_id'] ?? get_setting('google_place_id')));
            if ($apiKey !== '') set_setting('google_api_key', $apiKey);
            if ($placeId !== '') set_setting('google_place_id', $placeId);
            $res = google_sync_place($apiKey, $placeId);
            json_out(['ok' => true, 'result' => $res]);
        }

        // Price List & Settings
        if ($route === 'admin/settings' && $method === 'GET') {
            $s = all_settings();
            $hasSmtpPass = trim($s['smtp_pass'] ?? '') !== '';
            $hasGoogleKey = trim($s['google_api_key'] ?? '') !== '';
            $g = google_oauth_config();
            $hasGoogleOAuthSecret = trim($s['google_oauth_client_secret'] ?? '') !== '';
            $s['smtp_pass'] = '';
            $s['google_api_key'] = '';
            $s['google_oauth_client_secret'] = '';
            $logPath = dirname((string)cfg('db_path', APP_ROOT . '/data/plastering.sqlite')) . '/mail.log';
            $mailLog = is_file($logPath) ? implode('', array_slice(file($logPath) ?: [], -25)) : '';
            json_out([
                'settings' => $s,
                'has_smtp_pass' => $hasSmtpPass,
                'has_google_key' => $hasGoogleKey,
                'has_google_oauth_secret' => $hasGoogleOAuthSecret,
                'google_oauth_enabled' => $g['enabled'],
                'google_redirect_uri' => $g['redirect_uri'],
                'mail_log' => $mailLog,
                'price_list' => q('SELECT * FROM price_list ORDER BY sort_order, id')->fetchAll(),
            ]);
        }

        if ($route === 'admin/settings' && $method === 'POST') {
            $in = json_body();
            $allowed = [
                'business_name', 'tagline', 'owner_name', 'phone', 'phone_e164', 'email',
                'street_address', 'locality', 'town', 'county', 'postcode', 'years_experience',
                'areas_served', 'opening_hours', 'google_business_url', 'google_place_id',
                'google_rating', 'google_review_count', 'gsc_verification', 'ga_measurement_id',
                'vat_registered', 'vat_number', 'vat_rate', 'bank_name', 'account_name',
                'sort_code', 'account_number', 'payment_terms_days', 'quote_valid_days',
                'quote_terms', 'invoice_notes', 'smtp_host', 'smtp_port', 'smtp_secure',
                'smtp_user', 'smtp_from_name', 'google_oauth_client_id', 'google_allowed_emails',
            ];
            foreach ($allowed as $key) {
                if (array_key_exists($key, $in)) {
                    set_setting($key, trim((string)$in[$key]));
                }
            }
            // Write-only secrets: only update when non-empty
            if (!empty($in['smtp_pass'])) {
                set_setting('smtp_pass', (string)$in['smtp_pass']);
            }
            if (!empty($in['google_api_key'])) {
                set_setting('google_api_key', trim((string)$in['google_api_key']));
            }
            if (!empty($in['google_oauth_client_secret'])) {
                set_setting('google_oauth_client_secret', trim((string)$in['google_oauth_client_secret']));
            }
            json_out(['ok' => true]);
        }

        if ($route === 'admin/price-list' && $method === 'GET') {
            json_out(['price_list' => q('SELECT * FROM price_list ORDER BY sort_order, id')->fetchAll()]);
        }

        if ($route === 'admin/price-list/add' && $method === 'POST') {
            $in = json_body();
            $desc = trim((string)($in['description'] ?? ''));
            if ($desc === '') json_out(['error' => 'Rate description is required.'], 422);
            $unit = trim((string)($in['unit'] ?? 'm²')) ?: 'item';
            $rate = max(0.0, round((float)($in['rate'] ?? 0), 2));
            $sort = (int)q('SELECT COALESCE(MAX(sort_order), 0) FROM price_list')->fetchColumn() + 1;
            q('INSERT INTO price_list (description, unit, rate, sort_order) VALUES (?, ?, ?, ?)', [$desc, $unit, $rate, $sort]);
            $id = (int)db()->lastInsertId();
            $item = q('SELECT * FROM price_list WHERE id = ?', [$id])->fetch();
            json_out(['ok' => true, 'item' => $item, 'price_list' => q('SELECT * FROM price_list ORDER BY sort_order, id')->fetchAll()], 201);
        }

        if (preg_match('#^admin/price-list/(\d+)/delete$#', $route, $m) && $method === 'POST') {
            $id = (int)$m[1];
            $existing = q('SELECT id FROM price_list WHERE id = ?', [$id])->fetch();
            if (!$existing) json_out(['error' => 'Rate not found.'], 404);
            q('DELETE FROM price_list WHERE id = ?', [$id]);
            json_out(['ok' => true, 'deleted_id' => $id, 'price_list' => q('SELECT * FROM price_list ORDER BY sort_order, id')->fetchAll()]);
        }

        if (preg_match('#^admin/price-list/(\d+)$#', $route, $m)) {
            $id = (int)$m[1];
            if ($method === 'PUT' || $method === 'PATCH' || $method === 'POST') {
                $existing = q('SELECT * FROM price_list WHERE id = ?', [$id])->fetch();
                if (!$existing) json_out(['error' => 'Rate not found.'], 404);
                $in = json_body();
                $desc = array_key_exists('description', $in) ? trim((string)$in['description']) : (string)$existing['description'];
                if ($desc === '') json_out(['error' => 'Rate description is required.'], 422);
                $unit = array_key_exists('unit', $in) ? (trim((string)$in['unit']) ?: 'item') : (string)$existing['unit'];
                $rate = array_key_exists('rate', $in) ? max(0.0, round((float)$in['rate'], 2)) : (float)$existing['rate'];
                q('UPDATE price_list SET description = ?, unit = ?, rate = ? WHERE id = ?', [$desc, $unit, $rate, $id]);
                $item = q('SELECT * FROM price_list WHERE id = ?', [$id])->fetch();
                json_out(['ok' => true, 'item' => $item, 'price_list' => q('SELECT * FROM price_list ORDER BY sort_order, id')->fetchAll()]);
            }
            if ($method === 'DELETE') {
                $existing = q('SELECT id FROM price_list WHERE id = ?', [$id])->fetch();
                if (!$existing) json_out(['error' => 'Rate not found.'], 404);
                q('DELETE FROM price_list WHERE id = ?', [$id]);
                json_out(['ok' => true, 'deleted_id' => $id, 'price_list' => q('SELECT * FROM price_list ORDER BY sort_order, id')->fetchAll()]);
            }
        }

        if ($route === 'admin/price-list' && $method === 'POST') {
            $in = json_body();
            $items = $in['items'] ?? [];
            if (!is_array($items)) json_out(['error' => 'Invalid price list format.'], 422);
            db()->exec('DELETE FROM price_list');
            $stmt = db()->prepare('INSERT INTO price_list (description, unit, rate, sort_order) VALUES (?, ?, ?, ?)');
            foreach ($items as $i => $it) {
                $desc = trim((string)($it['description'] ?? ''));
                if ($desc === '') continue;
                $stmt->execute([$desc, trim((string)($it['unit'] ?? 'm²')), max(0, (float)($it['rate'] ?? 0)), $i + 1]);
            }
            json_out(['ok' => true, 'price_list' => q('SELECT * FROM price_list ORDER BY sort_order, id')->fetchAll()]);
        }

        if ($route === 'admin/test-email' && $method === 'POST') {
            $to = get_setting('email', 'Johnkildunne@gmail.com');
            $res = send_mail(
                $to,
                'Test Email — John Kildunne Plastering Website',
                "Your website email settings are working properly! New quote requests and customer invoices will now send smoothly.",
                email_shell('Email Is Working', '<p>Great news — your website email connection is working properly.</p><p>Quote booking notifications, written quotes, and customer invoices will now send smoothly.</p>', 'Open Admin Portal', base_url() . '/admin/')
            );
            json_out($res);
        }

        if ($route === 'admin/backup' && $method === 'GET') {
            $data = [
                'exported_at' => date('c'),
                'settings' => array_diff_key(all_settings(), array_flip(['smtp_pass', 'google_api_key', 'google_oauth_client_secret'])),
                'bookings' => q('SELECT * FROM bookings')->fetchAll(),
                'quotes' => array_map('hydrate_quote', q('SELECT * FROM quotes')->fetchAll()),
                'invoices' => array_map('hydrate_invoice', q('SELECT * FROM invoices')->fetchAll()),
                'reviews' => q('SELECT * FROM reviews')->fetchAll(),
                'photos' => q('SELECT * FROM photos')->fetchAll(),
                'price_list' => q('SELECT * FROM price_list')->fetchAll(),
            ];
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="john-kildunne-backup-' . date('Y-m-d') . '.json"');
            echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($route === 'admin/change-password' && $method === 'POST') {
            $in = json_body();
            $cur = (string)($in['current_password'] ?? '');
            $new = (string)($in['new_password'] ?? '');
            $row = q('SELECT password_hash FROM admins WHERE id = ?', [$admin['id']])->fetch();
            if (!$row || !password_verify($cur, (string)$row['password_hash'])) {
                json_out(['error' => 'Current password is incorrect.'], 422);
            }
            if (strlen($new) < 8) json_out(['error' => 'New password must be at least 8 characters.'], 422);
            q('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
            json_out(['ok' => true]);
        }
    }

    json_out(['error' => 'Endpoint not found.'], 404);
} catch (Throwable $e) {
    json_out(['error' => $e->getMessage()], 500);
}
