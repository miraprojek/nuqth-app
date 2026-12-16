<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\JenisPersetujuan;
use App\Enums\Lampu;
use App\Enums\StatusPersetujuan;
use App\Filament\Resources\Persetujuan\PersetujuanResource;
use App\Models\Persetujuan;
use Illuminate\Database\Eloquent\Builder;

final class TransaksiBesarMenunggu extends CheckerKueri
{
    public function key(): string
    {
        return 'transaksi_besar';
    }

    public function title(): string
    {
        return 'Transaksi besar menunggu persetujuan';
    }

    public function severity(): Lampu
    {
        return Lampu::Merah;
    }

    protected function izin(): array
    {
        return ['keuangan.persetujuan'];
    }

    public function roles(): array
    {
        return ['mudir'];
    }

    public function pemicu(): array
    {
        return ['keuangan.', 'kepegawaian.', 'koperasi.', 'komunikasi.perpustakaan.'];
    }

    public function url(): string
    {
        return PersetujuanResource::getUrl();
    }

    /** @return Builder<Persetujuan> */
    protected function kueri(Actor $actor): Builder
    {
        return Persetujuan::query()->where('jenis', JenisPersetujuan::TransaksiBesar->value)->where('status', StatusPersetujuan::Menunggu->value);
    }
}
