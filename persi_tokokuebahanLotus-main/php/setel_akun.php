<?php
// Menyetel akun awal (config.php) pada tabel akun_pengguna yang SUDAH berisi data.
// Akun dengan username yang sama diperbarui (nama, role, kata sandi, status Aktif); yang belum ada dibuat.
// Jalankan: npm run akun   (atau: php php/setel_akun.php)
declare(strict_types=1);
require __DIR__ . '/lib.php';
if (cfg()['cloud'] || !cfg()['db']['lokal']) periksa_sandi_awal();

foreach (cfg()['accounts'] as $a) {
    $hash = hash_sandi($a['password']);
    if (q('SELECT id_akun FROM akun_pengguna WHERE username = ?', [$a['username']])->fetch()) {
        q("UPDATE akun_pengguna SET nama_lengkap = ?, password = ?, role = ?, status_aktif = 'Aktif' WHERE username = ?", [$a['nama_lengkap'], $hash, $a['role'], $a['username']]);
        echo "Diperbarui: {$a['username']} ({$a['role']})\n";
    } else {
        q("INSERT INTO akun_pengguna (id_akun, nama_lengkap, username, password, role, status_aktif) VALUES (?, ?, ?, ?, ?, 'Aktif')", [id_baru('akun_pengguna', 'id_akun', 'AKN'), $a['nama_lengkap'], $a['username'], $hash, $a['role']]);
        echo "Dibuat: {$a['username']} ({$a['role']})\n";
    }
}
