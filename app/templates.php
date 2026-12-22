<?php
declare(strict_types=1);

function email_shell(string $heading, string $bodyHtml, ?string $ctaText = null, ?string $ctaUrl = null): string
{
    $biz = get_setting('business_name', 'John Kildunne Plastering');
    $phone = get_setting('phone', '07832 109650');
    $email = get_setting('email', 'Johnkildunne@gmail.com');
    $town = get_setting('locality', 'Thelwall') . ', ' . get_setting('town', 'Warrington');
    $logoUrl = base_url() . '/assets/logo-sm.png';

    $cta = '';
    if ($ctaText && $ctaUrl) {
        $cta = '<p style="margin:26px 0 6px"><a href="' . h($ctaUrl) . '" style="display:inline-block;background:#04321b;color:#ffffff;text-decoration:none;font-weight:700;padding:13px 24px;border-radius:6px;border-bottom:3px solid #d69a20">' . h($ctaText) . '</a></p>';
    }

    return '<!doctype html><html lang="en-GB"><body style="margin:0;padding:0;background:#f2ede3;font-family:Arial,Helvetica,sans-serif;color:#141c17">'
        . '<table width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr><td align="center" style="padding:28px 12px">'
        . '<table width="580" cellpadding="0" cellspacing="0" role="presentation" style="max-width:580px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e4dccd">'
        . '<tr><td style="background:#04321b;border-bottom:4px solid #d69a20;padding:20px 26px;color:#ffffff">'
        . '<table cellpadding="0" cellspacing="0" role="presentation"><tr>'
        . '<td style="padding-right:14px"><img src="' . h($logoUrl) . '" width="50" height="50" alt="' . h($biz) . '" style="display:block;border-radius:50%"></td>'
        . '<td><div style="font-family:Georgia,serif;font-size:20px;font-weight:700;line-height:1.15">' . h($biz) . '</div>'
        . '<div style="font-size:12px;color:#e5ad36;letter-spacing:0.06em;text-transform:uppercase;margin-top:3px">' . h($town) . '</div></td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="padding:28px 26px;font-size:15px;line-height:1.6">'
        . '<h1 style="font-family:Georgia,serif;font-size:22px;color:#04321b;margin:0 0 14px">' . h($heading) . '</h1>'
        . $bodyHtml . $cta
        . '</td></tr>'
        . '<tr><td style="background:#faf8f4;border-top:1px solid #e4dccd;padding:18px 26px;font-size:13px;color:#5c6960;line-height:1.5">'
        . '<strong>' . h($biz) . '</strong> &bull; ' . h($town) . '<br>'
        . 'Tel: <a href="tel:' . h(clean_phone($phone)) . '" style="color:#04321b;font-weight:700;text-decoration:none">' . h($phone) . '</a>'
        . ' &bull; <a href="mailto:' . h($email) . '" style="color:#04321b;text-decoration:none">' . h($email) . '</a>'
        . '</td></tr></table></td></tr></table></body></html>';
}

