<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusLayanan;
use App\Filament\Resources\SuratMasuk\SuratMasukResource;
use App\Models\SuratMasuk;
use Illuminate\Database\Eloquent\Builder;

final class SuratMasukBaru extends CheckerKueri
{
    public function key(): string
    {
        return 'surat_masuk';
    }

    public function title(): string
    {
        return 'Surat masuk belum didisposisi';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['surat.disposisi'];
    }

    public function roles(): array
    {
        return ['mudir', 'admin_unit'];
    }

    public function pemicu(): array
    {
        return ['surat.catat_surat_masuk', 'surat.disposisikan_surat', 'surat.tindak_lanjut_disposisi'];
    }

    public function url(): string
    {
        return SuratMasukResource::getUrl();
    }

    /** @return Builder<SuratMasuk> */
    protected function kueri(Actor $actor): Builder
    {
        return SuratMasuk::query()->where('status', StatusLayanan::Baru->value);
    }
}
