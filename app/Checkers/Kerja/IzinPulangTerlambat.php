<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusIzinSantri;
use App\Filament\Resources\IzinSantri\IzinSantriResource;
use App\Models\IzinSantri;
use Illuminate\Database\Eloquent\Builder;

final class IzinPulangTerlambat extends CheckerKueri
{
    public function key(): string
    {
        return 'izin_terlambat';
    }

    public function title(): string
    {
        return 'Santri izin belum kembali melewati jadwal';
    }

    public function severity(): Lampu
    {
        return Lampu::Merah;
    }

    protected function izin(): array
    {
        return ['izin_santri.putuskan', 'izin_santri.gerbang'];
    }

    public function roles(): array
    {
        return ['musyrif', 'wakil_kesiswaan', 'admin_unit'];
    }

    public function pemicu(): array
    {
        return ['absensi.catat_gerbang_izin', 'absensi.putuskan_izin_santri'];
    }

    public function url(): string
    {
        return IzinSantriResource::getUrl();
    }

    /** @return Builder<IzinSantri> */
    protected function kueri(Actor $actor): Builder
    {
        return IzinSantri::query()->where('status', StatusIzinSantri::Keluar->value)->where('rencana_kembali', '<', now());
    }
}
