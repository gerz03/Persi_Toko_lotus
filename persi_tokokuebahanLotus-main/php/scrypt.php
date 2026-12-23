<?php
// scrypt murni PHP, hanya untuk memeriksa kata sandi lama yang dibuat oleh versi Node.js ("scrypt$N$r$p$salt$hash").
// Kata sandi akan diganti ke bcrypt otomatis setelah login berhasil. Sekali verifikasi memakan beberapa detik.
declare(strict_types=1);

function salsa8(array $b): array {
    [$x0, $x1, $x2, $x3, $x4, $x5, $x6, $x7, $x8, $x9, $x10, $x11, $x12, $x13, $x14, $x15] = $b;
    for ($i = 0; $i < 4; $i++) {
        $x4 ^= (($u = ($x0 + $x12) & 0xFFFFFFFF) << 7 | $u >> 25) & 0xFFFFFFFF;
        $x8 ^= (($u = ($x4 + $x0) & 0xFFFFFFFF) << 9 | $u >> 23) & 0xFFFFFFFF;
        $x12 ^= (($u = ($x8 + $x4) & 0xFFFFFFFF) << 13 | $u >> 19) & 0xFFFFFFFF;
        $x0 ^= (($u = ($x12 + $x8) & 0xFFFFFFFF) << 18 | $u >> 14) & 0xFFFFFFFF;
        $x9 ^= (($u = ($x5 + $x1) & 0xFFFFFFFF) << 7 | $u >> 25) & 0xFFFFFFFF;
        $x13 ^= (($u = ($x9 + $x5) & 0xFFFFFFFF) << 9 | $u >> 23) & 0xFFFFFFFF;
        $x1 ^= (($u = ($x13 + $x9) & 0xFFFFFFFF) << 13 | $u >> 19) & 0xFFFFFFFF;
        $x5 ^= (($u = ($x1 + $x13) & 0xFFFFFFFF) << 18 | $u >> 14) & 0xFFFFFFFF;
        $x14 ^= (($u = ($x10 + $x6) & 0xFFFFFFFF) << 7 | $u >> 25) & 0xFFFFFFFF;
        $x2 ^= (($u = ($x14 + $x10) & 0xFFFFFFFF) << 9 | $u >> 23) & 0xFFFFFFFF;
        $x6 ^= (($u = ($x2 + $x14) & 0xFFFFFFFF) << 13 | $u >> 19) & 0xFFFFFFFF;
        $x10 ^= (($u = ($x6 + $x2) & 0xFFFFFFFF) << 18 | $u >> 14) & 0xFFFFFFFF;
        $x3 ^= (($u = ($x15 + $x11) & 0xFFFFFFFF) << 7 | $u >> 25) & 0xFFFFFFFF;
        $x7 ^= (($u = ($x3 + $x15) & 0xFFFFFFFF) << 9 | $u >> 23) & 0xFFFFFFFF;
        $x11 ^= (($u = ($x7 + $x3) & 0xFFFFFFFF) << 13 | $u >> 19) & 0xFFFFFFFF;
        $x15 ^= (($u = ($x11 + $x7) & 0xFFFFFFFF) << 18 | $u >> 14) & 0xFFFFFFFF;
        $x1 ^= (($u = ($x0 + $x3) & 0xFFFFFFFF) << 7 | $u >> 25) & 0xFFFFFFFF;
        $x2 ^= (($u = ($x1 + $x0) & 0xFFFFFFFF) << 9 | $u >> 23) & 0xFFFFFFFF;
        $x3 ^= (($u = ($x2 + $x1) & 0xFFFFFFFF) << 13 | $u >> 19) & 0xFFFFFFFF;
        $x0 ^= (($u = ($x3 + $x2) & 0xFFFFFFFF) << 18 | $u >> 14) & 0xFFFFFFFF;
        $x6 ^= (($u = ($x5 + $x4) & 0xFFFFFFFF) << 7 | $u >> 25) & 0xFFFFFFFF;
        $x7 ^= (($u = ($x6 + $x5) & 0xFFFFFFFF) << 9 | $u >> 23) & 0xFFFFFFFF;
        $x4 ^= (($u = ($x7 + $x6) & 0xFFFFFFFF) << 13 | $u >> 19) & 0xFFFFFFFF;
        $x5 ^= (($u = ($x4 + $x7) & 0xFFFFFFFF) << 18 | $u >> 14) & 0xFFFFFFFF;
        $x11 ^= (($u = ($x10 + $x9) & 0xFFFFFFFF) << 7 | $u >> 25) & 0xFFFFFFFF;
        $x8 ^= (($u = ($x11 + $x10) & 0xFFFFFFFF) << 9 | $u >> 23) & 0xFFFFFFFF;
        $x9 ^= (($u = ($x8 + $x11) & 0xFFFFFFFF) << 13 | $u >> 19) & 0xFFFFFFFF;
        $x10 ^= (($u = ($x9 + $x8) & 0xFFFFFFFF) << 18 | $u >> 14) & 0xFFFFFFFF;
        $x12 ^= (($u = ($x15 + $x14) & 0xFFFFFFFF) << 7 | $u >> 25) & 0xFFFFFFFF;
        $x13 ^= (($u = ($x12 + $x15) & 0xFFFFFFFF) << 9 | $u >> 23) & 0xFFFFFFFF;
        $x14 ^= (($u = ($x13 + $x12) & 0xFFFFFFFF) << 13 | $u >> 19) & 0xFFFFFFFF;
        $x15 ^= (($u = ($x14 + $x13) & 0xFFFFFFFF) << 18 | $u >> 14) & 0xFFFFFFFF;
    }
    return [($b[0] + $x0) & 0xFFFFFFFF, ($b[1] + $x1) & 0xFFFFFFFF, ($b[2] + $x2) & 0xFFFFFFFF, ($b[3] + $x3) & 0xFFFFFFFF,
            ($b[4] + $x4) & 0xFFFFFFFF, ($b[5] + $x5) & 0xFFFFFFFF, ($b[6] + $x6) & 0xFFFFFFFF, ($b[7] + $x7) & 0xFFFFFFFF,
            ($b[8] + $x8) & 0xFFFFFFFF, ($b[9] + $x9) & 0xFFFFFFFF, ($b[10] + $x10) & 0xFFFFFFFF, ($b[11] + $x11) & 0xFFFFFFFF,
            ($b[12] + $x12) & 0xFFFFFFFF, ($b[13] + $x13) & 0xFFFFFFFF, ($b[14] + $x14) & 0xFFFFFFFF, ($b[15] + $x15) & 0xFFFFFFFF];
}

