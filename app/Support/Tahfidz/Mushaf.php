<?php

namespace App\Support\Tahfidz;

use InvalidArgumentException;
use RuntimeException;

/**
 * Referensi struktur mushaf standar Madinah (SPEC §6.7, §13.6 `tahfidz_catat_setoran`): 114 surah,
 * 6.236 ayat, 30 juz. Sumber tunggal: `database/data/quran_ayat.json` (juga diisikan ke tabel
 * `quran_surah`/`quran_ayat` oleh MushafSeeder). Dibaca dari berkas agar validasi tidak bergantung
 * pada seeder (D-064).
 *
 * "Indeks global" = nomor urut ayat 1–6236 (Al-Fatihah:1 = 1, An-Nas:6 = 6236).
 */
final class Mushaf
{
    public const JUMLAH_AYAT = 6236;

    public const JUMLAH_JUZ = 30;

    public const JUMLAH_HALAMAN = 604;

    /** @var array{surah: array<int, array{nomor: int, nama_latin: string, nama_arab: string, arti: string, jumlah_ayat: int, tempat: string, ayat_awal: int}>, juz_awal: array<int, int>, juz_ayat: list<int>}|null */
    private static ?array $data = null;

    public static function berkas(): string
    {
        return database_path('data/quran_ayat.json');
    }

    /**
     * @return array{surah: array<int, array{nomor: int, nama_latin: string, nama_arab: string, arti: string, jumlah_ayat: int, tempat: string, ayat_awal: int}>, juz_awal: array<int, int>, juz_ayat: list<int>}
     */
    private static function data(): array
    {
        if (self::$data !== null) {
            return self::$data;
        }

        $json = json_decode((string) file_get_contents(self::berkas()), true);

        if (! is_array($json) || ! isset($json['surah'], $json['ayat']) || count($json['ayat']) !== self::JUMLAH_AYAT) {
            throw new RuntimeException('Data mushaf rusak atau tidak lengkap: '.self::berkas());
        }

        $surah = [];
        $awal = 1;

        foreach ($json['surah'] as $s) {
            $surah[(int) $s['nomor']] = [
                'nomor' => (int) $s['nomor'],
                'nama_latin' => (string) $s['nama_latin'],
                'nama_arab' => (string) $s['nama_arab'],
                'arti' => (string) $s['arti'],
                'jumlah_ayat' => (int) $s['jumlah_ayat'],
                'tempat' => (string) $s['tempat'],
                'ayat_awal' => $awal,
            ];
            $awal += (int) $s['jumlah_ayat'];
        }

        // juz_ayat[i] = juz ayat berindeks global i+1; juz_awal[j] = indeks global ayat pertama juz j.
        $juzAyat = [];
        $juzAwal = [];

        foreach ($json['ayat'] as $i => [, , $juz]) {
            $juzAyat[] = (int) $juz;
            $juzAwal[(int) $juz] ??= $i + 1;
        }

        return self::$data = ['surah' => $surah, 'juz_awal' => $juzAwal, 'juz_ayat' => $juzAyat];
    }

    /**
     * Baris mentah untuk seeder.
     *
     * @return array{surah: list<array<string, mixed>>, ayat: list<array{0: int, 1: int, 2: int}>}
     */
    public static function mentah(): array
    {
        /** @var array{surah: list<array<string, mixed>>, ayat: list<array{0: int, 1: int, 2: int}>} */
        return json_decode((string) file_get_contents(self::berkas()), true);
    }

    /** @return array<int, array{nomor: int, nama_latin: string, nama_arab: string, arti: string, jumlah_ayat: int, tempat: string, ayat_awal: int}> */
    public static function semuaSurah(): array
    {
        return self::data()['surah'];
    }

    /** @return array{nomor: int, nama_latin: string, nama_arab: string, arti: string, jumlah_ayat: int, tempat: string, ayat_awal: int}|null */
    public static function surah(int $nomor): ?array
    {
        return self::data()['surah'][$nomor] ?? null;
    }

    public static function jumlahAyat(int $surah): int
    {
        return self::surah($surah)['jumlah_ayat'] ?? 0;
    }

