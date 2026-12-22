<?php
declare(strict_types=1);

/**
 * Pure-PHP ISO/IEC 18004 QR Code SVG generator.
 * Byte mode, Error Correction Level M, Versions 1–10 (up to 213 bytes).
 * Zero external dependencies; renders crisp scannable SVG compatible with
 * Google Authenticator and Microsoft Authenticator.
 */

function qr_gf_tables(): array
{
    static $tables = null;
    if ($tables !== null) return $tables;
    $exp = array_fill(0, 512, 0);
    $log = array_fill(0, 256, 0);
    $x = 1;
    for ($i = 0; $i < 255; $i++) {
        $exp[$i] = $x;
        $log[$x] = $i;
        $x <<= 1;
        if ($x & 0x100) $x ^= 0x11D;
    }
    for ($i = 255; $i < 512; $i++) {
        $exp[$i] = $exp[$i - 255];
    }
    $tables = [$exp, $log];
    return $tables;
}

function qr_gf_mul(int $a, int $b): int
{
    if ($a === 0 || $b === 0) return 0;
    [$exp, $log] = qr_gf_tables();
    return $exp[$log[$a] + $log[$b]];
}

function qr_rs_gen_poly(int $degree): array
{
    $poly = [1];
    [$exp] = qr_gf_tables();
    for ($i = 0; $i < $degree; $i++) {
        $next = array_fill(0, count($poly) + 1, 0);
        $factor = $exp[$i];
        foreach ($poly as $j => $coef) {
            $next[$j] ^= $coef;
            $next[$j + 1] ^= qr_gf_mul($coef, $factor);
        }
        $poly = $next;
    }
    return $poly;
}

function qr_rs_encode(array $data, int $ecLen): array
{
    $gen = qr_rs_gen_poly($ecLen);
    $buf = array_merge($data, array_fill(0, $ecLen, 0));
    $dataLen = count($data);
    for ($i = 0; $i < $dataLen; $i++) {
        $coef = $buf[$i];
        if ($coef !== 0) {
            for ($j = 0; $j < count($gen); $j++) {
                $buf[$i + $j] ^= qr_gf_mul($gen[$j], $coef);
            }
        }
    }
    return array_slice($buf, $dataLen, $ecLen);
}

function qr_version_specs(): array
{
    // Error Correction Level M: [totalDataCodewords, ecPerBlock, g1Blocks, g1Data, g2Blocks, g2Data, alignCenters]
    return [
        1  => [16,  10, 1, 16, 0, 0,  []],
        2  => [28,  16, 1, 28, 0, 0,  [6, 18]],
        3  => [44,  26, 1, 44, 0, 0,  [6, 22]],
        4  => [64,  18, 2, 32, 0, 0,  [6, 26]],
        5  => [86,  24, 2, 43, 0, 0,  [6, 30]],
        6  => [108, 16, 4, 27, 0, 0,  [6, 34]],
        7  => [124, 18, 4, 31, 0, 0,  [6, 22, 38]],
        8  => [154, 22, 2, 38, 2, 39, [6, 24, 42]],
        9  => [182, 22, 3, 36, 2, 37, [6, 26, 46]],
        10 => [216, 26, 4, 43, 1, 44, [6, 28, 50]],
    ];
}

function qr_pick_version(int $byteLen): int
{
    $specs = qr_version_specs();
    foreach ($specs as $ver => $sp) {
        $ccBits = $ver >= 10 ? 16 : 8;
        $capacityBytes = intdiv(($sp[0] * 8) - 4 - $ccBits, 8);
        if ($byteLen <= $capacityBytes) {
            return $ver;
        }
    }
    throw new InvalidArgumentException('QR payload too long for versions 1-10.');
}

function qr_encode_codewords(string $data, int $ver): array
{
    $sp = qr_version_specs()[$ver];
    [$totalData, $ecPerBlock, $g1B, $g1D, $g2B, $g2D] = $sp;

    $bits = '0100'; // Byte mode
    $ccBits = $ver >= 10 ? 16 : 8;
    $len = strlen($data);
    $bits .= str_pad(decbin($len), $ccBits, '0', STR_PAD_LEFT);
    for ($i = 0; $i < $len; $i++) {
        $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
    }

    $maxBits = $totalData * 8;
    $bits .= str_repeat('0', min(4, $maxBits - strlen($bits)));
    $rem = strlen($bits) % 8;
    if ($rem !== 0) {
        $bits .= str_repeat('0', 8 - $rem);
    }

    $codewords = [];
    $bitLen = strlen($bits);
    for ($i = 0; $i < $bitLen; $i += 8) {
        $codewords[] = (int)bindec(substr($bits, $i, 8));
    }

    $padBytes = [0xEC, 0x11];
    $pi = 0;
    while (count($codewords) < $totalData) {
        $codewords[] = $padBytes[$pi & 1];
        $pi++;
    }

    // Split into RS blocks
    $dataBlocks = [];
    $ecBlocks = [];
    $pos = 0;
    for ($b = 0; $b < $g1B; $b++) {
        $blk = array_slice($codewords, $pos, $g1D);
        $pos += $g1D;
        $dataBlocks[] = $blk;
        $ecBlocks[] = qr_rs_encode($blk, $ecPerBlock);
    }
    for ($b = 0; $b < $g2B; $b++) {
        $blk = array_slice($codewords, $pos, $g2D);
        $pos += $g2D;
        $dataBlocks[] = $blk;
        $ecBlocks[] = qr_rs_encode($blk, $ecPerBlock);
    }

    // Interleave data codewords, then EC codewords
    $out = [];
    $maxDataLen = max($g1D, $g2D);
    for ($i = 0; $i < $maxDataLen; $i++) {
        foreach ($dataBlocks as $blk) {
            if (isset($blk[$i])) $out[] = $blk[$i];
        }
    }
    for ($i = 0; $i < $ecPerBlock; $i++) {
        foreach ($ecBlocks as $blk) {
            $out[] = $blk[$i];
        }
    }
    return $out;
}

