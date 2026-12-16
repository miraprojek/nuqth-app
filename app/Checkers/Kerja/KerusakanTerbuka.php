<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusLayanan;
use App\Filament\Resources\LaporanKerusakan\LaporanKerusakanResource;
use App\Models\LaporanKerusakan;
use Illuminate\Database\Eloquent\Builder;

final class KerusakanTerbuka extends CheckerKueri
{
    public function key(): string
    {
        return 'laporan_kerusakan';
    }

    public function title(): string
    {
        return 'Laporan kerusakan belum selesai';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['sarpras.kelola'];
    }

    public function roles(): array
    {
        return ['wakil_sarpras', 'admin_unit'];
    }

    public function pemicu(): array
    {
        return ['sarpras.lapor_kerusakan', 'sarpras.tangani_kerusakan'];
    }

    public function url(): string
    {
        return LaporanKerusakanResource::getUrl();
    }

    /** @return Builder<LaporanKerusakan> */
    protected function kueri(Actor $actor): Builder
    {
        return LaporanKerusakan::query()->whereIn('status', [StatusLayanan::Baru->value, StatusLayanan::Ditugaskan->value, StatusLayanan::Dikerjakan->value]);
    }
}