function send_booking_emails(array $booking): void
{
    $adminEmail = get_setting('email', (string)cfg('notify_email', 'Johnkildunne@gmail.com'));
    $biz = get_setting('business_name', 'John Kildunne Plastering');
    $phone = get_setting('phone', '07832 109650');
    $adminUrl = base_url() . '/admin/#bookings';
    $photos = json_decode((string)($booking['photos_json'] ?? '[]'), true) ?: [];

    // 1. Alert email to John
    $johnBody = '<p>A new quote visit request has been submitted on your website.</p>'
        . '<table width="100%" cellpadding="8" cellspacing="0" style="border-collapse:collapse;background:#faf8f4;border:1px solid #e4dccd;border-radius:6px;font-size:14px">'
        . '<tr><td style="border-bottom:1px solid #e4dccd;width:36%"><strong>Reference</strong></td><td style="border-bottom:1px solid #e4dccd">' . h($booking['ref']) . '</td></tr>'
        . '<tr><td style="border-bottom:1px solid #e4dccd"><strong>Customer</strong></td><td style="border-bottom:1px solid #e4dccd">' . h($booking['customer_name']) . '</td></tr>'
        . '<tr><td style="border-bottom:1px solid #e4dccd"><strong>Phone</strong></td><td style="border-bottom:1px solid #e4dccd"><a href="tel:' . h(clean_phone($booking['phone'])) . '" style="color:#04321b;font-weight:700">' . h($booking['phone']) . '</a></td></tr>'
        . '<tr><td style="border-bottom:1px solid #e4dccd"><strong>Email</strong></td><td style="border-bottom:1px solid #e4dccd">' . h($booking['email']) . '</td></tr>'
        . '<tr><td style="border-bottom:1px solid #e4dccd"><strong>Address / Postcode</strong></td><td style="border-bottom:1px solid #e4dccd">' . h(trim($booking['address'] . ' ' . $booking['postcode'])) . '</td></tr>'
        . '<tr><td style="border-bottom:1px solid #e4dccd"><strong>Work Needed</strong></td><td style="border-bottom:1px solid #e4dccd">' . h($booking['service_type']) . '</td></tr>'
        . '<tr><td style="border-bottom:1px solid #e4dccd"><strong>Preferred Visit</strong></td><td style="border-bottom:1px solid #e4dccd">' . h($booking['preferred_date'] ?: 'Flexible') . ' (' . h($booking['preferred_slot']) . ')</td></tr>'
        . ($booking['room_scope'] !== '' ? '<tr><td style="border-bottom:1px solid #e4dccd"><strong>Rooms / Size</strong></td><td style="border-bottom:1px solid #e4dccd">' . h($booking['room_scope']) . '</td></tr>' : '')
        . '<tr><td><strong>Details</strong></td><td>' . nl2br(h($booking['description'])) . '</td></tr>'
        . '</table>'
        . (count($photos) > 0 ? '<p style="margin-top:14px;font-size:14px;color:#37433b"><strong>' . count($photos) . ' photo(s) attached</strong> — open the Admin Portal to view them.</p>' : '');

    $johnText = "New quote request {$booking['ref']} from {$booking['customer_name']}\n"
        . "Phone: {$booking['phone']}\nEmail: {$booking['email']}\n"
        . "Location: {$booking['address']} {$booking['postcode']}\n"
        . "Service: {$booking['service_type']}\nPreferred visit: {$booking['preferred_date']} ({$booking['preferred_slot']})\n"
        . "Details: {$booking['description']}\n\nView in Admin: $adminUrl";

    send_mail($adminEmail, "New Quote Request ({$booking['ref']}): {$booking['customer_name']} — {$booking['postcode']}", $johnText, email_shell('New Quote Request', $johnBody, 'Open in Admin Portal', $adminUrl), $booking['email']);

    // 2. Confirmation email to customer
    $custBody = '<p>Hi ' . h($booking['customer_name']) . ',</p>'
        . '<p>Thank you for requesting a free quote with <strong>' . h($biz) . '</strong>. I have received your enquiry and will be in touch shortly to confirm your quote visit.</p>'
        . '<p style="background:#faf8f4;border-left:4px solid #d69a20;padding:12px 16px;margin:18px 0">'
        . '<strong>Booking Reference:</strong> ' . h($booking['ref']) . '<br>'
        . '<strong>Service:</strong> ' . h($booking['service_type']) . '<br>'
        . '<strong>Preferred Date:</strong> ' . h($booking['preferred_date'] ?: 'Flexible') . ' (' . h($booking['preferred_slot']) . ')'
        . '</p>'
        . '<p>If you need to change anything or speak to me sooner, feel free to give me a ring on <a href="tel:' . h(clean_phone($phone)) . '" style="color:#04321b;font-weight:700">' . h($phone) . '</a>.</p>'
        . '<p>Kind regards,<br><strong>John Kildunne</strong></p>';

    $custText = "Hi {$booking['customer_name']},\n\n"
        . "Thank you for contacting $biz. Your quote request ({$booking['ref']}) has been received.\n"
        . "Preferred visit: {$booking['preferred_date']} ({$booking['preferred_slot']}).\n"
        . "John will be in touch shortly. For urgent queries call $phone.\n\nKind regards,\nJohn Kildunne";

    send_mail($booking['email'], "Quote Request Received ({$booking['ref']}) — $biz", $custText, email_shell('Quote Request Received', $custBody, 'Visit Our Website', base_url()), $adminEmail);
}

