<?php

namespace App\Filament\Resources\Ruang\Pages;

use App\Filament\Resources\Ruang\RuangResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRuang extends ListRecords
{
    protected static string $resource = RuangResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah ruang')];
    }
}
