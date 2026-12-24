<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusLayanan;
use App\Filament\Pages\Surat\SuratSaya;
use App\Models\Disposisi;
use Illuminate\Database\Eloquent\Builder;

final class DisposisiSaya extends CheckerKueri
{
    public function key(): string
    {
        return 'disposisi';
    }

    public function title(): string
    {
        return 'Disposisi surat untuk Anda';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['surat.view', 'surat.disposisi'];
    }

    /** Penerima disposisi bisa pegawai tanpa izin surat; hitungannya selalu milik sendiri (D-229). */
    public function berlakuUntuk(Actor $actor): bool
    {
        return parent::berlakuUntuk($actor) || self::pegawaiId($actor) !== null;
    }

    public function roles(): array
    {
        return ['wakil_humas', 'tendik'];
    }

    public function pemicu(): array
    {
        return ['surat.disposisikan_surat', 'surat.tindak_lanjut_disposisi'];
    }

    public function url(): string
    {
        return SuratSaya::getUrl();
    }

    /** @return Builder<Disposisi> */
    protected function kueri(Actor $actor): Builder
    {
        return Disposisi::query()->where('kepada_user_id', $actor->userId ?? 0)->where('status', '!=', StatusLayanan::Selesai->value);
    }
}
