<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusDokumen;
use App\Filament\Resources\RewardPegawai\RewardPegawaiResource;
use App\Models\RewardPegawai;
use Illuminate\Database\Eloquent\Builder;

final class RewardMenunggu extends CheckerKueri
{
    public function key(): string
    {
        return 'reward_menunggu';
    }

    public function title(): string
    {
        return 'Reward pegawai menunggu persetujuan';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['reward.setujui'];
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
        return ['reward.ajukan_reward', 'reward.setujui_reward'];
    }

    public function url(): string
    {
        return RewardPegawaiResource::getUrl();
    }

    /** @return Builder<RewardPegawai> */
    protected function kueri(Actor $actor): Builder
    {
        return RewardPegawai::query()->where('status', StatusDokumen::Menunggu->value);
    }
}
