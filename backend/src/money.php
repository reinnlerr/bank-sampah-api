<?php
declare(strict_types=1);

/**
 * Hitung uang & berat pakai bilangan bulat "sen" (x100), BUKAN float.
 * Contoh: 1.90 kg -> 190, Rp1600.00 -> 160000.
 * Jadi tidak ada error pembulatan 0.1 + 0.2 = 0.30000000000000004.
 */

const MAX_SALDO_CENTS = 999999999999;   // batas DECIMAL(12,2) = 9.999.999.999,99

/** "1234.50" (string DECIMAL dari MySQL) -> 123450 */
function cents_from_decimal_string(string $s): int
{
    $neg = false;
    if ($s !== '' && $s[0] === '-') {
        $neg = true;
        $s = substr($s, 1);
    }
    $parts = explode('.', $s, 2);
    $frac = isset($parts[1]) ? str_pad(substr($parts[1], 0, 2), 2, '0') : '00';
    $c = ((int)$parts[0]) * 100 + (int)$frac;
    return $neg ? -$c : $c;
}

/** 123450 -> "1234.50" (aman dikirim ke kolom DECIMAL) */
function cents_to_string(int $c): string
{
    $neg = $c < 0;
    $c = abs($c);
    $s = intdiv($c, 100) . '.' . str_pad((string)($c % 100), 2, '0', STR_PAD_LEFT);
    return $neg ? '-' . $s : $s;
}

/** Rp 1.234,50 / Rp 1.600 */
function format_rupiah_cents(int $c): string
{
    $int = intdiv(abs($c), 100);
    $frac = abs($c) % 100;
    $s = 'Rp ' . number_format($int, 0, ',', '.');
    if ($frac > 0) {
        $s .= ',' . str_pad((string)$frac, 2, '0', STR_PAD_LEFT);
    }
    return $c < 0 ? '-' . $s : $s;
}

/**
 * Baca angka dari input user (int / float / string) jadi "sen".
 * Maksimal 2 angka di belakang koma, harus > 0, dan <= $maxCents.
 */
function parse_money_input($v, string $label, int $maxCents): int
{
    if (is_int($v)) {
        $s = (string)$v;
    } elseif (is_float($v)) {
        // 10 desimal dulu supaya noise float (0.30000000000000004) hilang,
        // tapi input 3 desimal seperti 1.005 tetap ketahuan.
        $s = rtrim(rtrim(number_format($v, 10, '.', ''), '0'), '.');
    } elseif (is_string($v)) {
        $s = trim($v);
        if (strpos($s, '.') === false) {
            $s = str_replace(',', '.', $s);   // "1,5" -> "1.5"
        }
    } else {
        v_fail($label, "$label wajib diisi (angka)");
        return 0;
    }

    if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $s)) {
        v_fail($label, "$label harus angka positif dengan maksimal 2 angka di belakang koma");
    }
    $p = explode('.', $s, 2);
    $frac = isset($p[1]) ? str_pad($p[1], 2, '0') : '00';
    $cents = ((int)$p[0]) * 100 + (int)$frac;

    if ($cents <= 0) {
        v_fail($label, "$label harus lebih dari 0");
    }
    if ($cents > $maxCents) {
        v_fail($label, "$label terlalu besar (maksimal " . cents_to_string($maxCents) . ")");
    }
    return $cents;
}

/**
 * subtotal = berat(kg) x harga/kg, dibulatkan ke sen terdekat.
 * Input & output dalam "sen":  190 (1,90 kg) x 160000 (Rp1600) -> 304000 (Rp3040)
 */
function line_subtotal_cents(int $beratCents, int $hargaCents): int
{
    return intdiv($beratCents * $hargaCents + 50, 100);
}
