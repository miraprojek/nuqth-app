<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusLayanan;
use App\Filament\Resources\Tiket\TiketResource;
use App\Models\Tiket;
use Illuminate\Database\Eloquent\Builder;

final class TiketBelumDijawab extends CheckerKueri
{
    public function key(): string
    {
        return 'tiket';
    }

    public function title(): string
    {
        return 'Tiket bantuan belum dijawab';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['tiket.tangani'];
    }

    public function roles(): array
    {
        return ['admin_unit', 'wakil_humas'];
    }

    public function pemicu(): array
    {
        return ['komunikasi.bantuan.'];
    }

    public function url(): string
    {
        return TiketResource::getUrl();
    }

    /** @return Builder<Tiket> */
    protected function kueri(Actor $actor): Builder
    {
        return Tiket::query()->where('status', StatusLayanan::Baru->value);
    }
}
