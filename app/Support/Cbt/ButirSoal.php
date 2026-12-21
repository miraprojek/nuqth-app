<?php

namespace App\Support\Cbt;

use App\Enums\JenisSoal;
use Illuminate\Validation\ValidationException;

/**
 * Bentuk baku `opsi_json` & `kunci_json` per tipe soal (docs/referensi/cbt-an-naba.md §5.1). Kunci opsi
 * disusun ulang menurut urutan (A–F, 1–20, a–l), jadi kunci jawaban ikut diterjemahkan.
 */
final class ButirSoal
{
    public const TIPE = [JenisSoal::Pg, JenisSoal::PgKompleks, JenisSoal::Bs, JenisSoal::Menjodohkan, JenisSoal::Esai];

    private const HURUF = 'ABCDEF';

    private const KANAN = 'abcdefghijkl';

    /**
     * @param  list<int>  $gambar  id gambar yang sah
     * @return array{opsi: array<int|string, mixed>|null, kunci: mixed}
     *
     * @throws ValidationException
     */
    public static function baku(JenisSoal $jenis, mixed $opsi, mixed $kunci, array $gambar = []): array
    {
        return match ($jenis) {
            JenisSoal::Pg, JenisSoal::PgKompleks => self::pilihan($jenis, $opsi, $kunci, $gambar),
            JenisSoal::Bs => self::benarSalah($opsi, $kunci, $gambar),
            JenisSoal::Menjodohkan => self::jodoh($opsi, $kunci, $gambar),
            JenisSoal::Esai => ['opsi' => null, 'kunci' => self::esai($kunci, $gambar)],
            JenisSoal::Isian => self::gagal('jenis', 'Isian singkat tidak tersedia di bank CBT. Pakai esai dengan kata kunci.'),
        };
    }

    public static function bobotBawaan(JenisSoal $jenis): float
    {
        return $jenis === JenisSoal::Esai ? 5.0 : 1.0;
    }

    /**
     * @param  list<int>  $gambar
     * @return array{opsi: list<array{k: string, t: string}>, kunci: string|list<string>}
     */
    private static function pilihan(JenisSoal $jenis, mixed $opsi, mixed $kunci, array $gambar): array
    {
        [$daftar, $peta] = self::daftar($opsi, fn (int $i): string => self::HURUF[$i] ?? '', $gambar, 'Opsi');
        $n = count($daftar);

        if ($n < 2 || $n > 6) {
            self::gagal('opsi_json', 'Pilihan ganda butuh 2 sampai 6 opsi.');
        }

        $benar = [];

        foreach ((array) $kunci as $k) {
            $benar[] = $peta[(string) $k] ?? self::gagal('kunci_json', "Kunci \"{$k}\" tidak ada di daftar opsi.");
        }

        $benar = array_values(array_unique($benar));
        sort($benar);

        if ($jenis === JenisSoal::Pg) {
            return ['opsi' => $daftar, 'kunci' => count($benar) === 1 ? $benar[0] : self::gagal('kunci_json', 'Pilihan ganda harus punya tepat 1 kunci.')];
        }

        return ['opsi' => $daftar, 'kunci' => $benar !== [] ? $benar : self::gagal('kunci_json', 'Pilihan ganda kompleks butuh minimal 1 kunci.')];
    }

    /**
     * @param  list<int>  $gambar
     * @return array{opsi: list<array{k: string, t: string}>, kunci: array<int|string, string>}
     */
    private static function benarSalah(mixed $opsi, mixed $kunci, array $gambar): array
    {
        [$daftar, $peta] = self::daftar($opsi, fn (int $i): string => (string) ($i + 1), $gambar, 'Pernyataan');

        if (count($daftar) < 1 || count($daftar) > 20) {
            self::gagal('opsi_json', 'Benar-salah butuh 1 sampai 20 pernyataan.');
        }

        $hasil = [];

        foreach ($peta as $lama => $baru) {
            $nilai = ((array) $kunci)[$lama] ?? null;
            $hasil[$baru] = in_array($nilai, ['B', 'S'], true) ? $nilai : self::gagal('kunci_json', "Pernyataan {$baru} belum ditandai Benar atau Salah.");
        }

        return ['opsi' => $daftar, 'kunci' => $hasil];
    }

