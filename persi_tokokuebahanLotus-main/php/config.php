<?php
// Konfigurasi aplikasi HTML/PHP + MySQL. Nilai dapat diubah lewat variabel lingkungan.
$basis = realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR . 'database';
$env = static fn(string $k, $def) => (getenv($k) !== false && getenv($k) !== '') ? getenv($k) : $def;

return [
    // DS 1 akun_pengguna, DS 2 produk, DS 3 supplier (MySQL)
    'db' => [
        'host'     => $env('DB_HOST', '127.0.0.1'),
        'port'     => (int) $env('DB_PORT', 3306),
        'user'     => $env('DB_USER', 'root'),
        'password' => getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : '',
        'name'     => $env('DB_NAME', 'toko_lotus'),
        'dsn'      => $env('LOTUS_DB_DSN', null),   // hanya untuk pengujian (SQLite); kosong = MySQL
    ],
    'session_ttl'        => 8 * 3600,   // sesi login berlaku 8 jam sejak aktivitas terakhir
    'login_max_failures' => 5,          // batas percobaan login gagal
    'login_block'        => 5 * 60,     // lama pemblokiran (detik)
    // Kata sandi awal untuk akun contoh. Wajib diganti oleh Pemilik pada menu Kelola Akun.
    'accounts' => [
        ['nama_lengkap' => 'Fheysia', 'username' => 'fheysia', 'role' => 'Pemilik', 'password' => $env('LOTUS_PASS_PEMILIK', '12345')],
        ['nama_lengkap' => 'Natalia', 'username' => 'natalia', 'role' => 'Kasir',   'password' => $env('LOTUS_PASS_KASIR', '12345')],
    ],
    'paths' => [
        'sesi'     => $env('LOTUS_SESI_DIR', rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'lotus_sesi'),
        'sql'      => $basis,
        'frontend' => realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR . 'frontend',
    ],
];
