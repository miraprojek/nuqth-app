<?php

namespace App\Support\Cbt;

use App\Enums\JenisSoal;

/**
 * Analisis butir soal CBT (docs/referensi/cbt-an-naba.md §10): kesukaran (P), daya pembeda (D), efektivitas pengecoh,
 * dan alfa Cronbach. Murni hitungan; pemanggil hanya memasukkan sesi SELESAI/DIKICK. Skor null (esai belum dinilai)
 * tidak ikut dihitung pada butirnya.
 *
 * @phpstan-type SoalMasuk array{id: int, nomor: int, jenis: JenisSoal, opsi: list<string>, kunci: list<string>}
 * @phpstan-type PesertaMasuk array{nilai: float, butir: array<int, array{skor: float|null, maks: float, jawaban: mixed}>}
 * @phpstan-type Pengecoh array{k: string, jumlah: int, persen: float, kunci: bool, efektif: bool}
 * @phpstan-type ButirHasil array{soal_id: int, nomor: int, jenis: string, n: int, p: float|null, kesukaran: string|null, d: float|null, pembeda: string|null, pengecoh: list<Pengecoh>, rekomendasi: string}
 */
final class AnalisisCbt
{
    /**
     * @param  list<SoalMasuk>  $soal
     * @param  list<PesertaMasuk>  $peserta
     * @return array{mesin: string, peserta: int, reliabilitas: float|null, butir: list<ButirHasil>}
     */
    public static function hitung(array $soal, array $peserta): array
    {
        // Kelompok atas/bawah disusun dari nilai keseluruhan.
        usort($peserta, fn (array $a, array $b): int => $b['nilai'] <=> $a['nilai']);

        return [
            'mesin' => 'cbt',
            'peserta' => count($peserta),
            'reliabilitas' => self::cronbach($peserta),
            'butir' => array_map(fn (array $s): array => self::butir($s, $peserta), $soal),
        ];
    }

    /**
     * @param  SoalMasuk  $soal
     * @param  list<PesertaMasuk>  $peserta  urut nilai tertinggi
     * @return ButirHasil
     */
    private static function butir(array $soal, array $peserta): array
    {
        $dapat = array_values(array_filter(array_map(fn (array $p): ?array => $p['butir'][$soal['id']] ?? null, $peserta), fn (?array $b): bool => $b !== null && $b['skor'] !== null && $b['maks'] > 0));
        $rasio = array_map(fn (array $b): float => (float) $b['skor'] / $b['maks'], $dapat);
        $n = count($rasio);
        $p = $n === 0 ? null : round(array_sum($rasio) / $n, 2);
        $kelompok = $n >= 30 ? (int) round($n * 0.27) : intdiv($n, 2);
        $d = $kelompok === 0 ? null : round((array_sum(array_slice($rasio, 0, $kelompok)) - array_sum(array_slice($rasio, -$kelompok))) / $kelompok, 2);

        return [
            'soal_id' => $soal['id'],
            'nomor' => $soal['nomor'],
            'jenis' => $soal['jenis']->value,
            'n' => $n,
            'p' => $p,
            'kesukaran' => $p === null ? null : ($p < 0.30 ? 'Sukar' : ($p > 0.70 ? 'Mudah' : 'Sedang')),
            'd' => $d,
            'pembeda' => match (true) {
                $d === null => null,
                $d < 0 => 'Bermasalah',
                $d < 0.20 => 'Jelek',
                $d < 0.30 => 'Cukup',
                $d < 0.40 => 'Baik',
                default => 'Sangat baik',
            },
            'pengecoh' => self::pengecoh($soal, $dapat),
            'rekomendasi' => self::rekomendasi($p, $d),
        ];
    }

    public static function rekomendasi(?float $p, ?float $d): string
    {
        return match (true) {
            $p === null || $d === null => 'Belum bisa dianalisis',
            $d < 0 => 'Ganti soal',
            $d < 0.20 => 'Revisi soal',
            $p < 0.30 || $p > 0.70 => 'Diterima, tinjau kesukaran',
            default => 'Diterima',
        };
    }

    /**
     * @param  SoalMasuk  $soal
     * @param  list<array{skor: float|null, maks: float, jawaban: mixed}>  $dapat
     * @return list<Pengecoh>
     */
    private static function pengecoh(array $soal, array $dapat): array
    {
        if ($dapat === [] || ! in_array($soal['jenis'], [JenisSoal::Pg, JenisSoal::PgKompleks], true)) {
            return [];
        }

        return array_map(function (string $k) use ($soal, $dapat): array {
            $jumlah = count(array_filter($dapat, fn (array $b): bool => in_array($k, (array) $b['jawaban'], true)));
            $persen = round($jumlah / count($dapat) * 100, 1);
            $kunci = in_array($k, $soal['kunci'], true);

            return ['k' => $k, 'jumlah' => $jumlah, 'persen' => $persen, 'kunci' => $kunci, 'efektif' => $kunci || $persen >= 5];
        }, $soal['opsi']);
    }

    /**
     * Alfa Cronbach; null bila peserta tidak mendapat soal yang sama, ada skor kosong, atau ragam nilainya nol.
     *
     * @param  list<PesertaMasuk>  $peserta
     */
    private static function cronbach(array $peserta): ?float
    {
        if (count($peserta) < 2) {
            return null;
        }

        $ids = array_keys($peserta[0]['butir']);
        sort($ids);
        $k = count($ids);
        $matriks = [];

        foreach ($peserta as $p) {
            $milik = array_keys($p['butir']);
            sort($milik);

            if ($milik !== $ids || in_array(null, array_column($p['butir'], 'skor'), true)) {
                return null;
            }

            $matriks[] = array_map(fn (int $id): float => (float) $p['butir'][$id]['skor'], $ids);
        }

        $total = self::ragam(array_map(array_sum(...), $matriks));

        if ($k < 2 || $total <= 0.0) {
            return null;
        }

        $butir = array_sum(array_map(fn (int $i): float => self::ragam(array_column($matriks, $i)), array_keys($ids)));

        return round($k / ($k - 1) * (1 - $butir / $total), 2);
    }

    /** @param  list<float|int>  $nilai */
    private static function ragam(array $nilai): float
    {
        $rata = array_sum($nilai) / count($nilai);

        return array_sum(array_map(fn (float|int $n): float => ($n - $rata) ** 2, $nilai)) / (count($nilai) - 1);
    }
}
