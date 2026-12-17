<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Models\AgentAksi;
use Illuminate\Database\Eloquent\Builder;

/** Aksi R2 AI agent yang menunggu keputusan manusia di Antrean Persetujuan Agent (Fase 12, D-127). */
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
        return ['agent.setujui'];
    }

    public function roles(): array
    {
        return ['mudir', 'admin_unit', 'bendahara'];
    }

    public function pemicu(): array
    {
        return ['agent.'];
    }

    public function url(): string
    {
        return url('/admin/agent/antrean');
    }

    /** @return Builder<AgentAksi> */
    protected function kueri(Actor $actor): Builder
    {
        return AgentAksi::query()->dapatDiputuskan($actor);
    }
}
