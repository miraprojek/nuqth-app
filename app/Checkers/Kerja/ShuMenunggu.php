<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusKoperasi;
use App\Filament\Resources\ShuKoperasi\ShuKoperasiResource;
use App\Models\KoperasiShu;
use Illuminate\Database\Eloquent\Builder;

final class ShuMenunggu extends CheckerKueri
{
    public function key(): string
    {
        return 'shu_menunggu';
    }

    public function title(): string
    {
        return 'SHU koperasi menunggu pengesahan';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['koperasi.shu_sahkan'];
    }

    protected function modul(): string
    {
        return 'koperasi';
    }

    public function roles(): array
    {
        return ['mudir'];
    }

    public function pemicu(): array
    {
        return ['koperasi.susun_shu', 'koperasi.sahkan_shu'];
    }

    public function url(): string
    {
        return ShuKoperasiResource::getUrl();
    }

    /** @return Builder<KoperasiShu> */
    protected function kueri(Actor $actor): Builder
    {
        return KoperasiShu::query()->where('status', StatusKoperasi::Diajukan->value);
    }
}