function qr_bch_format(int $data5): int
{
    $d = $data5 << 10;
    $gen = 0x537;
    for ($i = 14; $i >= 10; $i--) {
        if (($d >> $i) & 1) {
            $d ^= ($gen << ($i - 10));
        }
    }
    return (($data5 << 10) | $d) ^ 0x5412;
}

function qr_bch_version(int $ver): int
{
    $d = $ver << 12;
    $gen = 0x1F25;
    for ($i = 17; $i >= 12; $i--) {
        if (($d >> $i) & 1) {
            $d ^= ($gen << ($i - 12));
        }
    }
    return ($ver << 12) | $d;
}

function qr_place_finder(array &$mat, array &$res, int $r, int $c, int $size): void
{
    for ($dr = -1; $dr <= 7; $dr++) {
        for ($dc = -1; $dc <= 7; $dc++) {
            $rr = $r + $dr;
            $cc = $c + $dc;
            if ($rr < 0 || $rr >= $size || $cc < 0 || $cc >= $size) continue;
            $isDark = ($dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6) && (
                $dr === 0 || $dr === 6 || $dc === 0 || $dc === 6 ||
                ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4)
            );
            $mat[$rr][$cc] = $isDark ? 1 : 0;
            $res[$rr][$cc] = true;
        }
    }
}

function qr_place_alignment(array &$mat, array &$res, int $r, int $c): void
{
    for ($dr = -2; $dr <= 2; $dr++) {
        for ($dc = -2; $dc <= 2; $dc++) {
            $isDark = max(abs($dr), abs($dc)) === 2 || ($dr === 0 && $dc === 0);
            $mat[$r + $dr][$c + $dc] = $isDark ? 1 : 0;
            $res[$r + $dr][$c + $dc] = true;
        }
    }
}

