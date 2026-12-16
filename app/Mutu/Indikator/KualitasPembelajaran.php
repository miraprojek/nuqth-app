<?php

namespace App\Mutu\Indikator;

use App\Enums\KategoriSurveiMutu;
use App\Filament\Resources\Supervisi\SupervisiResource;
use App\Mutu\HasilIndikator;
use App\Mutu\KonteksRapor;
use App\Queries\HariEfektif;
use Illuminate\Support\Facades\DB;

/**
 * Kualitas pembelajaran: survei mutu "kualitas pembelajaran" (bobot 40), rata-rata nilai supervisi akademik
 * 12 bulan terakhir (40), dan kelengkapan jurnal mengajar 14 hari terakhir (20). Komponen tanpa data
 * dikeluarkan lalu bobot dinormalkan. Syarat: ≥ 10 responden survei atau ≥ 1 supervisi selesai.
 */
final class KualitasPembelajaran extends Indicator
{
    public const MIN_RESPONDEN = 10;

    public const HARI_JURNAL = 14;

    public const BOBOT = ['survei' => 40, 'supervisi' => 40, 'jurnal' => 20];

    public function key(): string
    {
        return 'kualitas_pembelajaran';
    }

    public function label(): string
    {
        return 'Kualitas pembelajaran';
    }

    public function rumus(): string
    {
        return 'Survei kualitas pembelajaran (40%), nilai supervisi akademik (40%), kelengkapan jurnal mengajar 14 hari (20%).';
    }

    public function syaratMinimum(): string
    {
        return 'Minimal 10 responden survei kualitas pembelajaran atau 1 supervisi akademik selesai.';
    }

    public function menu(): string
    {
        return 'Supervisi Akademik';
    }

    public function tautan(): string
    {
        return SupervisiResource::getUrl();
    }

    public function kumpulkan(KonteksRapor $konteks): array
    {
        $survei = SurveiMutu::skala(KategoriSurveiMutu::KualitasPembelajaran, $konteks);

        $sup = DB::table('supervisi')->whereNull('deleted_at')->where('status', 'selesai')->whereNotNull('nilai')
            ->whereBetween('tanggal', [$konteks->tanggal->subYear()->toDateString(), $konteks->tanggal->toDateString()]);
        $konteks->batasiUnit($sup, 'unit_id', true);
        $s = $sup->selectRaw('count(*) as n, avg(nilai) as rata')->first();

        [$terjadwal, $berjurnal] = $this->jurnal($konteks);

        return [
            'responden' => $survei['responden'],
            'rata_survei' => $survei['rata'],
            'supervisi' => (int) ($s->n ?? 0),
            'rata_supervisi' => round((float) ($s->rata ?? 0), 2),
            'sesi_terjadwal' => $terjadwal,
            'sesi_berjurnal' => $berjurnal,
        ];
    }

    public function nilai(array $data): HasilIndikator
    {
        $komponen = [];
        if (self::angka($data, 'responden') > 0) {
            $komponen['survei'] = self::skalaKePersen(max(1, self::angka($data, 'rata_survei')));
        }
        if (self::angka($data, 'supervisi') > 0) {
            $komponen['supervisi'] = self::angka($data, 'rata_supervisi');
        }
        if (self::angka($data, 'sesi_terjadwal') > 0) {
            $komponen['jurnal'] = min(100, self::angka($data, 'sesi_berjurnal') / self::angka($data, 'sesi_terjadwal') * 100);
        }

        $bobot = array_sum(array_intersect_key(self::BOBOT, $komponen));
        $skor = $bobot > 0 ? array_sum(array_map(fn (string $k, float $v): float => $v * self::BOBOT[$k], array_keys($komponen), $komponen)) / $bobot : null;
        $cukup = self::angka($data, 'responden') >= self::MIN_RESPONDEN || self::angka($data, 'supervisi') >= 1;

        $nama = ['survei' => 'survei', 'supervisi' => 'supervisi', 'jurnal' => 'jurnal'];

        return $this->hasil(
            $skor,
            $cukup,
            $skor === null ? 'Belum ada survei, supervisi, maupun jurnal.' : 'Dari '.implode(', ', array_intersect_key($nama, $komponen)).'.',
            'Belum ada supervisi selesai dan responden survei baru '.((int) self::angka($data, 'responden')).' (perlu ≥ '.self::MIN_RESPONDEN.').',
            $data,
        );
    }

    /** @return array{0: int, 1: int} sesi terjadwal & sesi berjurnal pada hari efektif 14 hari terakhir (s.d. kemarin). */
    private function jurnal(KonteksRapor $konteks): array
    {
        $jadwal = DB::table('jadwal as j')->join('kelas as k', 'k.id', '=', 'j.kelas_id')->join('tahun_ajaran as ta', 'ta.id', '=', 'k.tahun_ajaran_id')
            ->where('ta.is_aktif', true)->whereNull('k.deleted_at');
        $konteks->batasiUnit($jadwal, 'k.unit_id');
        $perHari = $jadwal->selectRaw('k.unit_id, j.hari, count(*) as n')->groupBy('k.unit_id', 'j.hari')->get();

        if ($perHari->isEmpty()) {
            return [0, 0];
        }

        $hariEfektif = app(HariEfektif::class);
        $akhir = $konteks->tanggal->subDay();
        $awal = $akhir->subDays(self::HARI_JURNAL - 1);
        $terjadwal = 0;

        foreach ($perHari->groupBy('unit_id') as $unit => $baris) {
            $efektif = $hariEfektif->daftar($awal, $akhir, (int) $unit);
            foreach ($efektif as $tgl) {
                $iso = (int) date('N', (int) strtotime($tgl));
                $terjadwal += (int) $baris->firstWhere('hari', $iso)?->n;
            }
        }

        $jm = DB::table('jurnal_mengajar as jm')->join('kelas as k', 'k.id', '=', 'jm.kelas_id')->whereNull('jm.deleted_at')
            ->whereBetween('jm.tanggal', [$awal->toDateString(), $akhir->toDateString()]);
        $konteks->batasiUnit($jm, 'k.unit_id');

        return [$terjadwal, $jm->count()];
    }
}
