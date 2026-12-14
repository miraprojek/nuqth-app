<?php

namespace App\Filament\Resources\IzinSantri\Pages;

use App\Filament\Resources\IzinSantri\IzinSantriResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListIzinSantri extends ListRecords
{
    protected static string $resource = IzinSantriResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajukan izin')];
    }
}
