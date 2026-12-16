<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Filament\Resources\PerpustakaanPinjam\PerpustakaanPinjamResource;
use App\Models\PerpustakaanPinjam;
use Illuminate\Database\Eloquent\Builder;

final class BukuTerlambat extends CheckerKueri
{
    public function key(): string
    {
        return 'buku_terlambat';
    }

    public function title(): string
    {
        return 'Buku perpustakaan terlambat dikembalikan';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['perpustakaan.sirkulasi'];
    }

    protected function modul(): string
    {
        return 'perpustakaan';
    }

    public function roles(): array
    {
        return ['pustakawan'];
    }

    public function pemicu(): array
    {
        return ['komunikasi.perpustakaan.'];
    }

    public function url(): string
    {
        return PerpustakaanPinjamResource::getUrl();
    }

    /** @return Builder<PerpustakaanPinjam> */
    protected function kueri(Actor $actor): Builder
    {
        return PerpustakaanPinjam::query()->whereNull('tanggal_kembali')->whereDate('jatuh_tempo', '<', today());
    }
}
