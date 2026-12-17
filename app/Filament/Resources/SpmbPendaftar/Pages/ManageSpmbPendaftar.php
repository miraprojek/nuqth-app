<?php

namespace App\Filament\Resources\SpmbPendaftar\Pages;

use App\Enums\StatusPendaftar;
use App\Filament\Resources\SpmbPendaftar\SpmbPendaftarResource;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageSpmbPendaftar extends ManageRecords
{
    protected static string $resource = SpmbPendaftarResource::class;

    /** Tab per tahap alur SPMB; angka tab memakai kueri tercakup unit yang sama dengan tabel. */
    public function getTabs(): array
    {
        $hitung = fn (array $status): int => SpmbPendaftarResource::getEloquentQuery()->whereIn('status', $status)->count();
        $tab = fn (string $label, array $status): Tab => Tab::make($label)->badge($hitung($status) ?: null)
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $status));

        return [
            'semua' => Tab::make('Semua'),
            'verifikasi' => $tab('Perlu verifikasi', [StatusPendaftar::Baru->value]),
            'perbaikan' => $tab('Perbaikan', [StatusPendaftar::Perbaikan->value]),
            'seleksi' => $tab('Seleksi', [StatusPendaftar::Terverifikasi->value]),
            'diterima' => $tab('Diterima', [StatusPendaftar::Diterima->value]),
            'hasil' => $tab('Cadangan & ditolak', [StatusPendaftar::Cadangan->value, StatusPendaftar::Ditolak->value]),
            'santri' => $tab('Menjadi '.mb_strtolower(istilah('santri')), [StatusPendaftar::MenjadiSantri->value]),
        ];
    }
}
