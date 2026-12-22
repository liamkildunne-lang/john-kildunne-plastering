<?php
declare(strict_types=1);

/**
 * Zero-dependency pure-PHP 1.4 A4 PDF generator for Quotes & Invoices.
 * Renders John Kildunne Plastering branded header, embedded logo JPEG,
 * itemised table with word-wrapping & pagination, totals, bank details / terms.
 */
final class JkpPdf
{
    private float $pageW = 595.28; // A4 portrait pt
    private float $pageH = 841.89;
    private array $pages = [];
    private int $cur = -1;
    private ?string $logoJpeg = null;
    private int $logoW = 0;
    private int $logoH = 0;

    public function setLogoPng(string $pngPath, array $bgRgb = [4, 50, 27]): void
    {
        if (!is_file($pngPath) || !function_exists('imagecreatefrompng')) return;
        $src = @imagecreatefrompng($pngPath);
        if (!$src) return;
        $w = imagesx($src);
        $h = imagesy($src);
        $canvas = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($canvas, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
        imagefill($canvas, 0, 0, $bg);
        imagealphablending($canvas, true);
        imagecopy($canvas, $src, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($canvas, null, 92);
        $bin = (string)ob_get_clean();
        imagedestroy($src);
        imagedestroy($canvas);
        if ($bin !== '') {
            $this->logoJpeg = $bin;
            $this->logoW = $w;
            $this->logoH = $h;
        }
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->cur = count($this->pages) - 1;
    }

    private function write(string $cmd): void
    {
        $this->pages[$this->cur] .= $cmd . "\n";
    }

    private function rgb(array $c): string
    {
        return sprintf('%.3F %.3F %.3F', $c[0] / 255, $c[1] / 255, $c[2] / 255);
    }

    public function rect(float $x, float $yTop, float $w, float $h, array $fillRgb): void
    {
        $y = $this->pageH - $yTop - $h;
        $this->write($this->rgb($fillRgb) . ' rg ' . sprintf('%.2F %.2F %.2F %.2F re f', $x, $y, $w, $h));
    }

    public function rectBorder(float $x, float $yTop, float $w, float $h, array $strokeRgb, float $lw = 0.7): void
    {
        $y = $this->pageH - $yTop - $h;
        $this->write(sprintf('%.2F w ', $lw) . $this->rgb($strokeRgb) . ' RG ' . sprintf('%.2F %.2F %.2F %.2F re S', $x, $y, $w, $h));
    }

    public function line(float $x1, float $y1Top, float $x2, float $y2Top, array $strokeRgb, float $lw = 0.8): void
    {
        $y1 = $this->pageH - $y1Top;
        $y2 = $this->pageH - $y2Top;
        $this->write(sprintf('%.2F w ', $lw) . $this->rgb($strokeRgb) . ' RG ' . sprintf('%.2F %.2F m %.2F %.2F l S', $x1, $y1, $x2, $y2));
    }

    public function drawLogo(float $x, float $yTop, float $size): void
    {
        if ($this->logoJpeg === null) return;
        $y = $this->pageH - $yTop - $size;
        $this->write(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /Logo Do Q', $size, $size, $x, $y));
    }

    public static function toWinAnsi(string $utf8): string
    {
        if (function_exists('iconv')) {
            $conv = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $utf8);
            if ($conv !== false) return $conv;
        }
        $map = [
            '£' => "\xA3", '²' => "\xB2", '³' => "\xB3", '×' => "\xD7",
            '–' => "\x96", '—' => "\x97", '•' => "\x95", '’' => "\x92",
            '‘' => "\x91", '“' => "\x93", '”' => "\x94", '€' => "\x80",
        ];
        $s = strtr($utf8, $map);
        return preg_replace('/[^\x09\x0A\x0D\x20-\xFF]/', '', $s) ?? '';
    }

    private function esc(string $text): string
    {
        $win = self::toWinAnsi($text);
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $win);
    }

    /** Approximate Helvetica character width in pt (conservative for clean wrapping). */
    public function measureWidth(string $text, float $size, bool $bold = false): float
    {
        $win = self::toWinAnsi($text);
        $len = strlen($win);
        if ($len === 0) return 0.0;
        $narrow = 'iltjfI.,:;!|\'"()[] ';
        $wide = 'mwMW@%#QGOD£';
        $sum = 0.0;
        for ($i = 0; $i < $len; $i++) {
            $ch = $win[$i];
            if (str_contains($narrow, $ch)) $sum += 0.27;
            elseif (str_contains($wide, $ch)) $sum += 0.72;
            elseif (ctype_upper($ch)) $sum += 0.62;
            elseif (ctype_digit($ch)) $sum += 0.52;
            else $sum += 0.48;
        }
        return $sum * $size * ($bold ? 1.02 : 1.0);
    }

    public function wrapText(string $text, float $maxWidth, float $size, bool $bold = false): array
    {
        $lines = [];
        foreach (preg_split('/\r?\n/', $text) ?: [''] as $para) {
            $para = trim($para);
            if ($para === '') {
                $lines[] = '';
                continue;
            }
            $words = preg_split('/\s+/', $para) ?: [];
            $cur = '';
            foreach ($words as $w) {
                $cand = $cur === '' ? $w : ($cur . ' ' . $w);
                if ($this->measureWidth($cand, $size, $bold) <= $maxWidth || $cur === '') {
                    $cur = $cand;
                } else {
                    $lines[] = $cur;
                    $cur = $w;
                }
            }
            if ($cur !== '') $lines[] = $cur;
        }
        return $lines;
    }

    public function text(float $x, float $yTop, string $str, float $size, array $rgb, bool $bold = false, string $align = 'L'): void
    {
        $font = $bold ? 'F2' : 'F1';
        $drawX = $x;
        if ($align === 'R') {
            $drawX = $x - $this->measureWidth($str, $size, $bold);
        } elseif ($align === 'C') {
            $drawX = $x - ($this->measureWidth($str, $size, $bold) / 2);
        }
        $baseline = $this->pageH - $yTop - ($size * 0.78);
        $this->write('BT ' . $this->rgb($rgb) . " rg /$font " . sprintf('%.2F', $size) . ' Tf '
            . sprintf('%.2F %.2F Td (%s) Tj ET', $drawX, $baseline, $this->esc($str)));
    }

    public function output(): string
    {
        $objects = [];
        $addObj = function (string $body) use (&$objects): int {
            $objects[] = $body;
            return count($objects);
        };

        $catalogId = $addObj('');
        $pagesId   = $addObj('');
        $f1Id      = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $f2Id      = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');

        $logoId = null;
        if ($this->logoJpeg !== null) {
            $logoId = $addObj(
                "<< /Type /XObject /Subtype /Image /Width {$this->logoW} /Height {$this->logoH} "
                . "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($this->logoJpeg)
                . " >>\nstream\n" . $this->logoJpeg . "\nendstream"
            );
        }

        $xobjRes = $logoId !== null ? "/XObject << /Logo $logoId 0 R >>" : '';
        $pageKids = [];
        foreach ($this->pages as $stream) {
            $contentId = $addObj('<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream");
            $pageKids[] = $addObj(
                "<< /Type /Page /Parent $pagesId 0 R /MediaBox [0 0 595.28 841.89] "
                . "/Resources << /Font << /F1 $f1Id 0 R /F2 $f2Id 0 R >> $xobjRes >> "
                . "/Contents $contentId 0 R >>"
            );
        }

        $kidsStr = implode(' ', array_map(fn($id) => "$id 0 R", $pageKids));
        $objects[$pagesId - 1] = "<< /Type /Pages /Kids [$kidsStr] /Count " . count($pageKids) . " >>";
        $objects[$catalogId - 1] = "<< /Type /Catalog /Pages $pagesId 0 R >>";

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $num = $i + 1;
            $pdf .= "$num 0 obj\n$body\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size $count /Root $catalogId 0 R >>\nstartxref\n$xrefPos\n%%EOF\n";
        return $pdf;
    }
}

function render_document_pdf(string $type, array $doc, array $items, array $payments, array $s): string
{
    $isQuote = ($type === 'quote');
    $green900 = [4, 50, 27];
    $green950 = [2, 35, 18];
    $gold500  = [214, 154, 32];
    $gold400  = [229, 173, 54];
    $plaster50  = [250, 248, 244];
    $plaster200 = [228, 220, 205];
    $ink900 = [20, 28, 23];
    $ink700 = [53, 65, 57];
    $ink500 = [90, 103, 95];
    $white  = [255, 255, 255];
    $cream  = [230, 222, 206];
    $paidGreen = [22, 101, 52];

    $biz   = (string)($s['business_name'] ?? 'John Kildunne Plastering');
    $phone = (string)($s['phone'] ?? '07832 109650');
    $email = (string)($s['email'] ?? 'Johnkildunne@gmail.com');
    $addrLine = implode(', ', array_filter([
        $s['street_address'] ?? '',
        $s['locality'] ?? 'Thelwall',
        $s['town'] ?? 'Warrington',
        $s['postcode'] ?? 'WA4 2JA',
    ]));
    $vatLine = (!empty($s['vat_registered']) && !empty($s['vat_number'])) ? '  •  VAT: ' . $s['vat_number'] : '';
    $number = (string)($isQuote ? $doc['quote_number'] : $doc['invoice_number']);

    $margin = 40.0;
    $contentW = 595.28 - ($margin * 2); // 515.28 pt
    $rightX = 595.28 - $margin;

    $pdf = new JkpPdf();
    $pdf->setLogoPng(PUBLIC_ROOT . '/assets/logo-sm.png', $green900);
    $pdf->addPage();

    // Header band
    $headerH = 108.0;
    $pdf->rect(0, 0, 595.28, $headerH, $green900);
    $pdf->rect(0, $headerH, 595.28, 4.5, $gold500);
    $pdf->drawLogo($margin, 22, 64);

    $brandX = $margin + 78;
    $pdf->text($brandX, 27, $biz, 17, $white, true);
    $pdf->text($brandX, 51, $addrLine, 9, $cream, false);
    $pdf->text($brandX, 65, "Tel: $phone  •  $email$vatLine", 9, $cream, false);

    $pdf->text($rightX, 30, $isQuote ? 'QUOTE' : 'INVOICE', 22, $gold400, true, 'R');
    $pdf->text($rightX, 59, $number, 11.5, $white, true, 'R');

    $y = $headerH + 30;

    // Customer & Meta two-column block
    $pdf->text($margin, $y, 'PREPARED FOR', 8, $gold500, true);
    $pdf->text($rightX, $y, $isQuote ? 'QUOTE DETAILS' : 'INVOICE DETAILS', 8, $gold500, true, 'R');
    $y += 15;

    $ly = $y;
    $pdf->text($margin, $ly, (string)$doc['customer_name'], 11.5, $ink900, true);
    $ly += 15;
    if (!empty($doc['customer_addr'])) {
        foreach ($pdf->wrapText((string)$doc['customer_addr'], 260, 9.2) as $line) {
            $pdf->text($margin, $ly, $line, 9.2, $ink700);
            $ly += 13;
        }
    }
    if (!empty($doc['customer_phone'])) {
        $pdf->text($margin, $ly, (string)$doc['customer_phone'], 9.2, $ink700);
        $ly += 13;
    }
    if (!empty($doc['customer_email'])) {
        $pdf->text($margin, $ly, (string)$doc['customer_email'], 9.2, $ink700);
        $ly += 13;
    }

    $ry = $y;
    $pdf->text($rightX, $ry, 'Issued: ' . (string)$doc['issue_date'], 9.5, $ink700, false, 'R');
    $ry += 14;
    if ($isQuote) {
        $pdf->text($rightX, $ry, 'Valid Until: ' . (string)$doc['valid_until'], 9.5, $ink700, false, 'R');
        $ry += 14;
        if (!empty($doc['work_date'])) {
            $sched = (string)$doc['work_date'] . ((!empty($doc['work_end_date']) && $doc['work_end_date'] !== $doc['work_date']) ? ' to ' . $doc['work_end_date'] : '');
            $pdf->text($rightX, $ry, 'Scheduled Work: ' . $sched, 9.5, $green950, true, 'R');
            $ry += 14;
        }
    } else {
        $pdf->text($rightX, $ry, 'Due Date: ' . (string)$doc['due_date'], 9.5, $ink700, true, 'R');
        $ry += 14;
    }
    if (!empty($doc['job_title'])) {
        $pdf->text($rightX, $ry, 'Project: ' . (string)$doc['job_title'], 9.5, $ink900, true, 'R');
        $ry += 14;
    }

    $y = max($ly, $ry) + 18;

    // Table header drawer (reused if paginating)
    $colDescX = $margin + 8;
    $colDescW = 290.0;
    $colQtyX  = $margin + 372;
    $colRateX = $margin + 442;
    $colAmtX  = $rightX - 8;

    $drawTableHeader = function () use ($pdf, $margin, $contentW, &$y, $plaster50, $green900, $colDescX, $colQtyX, $colRateX, $colAmtX): void {
        $pdf->rect($margin, $y, $contentW, 24, $plaster50);
        $pdf->line($margin, $y, $margin + $contentW, $y, $green900, 1.4);
        $pdf->line($margin, $y + 24, $margin + $contentW, $y + 24, $green900, 1.4);
        $pdf->text($colDescX, $y + 8, 'DESCRIPTION', 8, $green900, true);
        $pdf->text($colQtyX, $y + 8, 'QTY', 8, $green900, true, 'R');
        $pdf->text($colRateX, $y + 8, 'RATE', 8, $green900, true, 'R');
        $pdf->text($colAmtX, $y + 8, 'AMOUNT', 8, $green900, true, 'R');
        $y += 24;
    };

    $drawTableHeader();

    $rowIdx = 0;
    foreach ($items as $it) {
        $lines = $pdf->wrapText((string)$it['description'], $colDescW, 9.5);
        $rowH = max(24.0, (count($lines) * 13.0) + 12.0);
        if ($y + $rowH > 770) {
            $pdf->addPage();
            $y = 44;
            $drawTableHeader();
        }
        if ($rowIdx % 2 === 1) {
            $pdf->rect($margin, $y, $contentW, $rowH, [252, 251, 248]);
        }
        $ty = $y + 8;
        foreach ($lines as $ln) {
            $pdf->text($colDescX, $ty, $ln, 9.5, $ink900);
            $ty += 13;
        }
        $qtyStr = rtrim(rtrim(number_format((float)$it['qty'], 2), '0'), '.') . ' ' . (string)$it['unit'];
        $pdf->text($colQtyX, $y + 8, $qtyStr, 9.3, $ink700, false, 'R');
        $pdf->text($colRateX, $y + 8, money((float)$it['unit_rate']), 9.3, $ink700, false, 'R');
        $pdf->text($colAmtX, $y + 8, money((float)$it['line_total']), 9.5, $ink900, true, 'R');

        $y += $rowH;
        $pdf->line($margin, $y, $margin + $contentW, $y, $plaster200, 0.6);
        $rowIdx++;
    }

    // Ensure room for totals block
    if ($y + 110 > 785) {
        $pdf->addPage();
        $y = 44;
    }

    // Totals block
    $y += 14;
    $totLabelX = $rightX - 185;
    $pdf->text($totLabelX, $y, 'Subtotal', 10, $ink700);
    $pdf->text($colAmtX, $y, money((float)$doc['subtotal']), 10, $ink900, false, 'R');
    $y += 16;

    if ((float)$doc['vat_rate'] > 0) {
        $pdf->text($totLabelX, $y, 'VAT (' . rtrim(rtrim(number_format((float)$doc['vat_rate'], 2), '0'), '.') . '%)', 10, $ink700);
        $pdf->text($colAmtX, $y, money((float)$doc['vat_amount']), 10, $ink900, false, 'R');
        $y += 16;
    }

    $pdf->line($totLabelX, $y, $rightX, $y, $green900, 1.4);
    $y += 8;
    $pdf->text($totLabelX, $y, 'Total', 13, $green950, true);
    $pdf->text($colAmtX, $y, money((float)$doc['total']), 13, $green950, true, 'R');
    $y += 22;

    if (!$isQuote) {
        $paid = round(array_reduce($payments, fn($a, $p) => $a + (float)$p['amount'], 0.0), 2);
        $balance = max(0.0, round((float)$doc['total'] - $paid, 2));
        if ($paid > 0) {
            $pdf->text($totLabelX, $y, 'Paid to Date', 10, $paidGreen);
            $pdf->text($colAmtX, $y, '-' . money($paid), 10, $paidGreen, false, 'R');
            $y += 16;
            $pdf->line($totLabelX, $y, $rightX, $y, $green900, 1.2);
            $y += 8;
            $pdf->text($totLabelX, $y, 'Balance Due', 12, $green950, true);
            $pdf->text($colAmtX, $y, money($balance), 12, $green950, true, 'R');
            $y += 22;
        }
    }

    // Bank transfer details box for invoices
    if (!$isQuote && (!empty($s['sort_code']) || !empty($s['account_number']))) {
        $bankLines = ['BANK TRANSFER DETAILS'];
        if (!empty($s['bank_name'])) $bankLines[] = 'Bank: ' . $s['bank_name'];
        $bankLines[] = 'Account Name: ' . ($s['account_name'] ?: $biz);
        if (!empty($s['sort_code'])) $bankLines[] = 'Sort Code: ' . $s['sort_code'];
        if (!empty($s['account_number'])) $bankLines[] = 'Account Number: ' . $s['account_number'];
        $bankLines[] = 'Payment Reference: ' . $number;
        $boxH = (count($bankLines) * 14.0) + 18.0;
        if ($y + $boxH > 775) { $pdf->addPage(); $y = 44; }
        $pdf->rect($margin, $y, $contentW, $boxH, $plaster50);
        $pdf->rect($margin, $y, 4, $boxH, $gold500);
        $by = $y + 10;
        foreach ($bankLines as $idx => $bl) {
            $pdf->text($margin + 14, $by, $bl, $idx === 0 ? 8 : 9.5, $idx === 0 ? $gold500 : $ink900, $idx === 0 || $idx === count($bankLines) - 1);
            $by += 14;
        }
        $y += $boxH + 16;
    }

    // Notes
    if (!empty($doc['notes'])) {
        $nLines = $pdf->wrapText((string)$doc['notes'], $contentW, 9.2);
        if ($y + 20 + count($nLines) * 13 > 775) { $pdf->addPage(); $y = 44; }
        $pdf->text($margin, $y, 'NOTES', 8, $gold500, true);
        $y += 14;
        foreach ($nLines as $nl) {
            $pdf->text($margin, $y, $nl, 9.2, $ink700);
            $y += 13;
        }
        $y += 12;
    }

    // Terms & aftercare for quotes
    if ($isQuote && !empty($doc['terms'])) {
        $tLines = $pdf->wrapText((string)$doc['terms'], $contentW, 8.6);
        if ($y + 28 + count($tLines) * 12 > 775) { $pdf->addPage(); $y = 44; }
        $pdf->line($margin, $y, $rightX, $y, $plaster200, 0.8);
        $y += 12;
        $pdf->text($margin, $y, 'TERMS & AFTERCARE', 8, $gold500, true);
        $y += 13;
        foreach ($tLines as $tl) {
            $pdf->text($margin, $y, $tl, 8.6, $ink500);
            $y += 12;
        }
        $y += 14;
    }

    // Friendly call-to-action footer line for quotes (especially when shared via WhatsApp!)
    if ($isQuote) {
        if ($y + 34 > 785) { $pdf->addPage(); $y = 44; }
        $pdf->rect($margin, $y, $contentW, 30, [231, 239, 233]);
        $pdf->rect($margin, $y, 4, 30, $green900);
        $pdf->text(
            $margin + 14,
            $y + 10.5,
            "Happy to go ahead or have a question? Call $phone or reply on WhatsApp anytime.",
            9.2,
            $green950,
            true
        );
    }

    // Subtle bottom brand line on bottom of final page
    $pdf->line($margin, 804, $rightX, 804, $plaster200, 0.6);
    $pdf->text(297.64, 812, "$biz  •  $addrLine  •  $phone", 8, $ink500, false, 'C');

    return $pdf->output();
}
