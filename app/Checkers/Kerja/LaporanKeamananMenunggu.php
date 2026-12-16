<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusLaporanKeamanan;
use App\Filament\Resources\LaporanKeamanan\LaporanKeamananResource;
use App\Models\LaporanKeamananKelas;
use Illuminate\Database\Eloquent\Builder;

final class LaporanKeamananMenunggu extends CheckerKueri
{
    public function key(): string
    {
        return 'keamanan_kelas';
    }

    public function title(): string
    {
        return 'Laporan keamanan kelas menunggu tindak lanjut';
    }

    public function severity(): Lampu
    {
        return Lampu::Merah;
    }

    protected function izin(): array
    {
        return ['keamanan_kelas.tindak_lanjut'];
    }

    public function roles(): array
    {
        return ['konselor', 'wakil_kesiswaan', 'admin_unit'];
    }

    public function pemicu(): array
    {
        return ['absensi.lapor_keamanan_kelas', 'absensi.tindak_lanjut_laporan_keamanan'];
    }

    public function url(): string
    {
        return LaporanKeamananResource::getUrl();
    }

    /** @return Builder<LaporanKeamananKelas> */
    protected function kueri(Actor $actor): Builder
    {
        return LaporanKeamananKelas::query()->where('status', StatusLaporanKeamanan::Menunggu->value);
    }
}
