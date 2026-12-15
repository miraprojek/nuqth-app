<?php

namespace App\Filament\Resources\KomponenNilai\Pages;

use App\Actions\Akademik\PasangKomponenBawaan;
use App\Filament\Resources\KomponenNilai\KomponenNilaiResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\Pilihan;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListKomponenNilai extends ListRecords
{
    protected static string $resource = KomponenNilaiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bawaan')
                ->label('Pasang komponen bawaan')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->visible(fn (): bool => auth()->user()?->can('komponen_nilai.kelola') ?? false)
                ->modalDescription('Menambahkan komponen standar (harian, tugas, PTS, PAS, praktik, hafalan) yang belum ada. Aman diulang.')
                ->schema([Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required()])
                ->action(fn (array $data) => Aksi::jalankanAtauBeritahu(app(PasangKomponenBawaan::class), ['unit_id' => (int) $data['unit_id']])),
            CreateAction::make()->label('Tambah komponen'),
        ];
    }
}
