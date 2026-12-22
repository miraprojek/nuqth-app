<?php

namespace App\Queries\Ujian;

use App\Models\UjianTulisHasil;
use App\Models\UjianTulisJadwal;

/**
 * Statistik nilai ujian tulis satu jadwal (Tahap 12C-2, D-156): ringkasan, histogram 10 kelas, ketuntasan terhadap
 * KKM mapel, daftar remedial (< KKM) dan pengayaan (≥ KKM), serta kalimat insight singkat.
 */
final class StatistikTulis
{
    /**
     * @return array{n: int, rata: float|null, min: float|null, max: float|null, sd: float|null, median: float|null, kkm: int,
     *     tuntas: int, histogram: list<int>, remedial: list<array{id: int, nama: string, kelas: string, nilai: float, santri_id: int, kelas_id: int}>,
     *     pengayaan: list<array{id: int, nama: string, kelas: string, nilai: float, santri_id: int, kelas_id: int}>, insight: list<string>}
     */
    public static function untuk(UjianTulisJadwal $jadwal): array
    {
        $kkm = (int) ($jadwal->mapel->kkm ?? 75);
        $baris = UjianTulisHasil::query()->where('ujian_tulis_jadwal_id', $jadwal->id)->whereNotNull('nilai')
            ->with(['peserta.santri:id,nama', 'peserta.kelas:id,nama'])->get()
            ->map(fn (UjianTulisHasil $h): array => ['id' => $h->ujian_event_peserta_id, 'nama' => $h->peserta->santri->nama, 'kelas' => $h->peserta->kelas->nama,
                'nilai' => (float) $h->nilai, 'santri_id' => $h->peserta->santri_id, 'kelas_id' => $h->peserta->kelas_id])
            ->sortBy('nilai')->values();
        $nilai = $baris->pluck('nilai')->all();
        $n = count($nilai);
        $histogram = array_fill(0, 10, 0);

        foreach ($nilai as $v) {
            $histogram[min(9, (int) floor($v / 10))]++;
        }

        $rata = $n ? round(array_sum($nilai) / $n, 2) : null;
        $sd = $n > 1 ? round(sqrt(array_sum(array_map(fn (float $v): float => ($v - $rata) ** 2, $nilai)) / ($n - 1)), 2) : null;
        $median = $n ? ($n % 2 ? $nilai[intdiv($n, 2)] : round(($nilai[$n / 2 - 1] + $nilai[$n / 2]) / 2, 2)) : null;
        $remedial = $baris->filter(fn (array $b): bool => $b['nilai'] < $kkm)->values()->all();
        $tuntas = $n - count($remedial);
        $insight = [];

        if ($n > 0) {
            $insight[] = 'Rata-rata '.number_format((float) $rata, 1, ',', '.').'; '.count($remedial).' dari '.$n.' peserta ('.round(count($remedial) / $n * 100).'%) di bawah KKM '.$kkm.'.';

            if ($sd !== null && $sd >= 15) {
                $insight[] = 'Sebaran nilai lebar (simpangan baku '.number_format($sd, 1, ',', '.').'): kemampuan kelas tidak merata.';
            }

            if (count($remedial) / $n > 0.5) {
                $insight[] = 'Lebih dari separuh peserta belum tuntas: tinjau tingkat kesukaran soal atau pembelajaran materi ini.';
            }
        }

        return [
            'n' => $n, 'rata' => $rata, 'min' => $n ? min($nilai) : null, 'max' => $n ? max($nilai) : null, 'sd' => $sd, 'median' => $median,
            'kkm' => $kkm, 'tuntas' => $tuntas, 'histogram' => $histogram, 'remedial' => $remedial,
            'pengayaan' => $baris->filter(fn (array $b): bool => $b['nilai'] >= $kkm)->sortByDesc('nilai')->values()->all(),
            'insight' => $insight,
        ];
    }
}
