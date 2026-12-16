<?php

namespace App\Mutu;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Analitik Akademik (SPEC §6.9): rata-rata & ketuntasan (nilai ≥ KKM mapel) semester aktif per kelas dan per mapel,
 * serta sebaran nilai. Hanya angka agregat; dicache 15 menit per cakupan unit.
 */
final class AnalitikAkademik
{
    public const TTL = 900;

    /** Batas sebaran nilai (label => [bawah, atas)) */
    public const SEBARAN = ['< 60' => [0, 60], '60–69' => [60, 70], '70–79' => [70, 80], '80–89' => [80, 90], '≥ 90' => [90, 101]];

    /**
     * @return array{kelas: list<array{kelas: string, santri: int, nilai: int, rata: float, tuntas: float}>,
     *     mapel: list<array{mapel: string, nilai: int, rata: float, tuntas: float}>, sebaran: array<string, int>, total: int, rata: float|null, tuntas: float|null}
     */
    public function ringkas(KonteksRapor $konteks): array
    {
        /** @var array{kelas: list<array{kelas: string, santri: int, nilai: int, rata: float, tuntas: float}>, mapel: list<array{mapel: string, nilai: int, rata: float, tuntas: float}>, sebaran: array<string, int>, total: int, rata: float|null, tuntas: float|null} */
        return Cache::remember('analitik-akademik:'.$konteks->cakupan().':'.$konteks->tanggal->toDateString(), self::TTL, fn (): array => $this->hitung($konteks));
    }

    /**
     * @return array{kelas: list<array{kelas: string, santri: int, nilai: int, rata: float, tuntas: float}>,
     *     mapel: list<array{mapel: string, nilai: int, rata: float, tuntas: float}>, sebaran: array<string, int>, total: int, rata: float|null, tuntas: float|null}
     */
    private function hitung(KonteksRapor $konteks): array
    {
        $dasar = fn () => $konteks->batasiUnit(DB::table('nilai as n')
            ->join('mapel_kelas as mk', 'mk.id', '=', 'n.mapel_kelas_id')
            ->join('mapel as m', 'm.id', '=', 'mk.mapel_id')
            ->join('kelas as k', 'k.id', '=', 'mk.kelas_id')
            ->join('tahun_ajaran as ta', 'ta.id', '=', 'n.tahun_ajaran_id')
            ->where('ta.is_aktif', true)->whereColumn('n.semester', 'ta.semester_aktif')
            ->whereNull('n.deleted_at')->whereNotNull('n.angka')->whereNull('k.deleted_at'), 'k.unit_id');

        $tuntas = 'sum(case when n.angka >= coalesce(m.kkm, 70) then 1 else 0 end)';

        $kelas = $dasar()->groupBy('k.id', 'k.nama')->orderBy('k.nama')
            ->selectRaw("k.nama as kelas, count(distinct n.santri_id) as santri, count(*) as n, avg(n.angka) as rata, {$tuntas} as tuntas")->get()
            ->map(fn ($r): array => ['kelas' => (string) $r->kelas, 'santri' => (int) $r->santri, 'nilai' => (int) $r->n,
                'rata' => round((float) $r->rata, 1), 'tuntas' => round((int) $r->tuntas / max(1, (int) $r->n) * 100, 1)])->values()->all();

        $mapel = $dasar()->groupBy('m.id', 'm.nama')->orderBy('m.nama')
            ->selectRaw("m.nama as mapel, count(*) as n, avg(n.angka) as rata, {$tuntas} as tuntas")->get()
            ->map(fn ($r): array => ['mapel' => (string) $r->mapel, 'nilai' => (int) $r->n,
                'rata' => round((float) $r->rata, 1), 'tuntas' => round((int) $r->tuntas / max(1, (int) $r->n) * 100, 1)])->values()->all();

        $kolom = [];
        foreach (array_values(self::SEBARAN) as $i => [$bawah, $atas]) {
            $kolom[] = "sum(case when n.angka >= {$bawah} and n.angka < {$atas} then 1 else 0 end) as s{$i}";
        }
        $r = $dasar()->selectRaw("count(*) as n, avg(n.angka) as rata, {$tuntas} as tuntas, ".implode(', ', $kolom))->first();
        $total = (int) ($r->n ?? 0);
        $sebaran = [];
        foreach (array_keys(self::SEBARAN) as $i => $label) {
            $sebaran[$label] = (int) ($r->{'s'.$i} ?? 0);
        }

        return [
            'kelas' => $kelas, 'mapel' => $mapel, 'sebaran' => $sebaran, 'total' => $total,
            'rata' => $total > 0 ? round((float) $r->rata, 1) : null,
            'tuntas' => $total > 0 ? round((int) $r->tuntas / $total * 100, 1) : null,
        ];
    }
}