    /**
     * @param  list<int>  $gambar
     * @return array{opsi: array{kiri: list<array{k: string, t: string}>, kanan: list<array{k: string, t: string}>}, kunci: array<int|string, string>}
     */
    private static function jodoh(mixed $opsi, mixed $kunci, array $gambar): array
    {
        $opsi = (array) $opsi;
        [$kiri, $petaKiri] = self::daftar($opsi['kiri'] ?? [], fn (int $i): string => (string) ($i + 1), $gambar, 'Premis');
        [$kanan, $petaKanan] = self::daftar($opsi['kanan'] ?? [], fn (int $i): string => self::KANAN[$i] ?? '', $gambar, 'Jawaban');

        if (count($kiri) < 2 || count($kiri) > 10) {
            self::gagal('opsi_json', 'Menjodohkan butuh 2 sampai 10 premis di kolom kiri.');
        }

        if (count($kanan) < count($kiri) || count($kanan) > 12) {
            self::gagal('opsi_json', 'Kolom kanan minimal sebanyak kolom kiri dan maksimal 12 jawaban.');
        }

        if (count(array_unique(array_column($kanan, 't'))) !== count($kanan)) {
            self::gagal('opsi_json', 'Ada jawaban yang sama di kolom kanan. Setiap jawaban harus berbeda.');
        }

        $hasil = [];

        foreach ($petaKiri as $lama => $baru) {
            $hasil[$baru] = $petaKanan[(string) (((array) $kunci)[$lama] ?? '')] ?? self::gagal('kunci_json', "Premis {$baru} belum punya pasangan yang benar.");
        }

        return ['opsi' => ['kiri' => $kiri, 'kanan' => $kanan], 'kunci' => $hasil];
    }

    /**
     * @param  list<int>  $gambar
     * @return array{rubrik: string, kata_kunci: list<array{k: list<string>, b: float}>}
     */
    private static function esai(mixed $kunci, array $gambar): array
    {
        $kunci = (array) $kunci;
        $kata = $kunci['kata_kunci'] ?? [];
        $daftar = KataKunci::urai(is_string($kata) ? $kata : KataKunci::tulis(array_values(array_filter((array) $kata, fn (mixed $k): bool => is_array($k) && isset($k['k'], $k['b'])))));

        if (count($daftar) > 30) {
            self::gagal('kunci_json', 'Maksimal 30 kata kunci per soal esai.');
        }

        return ['rubrik' => HtmlSoal::bersih((string) ($kunci['rubrik'] ?? ''), $gambar), 'kata_kunci' => $daftar];
    }

    /**
     * @param  callable(int): string  $kunci
     * @param  list<int>  $gambar
     * @return array{0: list<array{k: string, t: string}>, 1: array<int|string, string>} daftar baku & peta kunci lama => baru
     */
    private static function daftar(mixed $opsi, callable $kunci, array $gambar, string $sebutan): array
    {
        [$daftar, $peta] = [[], []];

        foreach (array_values((array) $opsi) as $i => $o) {
            $teks = HtmlSoal::bersih((string) (((array) $o)['t'] ?? ''), $gambar);

            if (HtmlSoal::kosong($teks)) {
                self::gagal('opsi_json', "{$sebutan} ke-".($i + 1).' masih kosong.');
            }

            if (mb_strlen($teks) > 5000) {
                self::gagal('opsi_json', "{$sebutan} ke-".($i + 1).' terlalu panjang (maks. 5.000 karakter).');
            }

            $baru = $kunci($i);
            $daftar[] = ['k' => $baru, 't' => $teks];
            $peta[(string) (((array) $o)['k'] ?? $baru)] = $baru;
        }

        if (count($peta) !== count($daftar)) {
            self::gagal('opsi_json', "{$sebutan} memakai kunci yang sama lebih dari sekali.");
        }

        return [$daftar, $peta];
    }

    private static function gagal(string $kolom, string $pesan): never
    {
        throw ValidationException::withMessages([$kolom => $pesan]);
    }
}
