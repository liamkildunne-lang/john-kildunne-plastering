<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$type = ($_GET['type'] ?? '') === 'quote' ? 'quote' : 'invoice';
$token = trim((string)($_GET['token'] ?? ''));
$s = all_settings();
$biz = $s['business_name'] ?? 'John Kildunne Plastering';
$phone = $s['phone'] ?? '07832 109650';
$email = $s['email'] ?? 'Johnkildunne@gmail.com';

$doc = null;
$items = [];
$payments = [];
if ($token !== '') {
    if ($type === 'quote') {
        $doc = q('SELECT * FROM quotes WHERE token = ?', [$token])->fetch();
        if ($doc) {
            $items = q('SELECT * FROM quote_items WHERE quote_id = ? ORDER BY sort_order, id', [$doc['id']])->fetchAll();
        }
    } else {
        $doc = q('SELECT * FROM invoices WHERE token = ?', [$token])->fetch();
        if ($doc) {
            $items = q('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order, id', [$doc['id']])->fetchAll();
            $payments = q('SELECT * FROM invoice_payments WHERE invoice_id = ? ORDER BY paid_date DESC, id DESC', [$doc['id']])->fetchAll();
        }
    }
}

if (!$doc) {
    http_response_code(404);
    ?>
    <!doctype html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Document Not Found | <?= h($biz) ?></title><link rel="stylesheet" href="/assets/css/site.css?v=1"></head>
    <body class="doc-page"><div class="doc-sheet" style="padding:48px;text-align:center">
    <h1>Document Not Found</h1><p>This link may have expired or been mistyped. Call John on <a href="tel:<?= h(clean_phone($phone)) ?>"><?= h($phone) ?></a> for a fresh copy.</p>
    <a href="/" class="btn btn-green">Back to Homepage</a></div></body></html>
    <?php
    exit;
}

