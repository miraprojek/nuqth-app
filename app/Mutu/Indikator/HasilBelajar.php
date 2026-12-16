<?php

namespace App\Mutu\Indikator;

use App\Filament\Pages\InputNilai;
use App\Mutu\HasilIndikator;
use App\Mutu\KonteksRapor;
use Illuminate\Support\Facades\DB;

/**
 * Hasil belajar: persentase pasangan santri–mapel semester aktif yang rata-rata nilainya ≥ KKM mapel.
 * Syarat: minimal 30% mapel-kelas semester aktif sudah punya nilai.
 */
final class HasilBelajar extends Indicator
{
    public const MIN_CAKUPAN = 0.3;

    public function key(): string
    {
        return 'hasil_belajar';
    }

    public function label(): string
    {
        return 'Hasil belajar';
    }

    public function rumus(): string
    {
        return 'Persentase santri per mapel semester aktif yang rata-rata nilainya mencapai KKM.';
    }

    public function syaratMinimum(): string
    {
        return 'Minimal 30% mapel di kelas semester aktif sudah diisi nilainya.';
    }

    public function menu(): string
    {
        return 'Input Nilai';
    }

    public function tautan(): string
    {
        return InputNilai::getUrl();
    }

    public function kumpulkan(KonteksRapor $konteks): array
    {
        $mk = DB::table('mapel_kelas as mk')->join('kelas as k', 'k.id', '=', 'mk.kelas_id')
            ->join('tahun_ajaran as ta', 'ta.id', '=', 'k.tahun_ajaran_id')
            ->where('ta.is_aktif', true)->whereNull('k.deleted_at');
        $konteks->batasiUnit($mk, 'k.unit_id');

        $nilaiAda = fn ($q) => $q->select(DB::raw(1))->from('nilai as n')->whereColumn('n.mapel_kelas_id', 'mk.id')
            ->whereColumn('n.tahun_ajaran_id', 'ta.id')->whereColumn('n.semester', 'ta.semester_aktif')->whereNull('n.deleted_at')->whereNotNull('n.angka');

        $pasangan = DB::table('nilai as n')->join('mapel_kelas as mk', 'mk.id', '=', 'n.mapel_kelas_id')
            ->join('kelas as k', 'k.id', '=', 'mk.kelas_id')->join('tahun_ajaran as ta', 'ta.id', '=', 'n.tahun_ajaran_id')
            ->join('mapel as m', 'm.id', '=', 'mk.mapel_id')
            ->where('ta.is_aktif', true)->whereColumn('n.semester', 'ta.semester_aktif')->whereColumn('k.tahun_ajaran_id', 'ta.id')
            ->whereNull('n.deleted_at')->whereNull('k.deleted_at')->whereNotNull('n.angka')
            ->groupBy('n.santri_id', 'n.mapel_kelas_id', 'm.kkm')
            ->selectRaw('avg(n.angka) as rata, m.kkm as kkm');
        $konteks->batasiUnit($pasangan, 'k.unit_id');

        $ringkas = DB::query()->fromSub($pasangan, 'p')->selectRaw('count(*) as total, coalesce(sum(case when rata >= kkm then 1 else 0 end), 0) as tuntas')->first();

        return [
            'mapel_kelas' => (clone $mk)->count(),
            'mapel_kelas_dinilai' => (clone $mk)->whereExists($nilaiAda)->count(),
            'pasangan' => (int) ($ringkas->total ?? 0),
            'tuntas' => (int) ($ringkas->tuntas ?? 0),
        ];
    }

    public function nilai(array $data): HasilIndikator
    {
        $mk = self::angka($data, 'mapel_kelas');
        $dinilai = self::angka($data, 'mapel_kelas_dinilai');
        $pasangan = self::angka($data, 'pasangan');
        $cakupan = $mk > 0 ? $dinilai / $mk : 0.0;
        $cukup = $mk > 0 && $pasangan > 0 && $cakupan >= self::MIN_CAKUPAN;
        $skor = $pasangan > 0 ? self::angka($data, 'tuntas') / $pasangan * 100 : null;

        return $this->hasil(
            $skor,
            $cukup,
            $skor === null ? 'Belum ada nilai semester aktif.' : self::persen($skor).' santri per mapel tuntas KKM.',
            $mk <= 0 ? 'Belum ada mapel di kelas tahun ajaran aktif.' : 'Baru '.self::persen($cakupan * 100).' mapel yang dinilai (perlu ≥ 30%).',
            $data,
        );
    }
}