function send_visit_confirmation_email(array $booking, string $visitWhen): array
{
    $biz = get_setting('business_name', 'John Kildunne Plastering');
    $phone = get_setting('phone', '07832 109650');
    $body = '<p>Hi ' . h($booking['customer_name']) . ',</p>'
        . '<p>Just confirming that I am booked in to visit your property to look at the job and provide a free, no-obligation quote.</p>'
        . '<p style="background:#faf8f4;border-left:4px solid #d69a20;padding:12px 16px;margin:18px 0">'
        . '<strong>Confirmed Visit:</strong> ' . h($visitWhen) . '<br>'
        . '<strong>Location:</strong> ' . h(trim($booking['address'] . ' ' . $booking['postcode'])) . '<br>'
        . '<strong>Reference:</strong> ' . h($booking['ref'])
        . '</p>'
        . '<p>If anything comes up and you need to rearrange, just call or text me on <strong>' . h($phone) . '</strong>.</p>'
        . '<p>Look forward to meeting you,<br><strong>John Kildunne</strong></p>';
    $text = "Hi {$booking['customer_name']},\n\nYour quote visit with $biz is confirmed for: $visitWhen.\nRef: {$booking['ref']}\nCall $phone to rearrange.\n\nJohn Kildunne";
    return send_mail($booking['email'], "Quote Visit Confirmed: $visitWhen — $biz", $text, email_shell('Quote Visit Confirmed', $body));
}

function send_quote_email(array $quote, array $items, bool $ccAdmin = true): array
{
    $biz = get_setting('business_name', 'John Kildunne Plastering');
    $adminEmail = get_setting('email', 'Johnkildunne@gmail.com');
    $url = base_url() . '/view.php?type=quote&token=' . urlencode($quote['token']);

    $rows = '';
    $textLines = [];
    foreach ($items as $it) {
        $rows .= '<tr>'
            . '<td style="padding:8px;border-bottom:1px solid #e4dccd">' . h($it['description']) . '</td>'
            . '<td style="padding:8px;border-bottom:1px solid #e4dccd;text-align:right;white-space:nowrap">' . h((string)$it['qty']) . ' ' . h($it['unit']) . '</td>'
            . '<td style="padding:8px;border-bottom:1px solid #e4dccd;text-align:right;white-space:nowrap">' . money((float)$it['line_total']) . '</td>'
            . '</tr>';
        $textLines[] = "- {$it['description']} ({$it['qty']} {$it['unit']}): " . money((float)$it['line_total']);
    }

    $body = '<p>Hi ' . h($quote['customer_name']) . ',</p>'
        . '<p>Thank you for having me round. Please find your quote <strong>' . h($quote['quote_number']) . '</strong> below' . ($quote['job_title'] ? ' for <strong>' . h($quote['job_title']) . '</strong>' : '') . '.</p>'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:16px 0;font-size:14px">'
        . '<tr style="background:#faf8f4"><th align="left" style="padding:8px;border-bottom:2px solid #04321b">Work</th><th align="right" style="padding:8px;border-bottom:2px solid #04321b">Qty</th><th align="right" style="padding:8px;border-bottom:2px solid #04321b">Amount</th></tr>'
        . $rows
        . '<tr><td colspan="2" align="right" style="padding:10px 8px;font-weight:700;font-size:16px">Total Quote</td><td align="right" style="padding:10px 8px;font-weight:700;font-size:16px;color:#04321b">' . money((float)$quote['total']) . '</td></tr>'
        . '</table>'
        . '<p style="font-size:13px;color:#5c6960">Valid until ' . h($quote['valid_until']) . '. Use the button below to view the full quote, print or save a PDF, and accept online.</p>';

    $text = "Hi {$quote['customer_name']},\n\n"
        . "Here is your quote {$quote['quote_number']} from $biz:\n"
        . implode("\n", $textLines)
        . "\n\nTotal: " . money((float)$quote['total'])
        . "\nValid until: {$quote['valid_until']}\n\n"
        . "View & accept online: $url\n\nJohn Kildunne";

    return send_mail($quote['customer_email'], "Quote {$quote['quote_number']} from $biz", $text, email_shell('Your Plastering Quote', $body, 'View & Accept Quote', $url), null, $ccAdmin ? $adminEmail : null);
}

