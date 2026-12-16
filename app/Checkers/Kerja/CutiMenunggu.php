<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusDokumen;
use App\Filament\Resources\CutiPengajuan\CutiPengajuanResource;
use App\Models\CutiPengajuan;
use Illuminate\Database\Eloquent\Builder;

final class CutiMenunggu extends CheckerKueri
{
    public function key(): string
    {
        return 'cuti';
    }

    public function title(): string
    {
        return 'Pengajuan cuti menunggu keputusan';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['cuti.setujui'];
    }

    public function roles(): array
    {
        return ['mudir'];
    }

    public function pemicu(): array
    {
        return ['kepegawaian.ajukan_cuti', 'kepegawaian.putuskan_cuti'];
    }

    public function url(): string
    {
        return CutiPengajuanResource::getUrl();
    }

    /** @return Builder<CutiPengajuan> */
    protected function kueri(Actor $actor): Builder
    {
        return CutiPengajuan::query()->where('status', StatusDokumen::Diajukan->value);
    }
}
