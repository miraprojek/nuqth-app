<?php

namespace App\Support\Cadangan;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use SplFileInfo;
use Symfony\Component\Finder\Finder;
use ZipArchive;

/**
 * Backup dan pemulihan (D-243). Isi arsip: `basis-data.sql`, `berkas/<sumber>/…`, dan `manifest.json` berisi SHA-256
 * tiap berkas serta jumlah baris tiap tabel. Zip dienkripsi menjadi `.nqc`; zip polos selalu dihapus.
 */
final class ArsipCadangan
{
    public const JENIS = ['harian', 'mingguan'];

    private const POLA = '/^nuqth-(harian|mingguan)-\d{8}-\d{6}\.nqc$/';

    private const DUMP = 'basis-data.sql';

    private const MANIFES = 'manifest.json';

    /** @return array{jalur: string, ukuran: int, berkas: int, tabel: int, luar: string|null, dihapus: int} */
    public function buat(string $jenis): array
    {
        $folder = self::folder();
        File::ensureDirectoryExists($folder, 0700);
        $jalur = $folder.DIRECTORY_SEPARATOR."nuqth-{$jenis}-".now()->format('Ymd-His').'.nqc';

        $hasil = $this->diFolderKerja(function (string $kerja) use ($jalur): array {
            $sql = $kerja.DIRECTORY_SEPARATOR.self::DUMP;
            $sebelum = AlatMysql::jumlahBaris();
            (new AlatMysql($kerja))->ekspor($sql);
            $sesudah = AlatMysql::jumlahBaris();

            // Data bisa berubah selama dump; rentang sebelum–sesudah dipakai saat memeriksa hasil pemulihan.
            $tabel = [];
            foreach ($sesudah as $nama => $n) {
                $awal = $sebelum[$nama] ?? $n;
                $tabel[$nama] = [min($awal, $n), max($awal, $n)];
            }

            $isi = [self::DUMP => $sql, ...$this->berkasSumber()];
            $zip = $kerja.DIRECTORY_SEPARATOR.'arsip.zip';
            $this->susunZip($zip, $isi, $tabel);
            // Dibaca ulang dari zip: berkas yang berubah di tengah proses ketahuan sekarang, bukan saat pemulihan.
            $this->periksaZip($zip);
            $sementara = $jalur.'.sebagian';

            try {
                SandiBerkas::tutup($zip, $sementara);
                File::move($sementara, $jalur);
            } finally {
                File::delete($sementara);
            }

            return ['berkas' => count($isi) - 1, 'tabel' => count($tabel)];
        });

        $this->tulisChecksum($jalur, (string) hash_file('sha256', $jalur));
        $luar = $this->salinKeLuar($jalur);

        return ['jalur' => $jalur, 'ukuran' => (int) filesize($jalur), ...$hasil, 'luar' => $luar, 'dihapus' => $this->rapikan($folder, $jenis) + ($luar === null ? 0 : $this->rapikan(dirname($luar), $jenis))];
    }