function send_invoice_email(array $inv, array $items, bool $ccAdmin = true): array
{
    $biz = get_setting('business_name', 'John Kildunne Plastering');
    $adminEmail = get_setting('email', 'Johnkildunne@gmail.com');
    $bankName = get_setting('bank_name', '');
    $acctName = get_setting('account_name', $biz);
    $sortCode = get_setting('sort_code', '');
    $acctNum  = get_setting('account_number', '');
    $url = base_url() . '/view.php?type=invoice&token=' . urlencode($inv['token']);
    $balance = max(0, (float)$inv['total'] - (float)$inv['amount_paid']);

    $bankBlock = '';
    $bankText = '';
    if ($sortCode !== '' || $acctNum !== '') {
        $bankBlock = '<div style="background:#faf8f4;border-left:4px solid #d69a20;padding:12px 16px;margin:18px 0;font-size:14px">'
            . '<strong>Bank Transfer Details</strong><br>'
            . ($bankName ? 'Bank: ' . h($bankName) . '<br>' : '')
            . 'Account Name: ' . h($acctName) . '<br>'
            . ($sortCode ? 'Sort Code: ' . h($sortCode) . '<br>' : '')
            . ($acctNum ? 'Account Number: ' . h($acctNum) . '<br>' : '')
            . 'Reference: <strong>' . h($inv['invoice_number']) . '</strong></div>';
        $bankText = "\nBank Transfer Details:\n" . ($bankName ? "Bank: $bankName\n" : '') . "Account: $acctName\nSort Code: $sortCode\nAccount No: $acctNum\nRef: {$inv['invoice_number']}\n";
    }

    $rows = '';
    $textLines = [];
    foreach ($items as $it) {
        $rows .= '<tr>'
            . '<td style="padding:8px;border-bottom:1px solid #e4dccd">' . h($it['description']) . '</td>'
            . '<td style="padding:8px;border-bottom:1px solid #e4dccd;text-align:right;white-space:nowrap">' . money((float)$it['line_total']) . '</td>'
            . '</tr>';
        $textLines[] = "- {$it['description']}: " . money((float)$it['line_total']);
    }

    $body = '<p>Hi ' . h($inv['customer_name']) . ',</p>'
        . '<p>Thank you for your business! Please find your invoice <strong>' . h($inv['invoice_number']) . '</strong> below' . ($inv['job_title'] ? ' for <strong>' . h($inv['job_title']) . '</strong>' : '') . '.</p>'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:16px 0;font-size:14px">'
        . '<tr style="background:#faf8f4"><th align="left" style="padding:8px;border-bottom:2px solid #04321b">Description</th><th align="right" style="padding:8px;border-bottom:2px solid #04321b">Amount</th></tr>'
        . $rows
        . '<tr><td align="right" style="padding:10px 8px;font-weight:700;font-size:16px">Amount Due (by ' . h($inv['due_date']) . ')</td><td align="right" style="padding:10px 8px;font-weight:700;font-size:16px;color:#04321b">' . money($balance) . '</td></tr>'
        . '</table>'
        . $bankBlock
        . '<p style="font-size:13px;color:#5c6960">Click below to view, print, or save a PDF copy of your invoice.</p>';

    $text = "Hi {$inv['customer_name']},\n\n"
        . "Invoice {$inv['invoice_number']} from $biz:\n"
        . implode("\n", $textLines)
        . "\n\nAmount Due: " . money($balance) . " (due {$inv['due_date']})\n"
        . $bankText
        . "\nView / print invoice: $url\n\nThank you,\nJohn Kildunne";

    return send_mail($inv['customer_email'], "Invoice {$inv['invoice_number']} from $biz", $text, email_shell('Invoice ' . $inv['invoice_number'], $body, 'View / Print Invoice', $url), null, $ccAdmin ? $adminEmail : null);
}
