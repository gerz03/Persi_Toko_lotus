<?php
declare(strict_types=1);

// Kunci hanya satu sesi selama permintaan, tanpa membuka transaksi yang
// akan mengganggu transaksi stok atau pembayaran di koneksi yang sama.
final class SesiMySQL implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    private ?string $terkunci = null;

    private function kunci(string $id): string {
        $k = hash('sha256', cfg()['db']['name'] . ':' . $id);
        if ($k !== $this->terkunci) {
            $this->close();
            if ((int) q('SELECT GET_LOCK(?, 8)', [$k])->fetchColumn() !== 1) {
                throw new RuntimeException('Sesi sedang digunakan. Coba kembali.');
            }
            $this->terkunci = $k;
        }
        return $k;
    }

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool {
        if ($this->terkunci !== null) {
            q('SELECT RELEASE_LOCK(?)', [$this->terkunci]);
            $this->terkunci = null;
        }
        return true;
    }
    public function validateId(string $id): bool {
        return (bool) q('SELECT 1 FROM sesi_lotus WHERE kunci=? AND berakhir>?', [$this->kunci($id), time()])->fetchColumn();
    }
    public function read(string $id): string {
        return (string) q('SELECT data FROM sesi_lotus WHERE kunci=? AND berakhir>?', [$this->kunci($id), time()])->fetchColumn();
    }
    public function write(string $id, string $data): bool {
        $akhir = time() + cfg()['session_ttl'];
        q('INSERT INTO sesi_lotus (kunci, data, berakhir) VALUES (?, ?, ?)
           ON DUPLICATE KEY UPDATE data=?, berakhir=?', [$this->kunci($id), $data, $akhir, $data, $akhir]);
        return true;
    }
    public function updateTimestamp(string $id, string $data): bool {
        q('UPDATE sesi_lotus SET berakhir=? WHERE kunci=?', [time() + cfg()['session_ttl'], $this->kunci($id)]);
        return true;
    }
    public function destroy(string $id): bool {
        q('DELETE FROM sesi_lotus WHERE kunci=?', [$this->kunci($id)]);
        return true;
    }
    public function gc(int $max_lifetime): int {
        return q('DELETE FROM sesi_lotus WHERE berakhir<=? LIMIT 500', [time()])->rowCount();
    }
}

// Satu entri per IP dan username agar percobaan login tidak saling menimpa.
function percobaan_mysql(string $kunci, callable $fn) {
    $s = new SesiMySQL();
    $id = 'login:' . $kunci;
    try {
        $lama = $s->read($id);
        $d = json_decode($lama, true) ?: [];
        $hasil = $fn($d);
        if (!$d && $lama !== '') $s->destroy($id);
        elseif ($d && json_encode($d) !== $lama) $s->write($id, json_encode($d, JSON_THROW_ON_ERROR));
        if (random_int(1, 100) === 1) $s->gc(0);
        return $hasil;
    } finally {
        $s->close();
    }
}
