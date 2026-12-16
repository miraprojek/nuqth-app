<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Filament\Pages\AbsenSaya;
use App\Queries\Dasbor\KelasDiabsen;
use Illuminate\Support\Carbon;

/** Kelas yang belum diabsen harian hari ini: seluruh unit bagi staf (santri.view), kelas perwalian bagi wali kelas. */
final class KelasBelumDiabsen extends CheckerDasar
{
    public function key(): string
    {
        return 'kelas_belum_diabsen';
    }

    public function title(): string
    {
        return 'Kelas belum diabsen hari ini';
    }

    public function severity(): Lampu
    {
        return Lampu::Merah;
    }

    protected function izin(): array
    {
        return ['absensi.catat_harian'];
    }

    public function roles(): array
    {
        return ['wali_kelas', 'admin_unit'];
    }

    public function pemicu(): array
    {
        return ['absensi.catat_absensi_harian', 'absensi.koreksi_absensi', 'absensi.tempel_kartu', 'absensi.absen_wajah'];
    }

    public function url(): string
    {
        return AbsenSaya::getUrl();
    }

    public function count(Actor $actor): int
    {
        $wali = $actor->can('santri.view') ? null : (self::pegawaiId($actor) ?? 0);

        return app(KelasDiabsen::class)->pada(Carbon::today(), $wali)['belum']->count();
    }
}