$number = $type === 'quote' ? $doc['quote_number'] : $doc['invoice_number'];
$paid = 0.0;
$balance = (float)$doc['total'];
$status = (string)$doc['status'];
if ($type === 'invoice') {
    $paid = round(array_reduce($payments, fn($a, $p) => $a + (float)$p['amount'], 0.0), 2);
    $balance = max(0.0, round((float)$doc['total'] - $paid, 2));
    if ($balance <= 0.004 && (float)$doc['total'] > 0) $status = 'paid';
    elseif ($doc['due_date'] !== '' && $doc['due_date'] < date('Y-m-d')) $status = 'overdue';
    elseif ($paid > 0) $status = 'part_paid';
    elseif ($status === 'sent') $status = 'unpaid';
}
$statusLabel = [
    'draft' => 'Draft', 'sent' => 'Sent', 'unpaid' => 'Unpaid',
    'part_paid' => 'Part Paid', 'overdue' => 'Overdue', 'paid' => 'Paid in Full',
    'accepted' => 'Accepted',
][$status] ?? ucfirst($status);
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= ucfirst($type) ?> <?= h($number) ?> | <?= h($biz) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/site.css?v=1">
</head>
<body class="doc-page">
    <div class="doc-toolbar no-print">
        <a href="/" class="btn btn-outline btn-sm">&larr; <?= h($biz) ?></a>
        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            <span class="status-chip <?= h($status) ?>"><?= h($statusLabel) ?></span>
            <a href="/api/pdf?type=<?= h($type) ?>&amp;token=<?= urlencode($token) ?>" class="btn btn-primary btn-sm" download>Download PDF</a>
            <button type="button" class="btn btn-green btn-sm" id="print-btn">Print</button>
        </div>
    </div>

    <article class="doc-sheet">
        <header class="doc-header">
            <div class="doc-header-brand">
                <img src="/assets/logo-sm.png" width="68" height="68" alt="<?= h($biz) ?>">
                <div>
                    <h1><?= h($biz) ?></h1>
                    <p><?= h($s['street_address'] ?? '') ?>, <?= h($s['locality'] ?? 'Thelwall') ?>, <?= h($s['town'] ?? 'Warrington') ?>, <?= h($s['postcode'] ?? 'WA4 2JA') ?></p>
                    <p>Tel: <?= h($phone) ?> &bull; <?= h($email) ?><?= !empty($s['vat_registered']) && !empty($s['vat_number']) ? ' &bull; VAT: ' . h($s['vat_number']) : '' ?></p>
                </div>
            </div>
            <div class="doc-badge">
                <div class="doc-type"><?= $type === 'quote' ? 'Quote' : 'Invoice' ?></div>
                <div class="doc-num"><?= h($number) ?></div>
            </div>
        </header>

        <div class="doc-body">
            <div class="doc-meta-grid">
                <div>
                    <span class="doc-label">Prepared For</span>
                    <strong style="font-size:1.05rem;display:block"><?= h($doc['customer_name']) ?></strong>
                    <?php if (!empty($doc['customer_addr'])): ?><div style="color:var(--ink-700)"><?= nl2br(h($doc['customer_addr'])) ?></div><?php endif; ?>
                    <?php if (!empty($doc['customer_phone'])): ?><div style="color:var(--ink-700)"><?= h($doc['customer_phone']) ?></div><?php endif; ?>
                    <?php if (!empty($doc['customer_email'])): ?><div style="color:var(--ink-700)"><?= h($doc['customer_email']) ?></div><?php endif; ?>
                </div>
                <div style="text-align:right">
                    <span class="doc-label"><?= $type === 'quote' ? 'Quote Details' : 'Invoice Details' ?></span>
                    <div><strong>Issued:</strong> <?= h($doc['issue_date']) ?></div>
                    <?php if ($type === 'quote'): ?>
                        <div><strong>Valid Until:</strong> <?= h($doc['valid_until']) ?></div>
                        <?php if (!empty($doc['work_date'])): ?>
                            <div><strong>Scheduled Work:</strong> <?= h($doc['work_date']) ?><?= (!empty($doc['work_end_date']) && $doc['work_end_date'] !== $doc['work_date']) ? ' to ' . h($doc['work_end_date']) : '' ?></div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div><strong>Due Date:</strong> <?= h($doc['due_date']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($doc['job_title'])): ?>
                        <div style="margin-top:6px"><strong>Project:</strong> <?= h($doc['job_title']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Description</th>
                        <th class="num">Qty</th>
                        <th class="num">Rate</th>
                        <th class="num">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td><?= h($it['description']) ?></td>
                            <td class="num"><?= rtrim(rtrim(number_format((float)$it['qty'], 2), '0'), '.') ?> <?= h($it['unit']) ?></td>
                            <td class="num"><?= money((float)$it['unit_rate']) ?></td>
                            <td class="num"><strong><?= money((float)$it['line_total']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <table class="doc-totals">
                <tr><td>Subtotal</td><td style="text-align:right"><?= money((float)$doc['subtotal']) ?></td></tr>
                <?php if ((float)$doc['vat_rate'] > 0): ?>
                    <tr><td>VAT (<?= h((string)$doc['vat_rate']) ?>%)</td><td style="text-align:right"><?= money((float)$doc['vat_amount']) ?></td></tr>
                <?php endif; ?>
                <tr class="grand"><td>Total</td><td style="text-align:right"><?= money((float)$doc['total']) ?></td></tr>
                <?php if ($type === 'invoice' && $paid > 0): ?>
                    <tr><td style="color:#166534">Paid to Date</td><td style="text-align:right;color:#166534">-<?= money($paid) ?></td></tr>
                    <tr class="grand"><td>Balance Due</td><td style="text-align:right"><?= money($balance) ?></td></tr>
                <?php endif; ?>
            </table>

            <?php if ($type === 'invoice' && (!empty($s['sort_code']) || !empty($s['account_number']))): ?>
                <div class="doc-bank">
                    <span class="doc-label">Bank Transfer Details</span>
                    <?php if (!empty($s['bank_name'])): ?><div><strong>Bank:</strong> <?= h($s['bank_name']) ?></div><?php endif; ?>
                    <div><strong>Account Name:</strong> <?= h($s['account_name'] ?: $biz) ?></div>
                    <?php if (!empty($s['sort_code'])): ?><div><strong>Sort Code:</strong> <?= h($s['sort_code']) ?></div><?php endif; ?>
                    <?php if (!empty($s['account_number'])): ?><div><strong>Account Number:</strong> <?= h($s['account_number']) ?></div><?php endif; ?>
                    <div><strong>Payment Reference:</strong> <?= h($number) ?></div>
                </div>
            <?php endif; ?>

            <?php if (!empty($doc['notes'])): ?>
                <div style="margin-top:22px;font-size:0.92rem;color:var(--ink-700)">
                    <span class="doc-label">Notes</span>
                    <?= nl2br(h($doc['notes'])) ?>
                </div>
            <?php endif; ?>

            <?php if ($type === 'quote' && !empty($doc['terms'])): ?>
                <div style="margin-top:20px;font-size:0.86rem;color:var(--ink-500);border-top:1px solid var(--plaster-200);padding-top:16px">
                    <span class="doc-label">Terms &amp; Aftercare</span>
                    <?= nl2br(h($doc['terms'])) ?>
                </div>
            <?php endif; ?>

            <?php if ($type === 'quote'): ?>
                <div class="accept-box" id="accept-box">
                    <?php if ($status === 'accepted'): ?>
                        <strong style="color:#166534;font-size:1.05rem">&#10003; Quote Accepted</strong>
                        <p style="margin:6px 0 0;font-size:0.92rem">Accepted by <?= h($doc['accepted_by'] ?: $doc['customer_name']) ?> on <?= h(substr((string)$doc['accepted_at'], 0, 10)) ?>. John will confirm your start date shortly.</p>
                    <?php else: ?>
                        <h3 style="font-size:1.2rem;margin-bottom:6px">Happy to Go Ahead?</h3>
                        <p style="font-size:0.92rem;margin-bottom:14px">Click below to accept this quote online and let John know you'd like to book the work in.</p>
                        <div style="display:flex;gap:10px;flex-wrap:wrap">
                            <input type="text" id="accept-name" placeholder="Your full name" value="<?= h($doc['customer_name']) ?>" style="padding:10px 12px;border:1.5px solid var(--green-700);border-radius:6px;flex:1;min-width:190px">
                            <button type="button" class="btn btn-green" id="accept-btn" data-token="<?= h($token) ?>">Accept Quote Online</button>
                        </div>
                        <div id="accept-msg" style="margin-top:10px;font-weight:700;font-size:0.92rem"></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <script>
      document.getElementById('print-btn')?.addEventListener('click', () => window.print());
      document.getElementById('accept-btn')?.addEventListener('click', async e => {
        const btn = e.currentTarget;
        const msg = document.getElementById('accept-msg');
        btn.disabled = true;
        btn.textContent = 'Confirming...';
        try {
          const res = await fetch('/api/quote/accept', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ token: btn.dataset.token, name: document.getElementById('accept-name')?.value || '' })
          });
          const data = await res.json();
          if (data.ok) {
            document.getElementById('accept-box').innerHTML = '<strong style="color:#166534;font-size:1.05rem">&#10003; Thank you! Quote Accepted</strong><p style="margin:6px 0 0;font-size:0.92rem">John has been notified and will be in touch to confirm your start date.</p>';
          } else {
            msg.style.color = '#991b1b';
            msg.textContent = data.error || 'Could not accept quote right now.';
            btn.disabled = false;
            btn.textContent = 'Accept Quote Online';
          }
        } catch (err) {
          msg.style.color = '#991b1b';
          msg.textContent = 'Network error. Please call John directly.';
          btn.disabled = false;
          btn.textContent = 'Accept Quote Online';
        }
      });
    </script>
</body>
</html>