function qr_place_format(array &$mat, int $mask, int $size): void
{
    // Level M indicator = 00
    $fmt = qr_bch_format((0b00 << 3) | $mask);
    // Bits around top-left finder
    $coords1 = [
        [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
        [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
    ];
    for ($i = 0; $i < 15; $i++) {
        $bit = ($fmt >> (14 - $i)) & 1;
        [$r1, $c1] = $coords1[$i];
        $mat[$r1][$c1] = $bit;
        if ($i < 7) {
            $mat[$size - 1 - $i][8] = $bit;
        } else {
            $mat[8][$size - 15 + $i] = $bit;
        }
    }
}

function qr_mask_fn(int $mask, int $r, int $c): bool
{
    return match ($mask) {
        0 => (($r + $c) % 2) === 0,
        1 => ($r % 2) === 0,
        2 => ($c % 3) === 0,
        3 => (($r + $c) % 3) === 0,
        4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
        5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
        6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
        7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
        default => false,
    };
}

function qr_penalty(array $mat, int $size): int
{
    $score = 0;
    // Rule 1: runs of 5+ same color in rows and columns
    for ($r = 0; $r < $size; $r++) {
        $run = 1;
        for ($c = 1; $c < $size; $c++) {
            if ($mat[$r][$c] === $mat[$r][$c - 1]) {
                $run++;
            } else {
                if ($run >= 5) $score += 3 + ($run - 5);
                $run = 1;
            }
        }
        if ($run >= 5) $score += 3 + ($run - 5);
    }
    for ($c = 0; $c < $size; $c++) {
        $run = 1;
        for ($r = 1; $r < $size; $r++) {
            if ($mat[$r][$c] === $mat[$r - 1][$c]) {
                $run++;
            } else {
                if ($run >= 5) $score += 3 + ($run - 5);
                $run = 1;
            }
        }
        if ($run >= 5) $score += 3 + ($run - 5);
    }
    // Rule 2: 2x2 blocks
    for ($r = 0; $r < $size - 1; $r++) {
        for ($c = 0; $c < $size - 1; $c++) {
            $v = $mat[$r][$c];
            if ($mat[$r][$c + 1] === $v && $mat[$r + 1][$c] === $v && $mat[$r + 1][$c + 1] === $v) {
                $score += 3;
            }
        }
    }
    // Rule 4: balance of dark modules
    $dark = 0;
    for ($r = 0; $r < $size; $r++) {
        for ($c = 0; $c < $size; $c++) {
            if ($mat[$r][$c] === 1) $dark++;
        }
    }
    $pct = ($dark * 100) / ($size * $size);
    $score += (int)(abs($pct - 50) / 5) * 10;
    return $score;
}

function qr_matrix(string $data): array
{
    $ver = qr_pick_version(strlen($data));
    $size = 17 + 4 * $ver;
    $mat = array_fill(0, $size, array_fill(0, $size, 0));
    $res = array_fill(0, $size, array_fill(0, $size, false));

    // Finders + separators
    qr_place_finder($mat, $res, 0, 0, $size);
    qr_place_finder($mat, $res, 0, $size - 7, $size);
    qr_place_finder($mat, $res, $size - 7, 0, $size);

    // Alignment patterns
    $centers = qr_version_specs()[$ver][6];
    foreach ($centers as $r) {
        foreach ($centers as $c) {
            if ($res[$r][$c]) continue;
            qr_place_alignment($mat, $res, $r, $c);
        }
    }

    // Timing patterns
    for ($i = 8; $i < $size - 8; $i++) {
        $v = ($i % 2 === 0) ? 1 : 0;
        if (!$res[6][$i]) { $mat[6][$i] = $v; $res[6][$i] = true; }
        if (!$res[$i][6]) { $mat[$i][6] = $v; $res[$i][6] = true; }
    }

    // Dark module
    $mat[4 * $ver + 9][8] = 1;
    $res[4 * $ver + 9][8] = true;

    // Reserve format info cells
    for ($i = 0; $i < 9; $i++) {
        $res[8][$i] = true;
        $res[$i][8] = true;
    }
    for ($i = 0; $i < 8; $i++) {
        $res[8][$size - 1 - $i] = true;
        $res[$size - 1 - $i][8] = true;
    }

    // Version info for versions >= 7
    if ($ver >= 7) {
        $vinfo = qr_bch_version($ver);
        for ($i = 0; $i < 18; $i++) {
            $bit = ($vinfo >> $i) & 1;
            $r = intdiv($i, 3);
            $c = $size - 11 + ($i % 3);
            $mat[$r][$c] = $bit;
            $res[$r][$c] = true;
            $mat[$c][$r] = $bit;
            $res[$c][$r] = true;
        }
    }

    // Place data + EC bits in zigzag columns
    $codewords = qr_encode_codewords($data, $ver);
    $bitStream = '';
    foreach ($codewords as $cw) {
        $bitStream .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
    }
    $totalBits = strlen($bitStream);
    $bi = 0;
    $up = true;
    for ($col = $size - 1; $col >= 1; $col -= 2) {
        if ($col === 6) $col = 5;
        for ($step = 0; $step < $size; $step++) {
            $r = $up ? ($size - 1 - $step) : $step;
            for ($dx = 0; $dx < 2; $dx++) {
                $c = $col - $dx;
                if (!$res[$r][$c]) {
                    $mat[$r][$c] = ($bi < $totalBits && $bitStream[$bi] === '1') ? 1 : 0;
                    $bi++;
                }
            }
        }
        $up = !$up;
    }

    // Choose lowest-penalty mask (0..7)
    $bestMat = $mat;
    $bestScore = PHP_INT_MAX;
    for ($mask = 0; $mask < 8; $mask++) {
        $cand = $mat;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if (!$res[$r][$c] && qr_mask_fn($mask, $r, $c)) {
                    $cand[$r][$c] ^= 1;
                }
            }
        }
        qr_place_format($cand, $mask, $size);
        $sc = qr_penalty($cand, $size);
        if ($sc < $bestScore) {
            $bestScore = $sc;
            $bestMat = $cand;
        }
    }
    return $bestMat;
}

function qr_svg(string $data, int $moduleSize = 5, int $quietZone = 4): string
{
    $mat = qr_matrix($data);
    $n = count($mat);
    $dim = ($n + $quietZone * 2) * $moduleSize;
    $rects = '';
    for ($r = 0; $r < $n; $r++) {
        $y = ($r + $quietZone) * $moduleSize;
        $c = 0;
        while ($c < $n) {
            if ($mat[$r][$c] === 1) {
                $start = $c;
                while ($c < $n && $mat[$r][$c] === 1) $c++;
                $x = ($start + $quietZone) * $moduleSize;
                $w = ($c - $start) * $moduleSize;
                $rects .= "<rect x=\"{$x}\" y=\"{$y}\" width=\"{$w}\" height=\"{$moduleSize}\"/>";
            } else {
                $c++;
            }
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $dim . ' ' . $dim
        . '" width="' . $dim . '" height="' . $dim . '" shape-rendering="crispEdges" role="img" aria-label="Authenticator QR code">'
        . '<rect width="100%" height="100%" fill="#ffffff"/>'
        . '<g fill="#022312">' . $rects . '</g></svg>';
}
