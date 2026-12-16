<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusDokumen;
use App\Filament\Resources\TopupRequest\TopupRequestResource;
use App\Models\TopupRequest;
use Illuminate\Database\Eloquent\Builder;

final class TopupKoperasiMenunggu extends CheckerKueri
{
    public function key(): string
    {
        return 'topup_koperasi';
    }

    public function title(): string
    {
        return 'Top-up saldo koperasi menunggu verifikasi';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['koperasi.topup_verifikasi'];
    }

    protected function modul(): string
    {
        return 'koperasi';
    }

    public function roles(): array
    {
        return ['bendahara'];
    }

    public function pemicu(): array
    {
        return ['koperasi.ajukan_topup', 'koperasi.verifikasi_topup'];
    }

    public function url(): string
    {
        return TopupRequestResource::getUrl();
    }

    /** @return Builder<TopupRequest> */
    protected function kueri(Actor $actor): Builder
    {
        return TopupRequest::query()->where('status', StatusDokumen::Menunggu->value);
    }
}
