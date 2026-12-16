<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusPersetujuanAbsen;
use App\Filament\Resources\AbsensiWajah\AbsensiWajahResource;
use App\Models\AbsensiWajah;
use Illuminate\Database\Eloquent\Builder;

final class AbsenLuarPondokMenunggu extends CheckerKueri
{
    public function key(): string
    {
        return 'absen_luar_pondok';
    }

    public function title(): string
    {
        return 'Absen di luar area pondok menunggu persetujuan';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['absensi_wajah.putuskan'];
    }

    public function roles(): array
    {
        return ['mudir', 'admin_unit'];
    }

    public function pemicu(): array
    {
        return ['absensi.absen_wajah_mandiri', 'absensi.absen_wajah_kiosk', 'absensi.putuskan_absen_lokasi'];
    }

    public function url(): string
    {
        return AbsensiWajahResource::getUrl();
    }

    /** @return Builder<AbsensiWajah> */
    protected function kueri(Actor $actor): Builder
    {
        return AbsensiWajah::query()->where('status_persetujuan', StatusPersetujuanAbsen::Menunggu->value);
    }
}
