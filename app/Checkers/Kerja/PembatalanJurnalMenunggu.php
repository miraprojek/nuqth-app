<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\JenisPersetujuan;
use App\Enums\Lampu;
use App\Enums\StatusPersetujuan;
use App\Filament\Resources\Persetujuan\PersetujuanResource;
use App\Models\Persetujuan;
use Illuminate\Database\Eloquent\Builder;

final class PembatalanJurnalMenunggu extends CheckerKueri
{
    public function key(): string
    {
        return 'pembatalan_jurnal';
    }

    public function title(): string
    {
        return 'Pembatalan jurnal menunggu persetujuan';
    }

    public function severity(): Lampu
    {
        return Lampu::Merah;
    }

    protected function izin(): array
    {
        return ['pembatalan.setujui'];
    }

    public function roles(): array
    {
        return ['mudir'];
    }

    public function pemicu(): array
    {
        return ['keuangan.ajukan_pembatalan', 'keuangan.putuskan_persetujuan'];
    }

    public function url(): string
    {
        return PersetujuanResource::getUrl();
    }

    /** @return Builder<Persetujuan> */
    protected function kueri(Actor $actor): Builder
    {
        return Persetujuan::query()->where('jenis', JenisPersetujuan::Pembatalan->value)->where('status', StatusPersetujuan::Menunggu->value);
    }
}
