<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusIzinSantri;
use App\Filament\Resources\IzinSantri\IzinSantriResource;
use App\Models\IzinSantri;
use Illuminate\Database\Eloquent\Builder;

final class IzinSantriMenunggu extends CheckerKueri
{
    public function key(): string
    {
        return 'izin_santri';
    }

    public function title(): string
    {
        return 'Izin santri menunggu persetujuan';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['izin_santri.putuskan'];
    }

    public function roles(): array
    {
        return ['wakil_kesiswaan', 'admin_unit'];
    }

    public function pemicu(): array
    {
        return ['absensi.ajukan_izin_santri', 'absensi.putuskan_izin_santri'];
    }

    public function url(): string
    {
        return IzinSantriResource::getUrl();
    }

    /** @return Builder<IzinSantri> */
    protected function kueri(Actor $actor): Builder
    {
        return IzinSantri::query()->where('status', StatusIzinSantri::Diajukan->value);
    }
}
