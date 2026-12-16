<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\Lampu;
use App\Enums\StatusPersetujuan;
use App\Filament\Resources\Persetujuan\PersetujuanResource;
use App\Models\Persetujuan;
use Illuminate\Database\Eloquent\Builder;

final class AgentMenunggu extends CheckerKueri
{
    public function key(): string
    {
        return 'agent_menunggu';
    }

    public function title(): string
    {
        return 'Aksi AI agent menunggu persetujuan Anda';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['keuangan.persetujuan', 'pembatalan.setujui', 'keuangan.tutup_buku_setujui'];
    }

    public function roles(): array
    {
        return ['mudir'];
    }

    public function pemicu(): array
    {
        return ['keuangan.'];
    }

    public function url(): string
    {
        return PersetujuanResource::getUrl();
    }

    /** @return Builder<Persetujuan> */
    protected function kueri(Actor $actor): Builder
    {
        return Persetujuan::query()->where('status', StatusPersetujuan::Menunggu->value)->where(fn (Builder $q) => $q->whereNotNull('agent_token_id')->orWhereIn('diajukan_via', [Channel::Mcp->value, Channel::Api->value]));
    }
}