    /**
     * Semua pemeriksaan selesai sebelum ada yang ditulis ke target.
     *
     * @return array{berkas: int, tabel: int, dibuat: string, tanpa_checksum: bool}
     */
    public function pulihkan(string $arsip, string $basisData, string $folder): array
    {
        AlatMysql::periksaNama($basisData);

        if (! is_file($arsip)) {
            throw new CadanganGagal("Arsip tidak ditemukan: {$arsip}");
        }

        $this->pastikanFolderKosong($folder);
        $tanpaChecksum = ! $this->periksaChecksum($arsip);
        File::ensureDirectoryExists(self::folder(), 0700);

        return $this->diFolderKerja(function (string $kerja) use ($arsip, $basisData, $folder, $tanpaChecksum): array {
            $jalurZip = $kerja.DIRECTORY_SEPARATOR.'arsip.zip';
            SandiBerkas::bukaSegel($arsip, $jalurZip);
            $manifes = $this->periksaZip($jalurZip);
            AlatMysql::siapkanKosong($basisData);

            $zip = $this->bukaZip($jalurZip);
            $sql = $kerja.DIRECTORY_SEPARATOR.self::DUMP;

            foreach (array_keys($manifes['berkas']) as $nama) {
                $this->ekstrak($zip, $nama, $nama === self::DUMP ? $sql : $folder.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, Str::after($nama, 'berkas/')));
            }

            $zip->close();
            (new AlatMysql($kerja))->impor($basisData, $sql);
            $this->bandingkanBaris($manifes['tabel'], AlatMysql::jumlahBaris($basisData));

            return ['berkas' => count($manifes['berkas']) - 1, 'tabel' => count($manifes['tabel']), 'dibuat' => $manifes['dibuat'], 'tanpa_checksum' => $tanpaChecksum];
        });
    }

    /** Arsip terbaru buatan perintah ini, untuk `pondok:periksa`. */
    public static function terbaru(): ?int
    {
        $waktu = array_map(fn (string $f): int => (int) filemtime($f), self::daftar(self::folder()));

        return $waktu === [] ? null : max($waktu);
    }

    private static function folder(): string
    {
        return rtrim((string) config('nuqth_cadangan.folder'), '/\\');
    }

    /** @return list<string> hanya berkas berpola nama buatan perintah ini, terbaru dulu; berkas lain tidak pernah disentuh */
    private static function daftar(string $folder, ?string $jenis = null): array
    {
        $nama = array_filter(is_dir($folder) ? (scandir($folder) ?: []) : [], fn (string $n): bool => preg_match(self::POLA, $n, $m) === 1 && ($jenis === null || $m[1] === $jenis));
        rsort($nama);

        return array_map(fn (string $n): string => $folder.DIRECTORY_SEPARATOR.$n, $nama);
    }

    private function rapikan(string $folder, string $jenis): int
    {
        $lama = array_slice(self::daftar($folder, $jenis), max(1, (int) config("nuqth_cadangan.retensi.{$jenis}")));

        foreach ($lama as $f) {
            File::delete([$f, $f.'.sha256']);
        }

        return count($lama);
    }

    private function salinKeLuar(string $jalur): ?string
    {
        $luar = (string) config('nuqth_cadangan.folder_luar');

        if ($luar === '') {
            return null;
        }

        // Folder tidak dibuat otomatis: bila mount terlepas, salinan jangan diam-diam masuk ke disk yang sama.
        if (! is_dir($luar)) {
            throw new CadanganGagal("Backup tersimpan di {$jalur}, tetapi folder luar tidak ditemukan: {$luar}");
        }

        $tujuan = rtrim($luar, '/\\').DIRECTORY_SEPARATOR.basename($jalur);
        $sementara = $tujuan.'.sebagian';
        $hash = (string) hash_file('sha256', $jalur);

        try {
            if (! copy($jalur, $sementara) || hash_file('sha256', $sementara) !== $hash || ! rename($sementara, $tujuan)) {
                throw new CadanganGagal("Backup tersimpan di {$jalur}, tetapi salinan luar gagal atau rusak.");
            }
        } finally {
            File::delete($sementara);
        }

        $this->tulisChecksum($tujuan, $hash);

        return $tujuan;
    }

    private function tulisChecksum(string $jalur, string $hash): void
    {
        File::put($jalur.'.sha256', $hash.'  '.basename($jalur)."\n");
    }

    /** @return bool false = tidak ada berkas `.sha256` di sebelah arsip */
    private function periksaChecksum(string $arsip): bool
    {
        if (! is_file($arsip.'.sha256')) {
            return false;
        }

        if (! hash_equals(strtolower(substr(trim(File::get($arsip.'.sha256')), 0, 64)), (string) hash_file('sha256', $arsip))) {
            throw new CadanganGagal('SHA-256 arsip tidak cocok. Arsip rusak atau sudah diubah.');
        }

        return true;
    }

    /** @return array<string, string> nama di arsip => jalur berkas */
    private function berkasSumber(): array
    {
        $hasil = [];
        $folderCadangan = array_filter(array_map(fn (mixed $f): string|false => filled($f) ? realpath((string) $f) : false, [config('nuqth_cadangan.folder'), config('nuqth_cadangan.folder_luar')]));

        /** @var array<string, string> $sumber */
        $sumber = config('nuqth_cadangan.sumber');

        foreach ($sumber as $nama => $folder) {
            if (! is_dir($folder)) {
                continue;
            }

            $kecuali = array_map(fn (string $k): string => $folder.DIRECTORY_SEPARATOR.$k, (array) config('nuqth_cadangan.kecuali'));
            $cari = Finder::create()->files()->in($folder)->ignoreDotFiles(false)->ignoreVCS(false)->notName('.gitignore')
                ->filter(fn (SplFileInfo $f): bool => ! in_array($f->getPathname(), $kecuali, true) && ! in_array($f->getRealPath(), $folderCadangan, true), true);

            foreach ($cari as $f) {
                $hasil["berkas/{$nama}/".str_replace('\\', '/', $f->getRelativePathname())] = $f->getPathname();
            }
        }

        ksort($hasil);

        return $hasil;
    }

    /**
     * @param  array<string, string>  $isi
     * @param  array<string, array{int, int}>  $tabel
     */
    private function susunZip(string $jalur, array $isi, array $tabel): void
    {
        $zip = new ZipArchive;

        if ($zip->open($jalur, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new CadanganGagal('Zip sementara tidak bisa dibuat.');
        }

        $berkas = [];

        foreach ($isi as $nama => $asal) {
            $hash = @hash_file('sha256', $asal);

            if ($hash === false || ! $zip->addFile($asal, $nama, flags: ZipArchive::FL_OVERWRITE | ZipArchive::FL_ENC_UTF_8)) {
                throw new CadanganGagal("Berkas tidak bisa dibaca: {$nama}");
            }

            // Foto, PDF, dan audio sudah terkompresi; hanya dump yang dikecilkan.
            $zip->setCompressionName($nama, $nama === self::DUMP ? ZipArchive::CM_DEFLATE : ZipArchive::CM_STORE);
            $berkas[$nama] = ['sha256' => $hash, 'ukuran' => (int) filesize($asal)];
        }

        $zip->addFromString(self::MANIFES, (string) json_encode([
            'versi' => 1, 'dibuat' => now()->toIso8601String(), 'tabel' => $tabel, 'berkas' => $berkas,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if (! @$zip->close()) {
            throw new CadanganGagal('Zip gagal ditulis. Periksa ruang kosong di disk.');
        }
    }

    private function bukaZip(string $jalur): ZipArchive
    {
        $zip = new ZipArchive;

        return $zip->open($jalur, ZipArchive::RDONLY) === true ? $zip : throw new CadanganGagal('Isi arsip tidak bisa dibaca.');
    }

    /**
     * Daftar isi harus persis sama dengan manifes, jalurnya aman, dan SHA-256 tiap berkas cocok.
     *
     * @return array{versi: int, dibuat: string, tabel: array<string, array{int, int}>, berkas: array<string, array{sha256: string, ukuran: int}>}
     */
    private function periksaZip(string $jalur): array
    {
        $zip = $this->bukaZip($jalur);

        try {
            $m = json_decode((string) $zip->getFromName(self::MANIFES), true);

            if (! is_array($m) || ($m['versi'] ?? null) !== 1 || ! isset($m['berkas'][self::DUMP], $m['tabel'], $m['dibuat'])) {
                throw new CadanganGagal('Manifes arsip tidak ada atau tidak dikenal.');
            }

            if ($zip->numFiles !== count($m['berkas']) + 1) {
                throw new CadanganGagal('Isi arsip tidak sesuai manifes.');
            }

            foreach ($m['berkas'] as $nama => $info) {
                $nama = (string) $nama;

                if ($nama !== self::DUMP && ! self::jalurAman($nama)) {
                    throw new CadanganGagal("Jalur berkas tidak aman di arsip: {$nama}");
                }

                $f = $zip->getStream($nama);

                if ($f === false) {
                    throw new CadanganGagal("Berkas hilang dari arsip: {$nama}");
                }

                $hash = hash_init('sha256');
                hash_update_stream($hash, $f);
                fclose($f);

                if (! hash_equals((string) $info['sha256'], hash_final($hash))) {
                    throw new CadanganGagal("SHA-256 tidak cocok: {$nama}");
                }
            }

            return $m;
        } finally {
            $zip->close();
        }
    }

    private static function jalurAman(string $nama): bool
    {
        return preg_match('#^berkas/[a-z]+/[^/]#', $nama) === 1 && ! str_contains($nama, '\\') && ! str_contains($nama, ':') && ! str_contains($nama, "\0")
            && array_intersect(explode('/', $nama), ['', '.', '..']) === [];
    }

    private function pastikanFolderKosong(string $folder): void
    {
        if (is_file($folder)) {
            throw new CadanganGagal("Target adalah berkas, bukan folder: {$folder}");
        }

        if (is_dir($folder) && Finder::create()->files()->in($folder)->ignoreDotFiles(false)->ignoreVCS(false)->notName('.gitignore')->hasResults()) {
            throw new CadanganGagal("Folder {$folder} tidak kosong. Pemulihan dibatalkan.");
        }
    }

    private function ekstrak(ZipArchive $zip, string $nama, string $tujuan): void
    {
        File::ensureDirectoryExists(dirname($tujuan));
        $dari = $zip->getStream($nama);
        $ke = fopen($tujuan, 'xb');

        if ($dari === false || $ke === false || stream_copy_to_stream($dari, $ke) === false) {
            throw new CadanganGagal("Gagal menulis {$tujuan}. Periksa ruang kosong di disk.");
        }

        fclose($dari);

        if (! fclose($ke) || filesize($tujuan) !== $zip->statName($nama)['size']) {
            throw new CadanganGagal("Berkas tidak tertulis utuh: {$tujuan}. Periksa ruang kosong di disk.");
        }
    }

    /**
     * @param  array<string, array{int, int}>  $harapan
     * @param  array<string, int>  $nyata
     */
    private function bandingkanBaris(array $harapan, array $nyata): void
    {
        $beda = array_keys(array_filter($harapan, fn (array $h, string $t): bool => ! isset($nyata[$t]) || $nyata[$t] < $h[0] || $nyata[$t] > $h[1], ARRAY_FILTER_USE_BOTH));

        if ($beda !== [] || count($harapan) !== count($nyata)) {
            throw new CadanganGagal('Data sudah dipulihkan, tetapi jumlah baris berbeda dari manifes: '.(implode(', ', $beda) ?: 'jumlah tabel tidak sama').'.');
        }
    }

    /**
     * @template T
     *
     * @param  callable(string): T  $kerja
     * @return T
     */
    private function diFolderKerja(callable $kerja): mixed
    {
        $folder = self::folder().DIRECTORY_SEPARATOR.'.kerja-'.bin2hex(random_bytes(8));
        File::makeDirectory($folder, 0700);

        try {
            return $kerja($folder);
        } finally {
            File::deleteDirectory($folder);
        }
    }
}