// B: daftar kata 32-bit sepanjang 32*r; mengembalikan hasil BlockMix
function scrypt_blockmix(array $B, int $r): array {
    $X = array_slice($B, (2 * $r - 1) * 16, 16);
    $Y = [];
    for ($i = 0; $i < 2 * $r; $i++) {
        $blok = array_slice($B, $i * 16, 16);
        for ($k = 0; $k < 16; $k++) $X[$k] ^= $blok[$k];
        $X = salsa8($X);
        $Y[$i] = $X;
    }
    $out = [];
    for ($i = 0; $i < 2 * $r; $i += 2) array_push($out, ...$Y[$i]);
    for ($i = 1; $i < 2 * $r; $i += 2) array_push($out, ...$Y[$i]);
    return $out;
}

function scrypt_romix(string $blok, int $N, int $r): string {
    $X = array_values(unpack('V*', $blok));
    $V = [];
    for ($i = 0; $i < $N; $i++) { $V[$i] = pack('V*', ...$X); $X = scrypt_blockmix($X, $r); }
    for ($i = 0; $i < $N; $i++) {
        $j = $X[(2 * $r - 1) * 16] & ($N - 1);
        $Vj = array_values(unpack('V*', $V[$j]));
        for ($k = 0; $k < 32 * $r; $k++) $X[$k] ^= $Vj[$k];
        $X = scrypt_blockmix($X, $r);
    }
    return pack('V*', ...$X);
}

function scrypt_php(string $sandi, string $salt, int $N, int $r, int $p, int $panjang): string {
    $B = hash_pbkdf2('sha256', $sandi, $salt, 1, $p * 128 * $r, true);
    $hasil = '';
    for ($i = 0; $i < $p; $i++) $hasil .= scrypt_romix(substr($B, $i * 128 * $r, 128 * $r), $N, $r);
    return hash_pbkdf2('sha256', $sandi, $hasil, 1, $panjang, true);
}

function cek_scrypt_lama(string $sandi, string $simpan): bool {
    $bagian = explode('$', $simpan);
    if (count($bagian) !== 6 || $bagian[0] !== 'scrypt') return false;
    [, $n, $r, $p, $salt, $hash] = $bagian;
    $n = (int) $n; $r = (int) $r; $p = (int) $p;
    $salt = base64_decode($salt, true); $ekspektasi = base64_decode($hash, true);
    if ($salt === false || $ekspektasi === false || $n < 2 || ($n & ($n - 1)) !== 0 || $n > 65536 || $r < 1 || $r > 16 || $p < 1 || $p > 4) return false;
    return hash_equals($ekspektasi, scrypt_php($sandi, $salt, $n, $r, $p, strlen($ekspektasi)));
}
