<?php

namespace App\Filament\Resources\RencanaAjar\Pages;

use App\Filament\Resources\RencanaAjar\RencanaAjarResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRencanaAjar extends ListRecords
{
    protected static string $resource = RencanaAjarResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label("Susun RPP / I'dad")];
    }
}
