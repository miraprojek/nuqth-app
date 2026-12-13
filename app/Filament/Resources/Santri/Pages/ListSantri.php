<?php

namespace App\Filament\Resources\Santri\Pages;

use App\Filament\Pages\PusatImpor;
use App\Filament\Resources\Santri\SantriResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListSantri extends ListRecords
{
    protected static string $resource = SantriResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('impor')
                ->label('Impor dari Excel')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->visible(fn (): bool => PusatImpor::canAccess())
                ->url(PusatImpor::getUrl()),
            CreateAction::make()->label('Tambah '.mb_strtolower(istilah('santri'))),
        ];
    }
}
