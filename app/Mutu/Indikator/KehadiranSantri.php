<?php

namespace App\Mutu\Indikator;

use App\Filament\Pages\AbsenSaya;
use App\Mutu\HasilIndikator;
use App\Mutu\KonteksRapor;
use Illuminate\Support\Facades\DB;

/** Kehadiran santri 30 hari terakhir: (hadir + dispensasi) / seluruh catatan absensi harian. Syarat ≥ 3 hari tercatat. */
final class KehadiranSantri extends Indicator
{
    public const HARI = 30;

    public const MIN_HARI = 3;

    public function key(): string
    {
        return 'kehadiran';
    }

    public function label(): string
    {
        return 'Kehadiran santri';
    }

    public function rumus(): string
    {
        return 'Persentase catatan hadir (termasuk dispensasi) dari absensi harian 30 hari terakhir.';
    }

    public function syaratMinimum(): string
    {
        return 'Absensi harian tercatat minimal 3 hari dalam 30 hari terakhir.';
    }

    public function menu(): string
    {
        return 'Absen';
    }

    public function tautan(): string
    {
        return AbsenSaya::getUrl();
    }

    public function kumpulkan(KonteksRapor $konteks): array
    {
        $q = DB::table('absensi_harian')->whereNull('deleted_at')
            ->whereBetween('tanggal', [$konteks->mulai(self::HARI)->toDateString(), $konteks->tanggal->toDateString()]);
        $konteks->batasiUnit($q, 'unit_id');

        $r = $q->selectRaw("count(*) as catatan, coalesce(sum(case when status in ('hadir','dispensasi') then 1 else 0 end), 0) as hadir, count(distinct tanggal) as hari")->first();

        return ['catatan' => (int) ($r->catatan ?? 0), 'hadir' => (int) ($r->hadir ?? 0), 'hari' => (int) ($r->hari ?? 0)];
    }

    public function nilai(array $data): HasilIndikator
    {
        $catatan = self::angka($data, 'catatan');
        $hari = (int) self::angka($data, 'hari');
        $skor = $catatan > 0 ? self::angka($data, 'hadir') / $catatan * 100 : null;

        return $this->hasil(
            $skor,
            $catatan > 0 && $hari >= self::MIN_HARI,
            $skor === null ? 'Belum ada absensi harian.' : 'Rata-rata kehadiran '.self::persen($skor).' dalam '.$hari.' hari tercatat.',
            'Baru '.$hari.' hari absensi tercatat (perlu ≥ '.self::MIN_HARI.' hari).',
            $data,
        );
    }
}