    public static function ada(int $surah, int $ayat): bool
    {
        return $ayat >= 1 && $ayat <= self::jumlahAyat($surah);
    }

    /** Indeks global (1–6236) dari surah:ayat. */
    public static function indeks(int $surah, int $ayat): int
    {
        if (! self::ada($surah, $ayat)) {
            throw new InvalidArgumentException("Ayat {$surah}:{$ayat} tidak ada di mushaf.");
        }

        return self::data()['surah'][$surah]['ayat_awal'] + $ayat - 1;
    }

    /** @return array{0: int, 1: int} [surah, ayat] dari indeks global. */
    public static function posisi(int $indeks): array
    {
        if ($indeks < 1 || $indeks > self::JUMLAH_AYAT) {
            throw new InvalidArgumentException("Indeks ayat {$indeks} di luar 1–".self::JUMLAH_AYAT.'.');
        }

        foreach (array_reverse(self::data()['surah'], true) as $nomor => $s) {
            if ($indeks >= $s['ayat_awal']) {
                return [$nomor, $indeks - $s['ayat_awal'] + 1];
            }
        }

        return [1, 1];
    }

    public static function juzDariIndeks(int $indeks): int
    {
        return self::data()['juz_ayat'][$indeks - 1] ?? throw new InvalidArgumentException("Indeks ayat {$indeks} tidak valid.");
    }

    public static function juz(int $surah, int $ayat): int
    {
        return self::juzDariIndeks(self::indeks($surah, $ayat));
    }

    /** @return array{0: int, 1: int} indeks global awal & akhir juz. */
    public static function rentangJuz(int $juz): array
    {
        if ($juz < 1 || $juz > self::JUMLAH_JUZ) {
            throw new InvalidArgumentException("Juz {$juz} di luar 1–30.");
        }

        $awal = self::data()['juz_awal'][$juz];
        $akhir = $juz === self::JUMLAH_JUZ ? self::JUMLAH_AYAT : self::data()['juz_awal'][$juz + 1] - 1;

        return [$awal, $akhir];
    }

    public static function ayatDalamJuz(int $juz): int
    {
        [$awal, $akhir] = self::rentangJuz($juz);

        return $akhir - $awal + 1;
    }

    /** Juz tempat halaman berada (mushaf Madinah 604 halaman: juz 1 = hlm. 1–21, lalu 20 halaman per juz). */
    public static function juzDariHalaman(int $halaman): int
    {
        if ($halaman < 1 || $halaman > self::JUMLAH_HALAMAN) {
            throw new InvalidArgumentException("Halaman {$halaman} di luar 1–604.");
        }

        return $halaman <= 21 ? 1 : min(self::JUMLAH_JUZ, intdiv($halaman - 22, 20) + 2);
    }

    /** "Al-Baqarah 2:142" — label rentang setoran. */
    public static function label(int $surah, int $ayat): string
    {
        return (self::surah($surah)['nama_latin'] ?? "Surah {$surah}")." {$surah}:{$ayat}";
    }

    /** "Al-Mulk 1–30" atau "Al-Mulk 1 – Al-Qalam 10". */
    public static function labelRentang(int $surahAwal, int $ayatAwal, int $surahAkhir, int $ayatAkhir): string
    {
        $nama = fn (int $s): string => self::surah($s)['nama_latin'] ?? "Surah {$s}";

        return $surahAwal === $surahAkhir
            ? "{$nama($surahAwal)} {$ayatAwal}–{$ayatAkhir}"
            : "{$nama($surahAwal)} {$ayatAwal} – {$nama($surahAkhir)} {$ayatAkhir}";
    }

    /**
     * Pilihan surah untuk form: nomor => "1. Al-Fatihah (7 ayat)".
     *
     * @return array<int, string>
     */
    public static function pilihanSurah(): array
    {
        return array_map(
            fn (array $s): string => "{$s['nomor']}. {$s['nama_latin']} ({$s['jumlah_ayat']} ayat)",
            self::semuaSurah(),
        );
    }
}
