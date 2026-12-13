<?php

namespace App\Filament\Resources\Pegawai\Pages;

use App\Filament\Pages\PusatImpor;
use App\Filament\Resources\Pegawai\PegawaiResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListPegawai extends ListRecords
{
    protected static string $resource = PegawaiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('impor')
                ->label('Impor dari Excel')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->visible(fn (): bool => PusatImpor::canAccess())
                ->url(PusatImpor::getUrl()),
            CreateAction::make()->label('Tambah pegawai'),
        ];
    }
}
