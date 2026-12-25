<?php

namespace App\Support\Cadangan;

use Closure;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Menjalankan `mysqldump` dan `mysql`. Sandi basis data ditulis ke berkas opsi sementara, bukan argumen, karena
 * argumen proses terlihat oleh pengguna lain di server. Argumen dikirim sebagai array supaya jalur berspasi aman.
 */
final class AlatMysql
{
    private const KONEKSI = 'cadangan_target';

    public function __construct(private readonly string $folderKerja) {}

    public function ekspor(string $tujuan): void
    {
        // MariaDB tidak mengenal opsi GTID milik MySQL.
        $versi = new Process([self::biner('mysqldump'), '--version']);
        $versi->run();
        $gtid = stripos($versi->getOutput(), 'mariadb') === false ? ['--set-gtid-purged=OFF'] : [];

        // shortcut: routine dan event tidak ikut karena aplikasi tidak memakainya; tambah `--routines --events` bila nanti dipakai.
        $this->jalankan('mysqldump', [
            '--single-transaction', '--quick', '--default-character-set=utf8mb4', '--hex-blob', '--no-tablespaces', ...$gtid,
            '--result-file='.$tujuan, (string) self::koneksiAsal()['database'],
        ]);

        // Baris penutup hanya ditulis bila dump selesai utuh.
        $f = fopen($tujuan, 'rb');

        if ($f === false || fseek($f, -200, SEEK_END) !== 0 || ! str_contains((string) stream_get_contents($f), '-- Dump completed')) {
            throw new CadanganGagal('Dump basis data tidak lengkap.');
        }

        fclose($f);
    }

    public function impor(string $basisData, string $dump): void
    {
        $f = fopen($dump, 'rb');

        if ($f === false) {
            throw new CadanganGagal('Dump tidak bisa dibaca.');
        }

        $this->jalankan('mysql', ['--default-character-set=utf8mb4', $basisData], $f);
        fclose($f);
    }

    /** Menolak basis data yang sudah berisi tabel; membuatnya bila belum ada. */
    public static function siapkanKosong(string $nama): void
    {
        self::periksaNama($nama);

        $ada = DB::selectOne('SELECT COUNT(*) AS n FROM information_schema.schemata WHERE schema_name = ?', [$nama])->n > 0;
        $tabel = DB::selectOne('SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = ?', [$nama])->n;

        if ($tabel > 0) {
            throw new CadanganGagal("Basis data {$nama} tidak kosong ({$tabel} tabel). Pemulihan dibatalkan.");
        }

        if (! $ada) {
            DB::statement("CREATE DATABASE `{$nama}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }
    }

    /** @return array<string, int> jumlah baris tiap tabel; `null` = basis data aplikasi */
    public static function jumlahBaris(?string $basisData = null): array
    {
        return self::di($basisData, function (string $koneksi): array {
            $hasil = [];

            foreach (DB::connection($koneksi)->select("SELECT table_name AS nama FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name") as $t) {
                $hasil[(string) $t->nama] = DB::connection($koneksi)->table((string) $t->nama)->count();
            }

            return $hasil;
        });
    }

    /**
     * @template T
     *
     * @param  Closure(string): T  $kerja
     * @return T
     */
    private static function di(?string $basisData, Closure $kerja): mixed
    {
        if ($basisData === null) {
            return $kerja((string) config('database.default'));
        }

        Config::set('database.connections.'.self::KONEKSI, [...self::koneksiAsal(), 'database' => $basisData, 'url' => null]);

        try {
            return $kerja(self::KONEKSI);
        } finally {
            DB::purge(self::KONEKSI);
        }
    }

    public static function periksaNama(string $nama): void
    {
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $nama) !== 1) {
            throw new CadanganGagal('Nama basis data hanya boleh berisi huruf, angka, dan garis bawah.');
        }
    }

    public static function biner(string $nama): string
    {
        $folder = (string) config('nuqth_cadangan.folder_biner');

        return $folder === '' ? $nama : rtrim($folder, '/\\').DIRECTORY_SEPARATOR.$nama;
    }

    /** @return array<string, mixed> */
    private static function koneksiAsal(): array
    {
        $k = DB::connection()->getConfig();

        if (! in_array($k['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new CadanganGagal('Backup hanya mendukung MySQL dan MariaDB.');
        }

        return $k;
    }

    /**
     * @param  list<string>  $argumen
     * @param  resource|null  $masukan
     */
    private function jalankan(string $biner, array $argumen, $masukan = null): void
    {
        $opsi = $this->folderKerja.DIRECTORY_SEPARATOR.'klien-'.bin2hex(random_bytes(8)).'.cnf';

        try {
            $this->tulisOpsi($opsi);
            $proses = new Process([self::biner($biner), '--defaults-extra-file='.$opsi, ...$argumen]);
            $proses->setTimeout(null)->setInput($masukan)->run();

            if (! $proses->isSuccessful()) {
                throw new CadanganGagal("{$biner} gagal: ".(trim($proses->getErrorOutput()) ?: 'program tidak ditemukan. Isi CADANGAN_FOLDER_BINER.'));
            }
        } finally {
            @unlink($opsi);
        }
    }

    private function tulisOpsi(string $jalur): void
    {
        $k = self::koneksiAsal();
        $kutip = fn (mixed $v): string => '"'.addcslashes((string) $v, "\\\"\n\r").'"';
        $tujuan = filled($k['unix_socket'] ?? null) ? 'socket='.$kutip($k['unix_socket']) : 'host='.$kutip($k['host'])."\nport=".(int) $k['port'];

        // Izin dipasang sebelum sandi ditulis.
        if (! touch($jalur) || ! chmod($jalur, 0600)
            || file_put_contents($jalur, "[client]\n{$tujuan}\nuser=".$kutip($k['username'])."\npassword=".$kutip($k['password'])."\n") === false) {
            throw new CadanganGagal('Berkas opsi sementara tidak bisa ditulis.');
        }
    }
}
