<?php

namespace App\Support\Akademik;

/**
 * Analisis butir soal klasik (SPEC §6.3): tingkat kesukaran p, daya beda D (27% atas − 27% bawah),
 * dan efektivitas pengecoh (opsi salah dipilih < 5% peserta = tidak berfungsi). Murni, tanpa DB.
 */
final class AnalisisButir
{
    public const PENGECOH_MIN = 0.05;

    /**
     * @param  array<int|string, array<int|string, float>>  $skor  peserta => [soal => skor 0..1 (proporsi bobot)]
     * @param  array<int|string, array<int|string, int|string|null>>  $pilihan  peserta => [soal => opsi dipilih] (khusus PG)
     * @param  array<int|string, array{kunci?: int|string|null, opsi?: list<int|string>}>  $soal
     * @return array{peserta: int, butir: array<int|string, array{p: float|null, d: float|null, kesukaran: string, daya_beda: string, pengecoh: array<int|string, array{proporsi: float, berfungsi: bool}>}>}
     */
    public static function hitung(array $skor, array $pilihan, array $soal): array
    {
        $n = count($skor);
        $total = array_map(fn (array $s): float => array_sum($s), $skor);
        arsort($total);
        $urut = array_keys($total);
        $k = $n === 0 ? 0 : max(1, (int) round($n * 0.27));
        $atas = array_slice($urut, 0, $k);
        $bawah = array_slice($urut, -$k);

        $hasil = [];

        foreach ($soal as $id => $info) {
            $semua = array_map(fn (int|string $p): float => (float) ($skor[$p][$id] ?? 0.0), $urut);
            $p = $n === 0 ? null : round(array_sum($semua) / $n, 3);
            $d = null;

            if ($n >= 4) {
                $rataAtas = array_sum(array_map(fn (int|string $x): float => (float) ($skor[$x][$id] ?? 0.0), $atas)) / $k;
                $rataBawah = array_sum(array_map(fn (int|string $x): float => (float) ($skor[$x][$id] ?? 0.0), $bawah)) / $k;
                $d = round($rataAtas - $rataBawah, 3);
            }

            $pengecoh = [];

            foreach ($info['opsi'] ?? [] as $opsi) {
                if ((string) $opsi === (string) ($info['kunci'] ?? '')) {
                    continue;
                }

                $dipilih = count(array_filter($urut, fn (int|string $x): bool => isset($pilihan[$x][$id]) && (string) $pilihan[$x][$id] === (string) $opsi));
                $proporsi = $n === 0 ? 0.0 : round($dipilih / $n, 3);
                $pengecoh[$opsi] = ['proporsi' => $proporsi, 'berfungsi' => $proporsi >= self::PENGECOH_MIN];
            }

            $hasil[$id] = [
                'p' => $p,
                'd' => $d,
                'kesukaran' => self::kesukaran($p),
                'daya_beda' => self::dayaBeda($d),
                'pengecoh' => $pengecoh,
            ];
        }

        return ['peserta' => $n, 'butir' => $hasil];
    }

    public static function kesukaran(?float $p): string
    {
        return match (true) {
            $p === null => 'belum',
            $p < 0.3 => 'sukar',
            $p <= 0.7 => 'sedang',
            default => 'mudah',
        };
    }

    public static function dayaBeda(?float $d): string
    {
        return match (true) {
            $d === null => 'belum',
            $d >= 0.4 => 'sangat_baik',
            $d >= 0.3 => 'baik',
            $d >= 0.2 => 'cukup',
            default => 'buruk',
        };
    }
}
