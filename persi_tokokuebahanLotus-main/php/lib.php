<?php
// Fungsi bersama: koneksi MySQL (PDO), respons JSON, pembuatan ID, sesi login, dan pembatasan percobaan login.
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/scrypt.php';
$GLOBALS['LOTUS_CFG'] = require __DIR__ . '/config.php';
set_exception_handler(function (Throwable $e) {
    if ($e instanceof Exception && property_exists($e, 'kode') && PHP_SAPI !== 'cli') galat($e->kode, $e->getMessage());   // Tolak (validasi) di luar transaksi
    error_log('PHP: ' . $e->getMessage());
    if (PHP_SAPI === 'cli') { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
    kirim(500, ['ok' => false, 'pesan' => 'Terjadi kesalahan pada server.']);
});

function cfg(): array { return $GLOBALS['LOTUS_CFG']; }

function periksa_sandi_awal(): void {
    $sandi = array_column(cfg()['accounts'], 'password');
    if ($sandi[0] === $sandi[1] || min(array_map('mb_strlen', $sandi)) < 12 || max(array_map('mb_strlen', $sandi)) > 200) {
        throw new RuntimeException('Atur LOTUS_PASS_PEMILIK dan LOTUS_PASS_KASIR dengan sandi berbeda, 12-200 karakter.');
    }
}

function periksa_db_cloud(): void {
    $c = cfg()['db'];
    if ($c['lokal'] || !getenv('DB_NAME') || !getenv('DB_USER') || $c['password'] === '') {
        throw new RuntimeException('Lengkapi DB_HOST MySQL online, DB_NAME, DB_USER, dan DB_PASSWORD.');
    }
}

function pdo(): PDO {
    static $p = null;
    if ($p) return $p;
    $c = cfg()['db'];
    if ($c['dsn']) {
        $p = new PDO($c['dsn']);
        $p->setAttribute(PDO::ATTR_TIMEOUT, 10);
    } else {
        if (cfg()['cloud']) periksa_db_cloud();
        $opsi = [PDO::ATTR_TIMEOUT => 8];
        if (!$c['lokal'] || $c['ca']) {
            $ca = $c['ca'] ?: (ini_get('openssl.cafile') ?: '/etc/ssl/certs/ca-certificates.crt');
            if (str_contains($ca, '-----BEGIN CERTIFICATE-----')) {
                $pem = str_replace('\\n', "\n", $ca);
                $ca = tempnam(sys_get_temp_dir(), 'lotus_ca_');
                if (!$ca || file_put_contents($ca, $pem) === false) throw new RuntimeException('CA MySQL tidak dapat disiapkan.');
                register_shutdown_function(static fn() => @unlink($ca));
            }
            if (!is_readable($ca)) throw new RuntimeException('Isi DB_SSL_CA dengan sertifikat CA MySQL atau lokasi berkas CA.');
            $opsi[PDO::MYSQL_ATTR_SSL_CA] = $ca;
            $opsi[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
        $p = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['password'], $opsi);
    }
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $p->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $p->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    return $p;
}
function q(string $sql, array $params = []): PDOStatement {
    $s = pdo()->prepare($sql);
    $s->execute($params);
    return $s;
}
function duplikat(PDOException $e): bool {
    return ($e->errorInfo[1] ?? 0) === 1062 || stripos($e->getMessage(), 'UNIQUE constraint') !== false;
}

function kirim(int $kode, $data): never {
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}
function galat(int $kode, string $pesan): never { kirim($kode, ['ok' => false, 'pesan' => $pesan]); }

function badan(): array {
    $b = json_decode((string) file_get_contents('php://input'), true);
    return is_array($b) ? $b : [];
}
// Nilai teks: hanya string yang diterima (selain itu dianggap kosong)
function teks($v): string { return is_string($v) ? trim($v) : ''; }
// Seperti String(x ?? "") pada JavaScript, tetapi nilai bukan skalar dianggap kosong
function teks_bebas($v): string { return is_string($v) ? $v : ((is_int($v) || is_float($v)) ? (string) $v : ''); }
// Bilangan bulat dalam rentang [min, max] atau null (angka atau teks numerik)
function bulat($v, int $min, int $max): ?int {
    if (is_string($v)) { if (trim($v) === '' || !is_numeric($v)) return null; $v = $v + 0; }
    if (is_float($v)) { if (!is_finite($v) || floor($v) != $v) return null; $v = (int) $v; }
    return is_int($v) && $v >= $min && $v <= $max ? $v : null;
}
// ID berformat kode (varchar 20), contoh PRD0001. Pada URL hanya huruf, angka, dan strip yang diterima.
function id_url(string $s): ?string { return preg_match('/^[A-Za-z0-9-]{1,20}$/D', $s) ? $s : null; }
function id_valid($v): ?string { return is_string($v) && preg_match('/^[A-Za-z0-9-]{1,20}$/D', $v) ? $v : null; }
// ID berikutnya untuk sebuah tabel: awalan + nomor urut 4 digit (PRD0001, PRD0002, ...)
function id_baru(string $tabel, string $kolom, string $awalan): string {
    $r = q("SELECT $kolom AS v FROM $tabel WHERE $kolom LIKE ? ORDER BY LENGTH($kolom) DESC, $kolom DESC LIMIT 1", [$awalan . '%'])->fetch();
    $n = $r ? (int) substr((string) $r['v'], strlen($awalan)) + 1 : 1;
    return $awalan . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
}
function nomor_batch(string $id_persediaan): string { return 'B' . substr($id_persediaan, 3); }
// Membuat satu baris persediaan (batch) baru dan mengembalikan [id_persediaan, nomor_batch]
function buat_batch(string $id_produk, int $stok, ?string $kadaluwarsa, ?string $batasRetur = null): array {
    $id = id_baru('persediaan', 'id_persediaan', 'PSD');
    q('INSERT INTO persediaan (id_persediaan, id_produk, nomor_batch, tanggal_kadaluwarsa, stok_tersedia, status_retur, tanggal_masuk, batas_retur) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$id, $id_produk, nomor_batch($id), $kadaluwarsa, $stok, 'Normal', hari_ini(), $batasRetur]);
    return [$id, nomor_batch($id)];
}
function sekarang(): string { return date('Y-m-d H:i:s'); }
function hari_ini(): string { return date('Y-m-d'); }
function tanggal_valid($v): ?string { return is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : null; }

// ---------- Kata sandi (bcrypt; hash scrypt dari versi lama tetap bisa diperiksa lalu diganti)
function pra_sandi(string $s): string { return base64_encode(hash('sha256', $s, true)); }
function hash_sandi(string $s): string { return password_hash(pra_sandi($s), PASSWORD_DEFAULT); }
function cek_sandi(string $s, string $hash): bool {
    if (str_starts_with($hash, 'scrypt$')) return cek_scrypt_lama($s, $hash);   // akun lama dari versi Node.js
    return password_verify(pra_sandi($s), $hash);
}
const HASH_PALSU = '$2y$12$R8.uwd1o0vn2zSov5lQqZeT.TZhVt0eJTQVHGBezb05M5FKl6TvRO';   // menyamakan waktu proses bila username tidak ada

// ---------- Sesi login: berkas lokal atau penyimpanan MySQL bersama.
require_once __DIR__ . '/sesi_mysql.php';
const COOKIE = 'lotus_sid';
function sesi_dir(): string {
    $d = cfg()['paths']['sesi'];
    if (!is_dir($d)) @mkdir($d, 0700, true);
    return $d;
}
function sesi_mulai(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name(COOKIE);
    if (cfg()['sesi_mysql']) {
        session_set_save_handler(new SesiMySQL(), true);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
    } else {
        session_save_path(sesi_dir());
    }
    ini_set('session.gc_maxlifetime', (string) cfg()['session_ttl']);
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => cfg()['cloud'] || !empty($_SERVER['HTTPS'])]);
    if (!session_start()) throw new RuntimeException('Sesi tidak dapat dimulai.');
}
function sesi_buat(array $akun): void {
    sesi_mulai();
    session_regenerate_id(true);
    $_SESSION = ['id_akun' => (string) $akun['id_akun'], 'sidik' => sha1((string) $akun['password']), 'expires' => time() + cfg()['session_ttl']];
    session_write_close();
}
// Sesi yang valid: akun masih ada dan Aktif, kata sandi belum berubah, dan belum lewat batas waktu. Role selalu diambil dari MySQL.
function sesi_ambil(): ?array {
    if (empty($_COOKIE[COOKIE]) || !is_string($_COOKIE[COOKIE])) return null;
    sesi_mulai();
    $d = $_SESSION;
    $akun = isset($d['id_akun']) ? q('SELECT id_akun, nama_lengkap, username, password, role, status_aktif FROM akun_pengguna WHERE id_akun = ?', [$d['id_akun']])->fetch() : null;
    if (!$akun || ($d['expires'] ?? 0) < time() || $akun['status_aktif'] !== 'Aktif' || !hash_equals((string) ($d['sidik'] ?? ''), sha1((string) $akun['password']))) {
        $_SESSION = []; session_destroy();
        return null;
    }
    $_SESSION['expires'] = time() + cfg()['session_ttl'];   // masa berlaku bergeser sejak aktivitas terakhir (sesi ditutup otomatis di akhir permintaan)
    return ['id_akun' => $akun['id_akun'], 'nama_pengguna' => $akun['nama_lengkap'], 'username' => $akun['username'], 'role' => $akun['role']];
}
function sesi_hapus(): void {
    if (!empty($_COOKIE[COOKIE])) { sesi_mulai(); $_SESSION = []; session_destroy(); }
    setcookie(COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
}
function sesi_hapus_milik(string $id_akun): void {}   // tidak diperlukan: sesi diperiksa terhadap MySQL pada setiap permintaan

// ---------- Pembatasan percobaan login gagal (per alamat IP + username)
function klien_ip(): string {
    if (cfg()['cloud']) {
        $ip = trim(explode(',', $_SERVER['HTTP_X_VERCEL_FORWARDED_FOR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0]);
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : ($_SERVER['REMOTE_ADDR'] ?? '');
    }
    $r = $_SERVER['REMOTE_ADDR'] ?? '';
    if (in_array($r, ['127.0.0.1', '::1'], true) && !empty($_SERVER['HTTP_X_LOTUS_IP'])) return substr((string) $_SERVER['HTTP_X_LOTUS_IP'], 0, 64);
    return $r;
}
function percobaan(string $ip, string $u, callable $fn) {
    if (cfg()['sesi_mysql']) return percobaan_mysql("$ip|$u", $fn);
    $fh = fopen(sesi_dir() . '/_percobaan.json', 'c+');
    flock($fh, LOCK_EX);
    $d = json_decode((string) stream_get_contents($fh), true);
    $d = is_array($d) ? $d : [];
    $hasil = $fn($d);
    ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($d));
    flock($fh, LOCK_UN); fclose($fh);
    return $hasil;
}
function terblokir(string $ip, string $u): bool {
    return percobaan($ip, $u, function (array &$d) use ($ip, $u) {
        $k = "$ip|$u"; $e = $d[$k] ?? null;
        if (!$e || empty($e['blokir'])) return false;
        if ($e['blokir'] > time()) return true;
        unset($d[$k]);
        return false;
    });
}
function catat_gagal(string $ip, string $u): void {
    percobaan($ip, $u, function (array &$d) use ($ip, $u) {
        $k = "$ip|$u"; $e = $d[$k] ?? ['jumlah' => 0];
        $e['jumlah']++;
        if ($e['jumlah'] >= cfg()['login_max_failures']) { $e['blokir'] = time() + cfg()['login_block']; $e['jumlah'] = 0; }
        $d[$k] = $e;
    });
}
function reset_gagal(string $ip, string $u): void { percobaan($ip, $u, function (array &$d) use ($ip, $u) { unset($d["$ip|$u"]); }); }
