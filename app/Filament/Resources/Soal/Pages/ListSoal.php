<?php

namespace App\Filament\Resources\Soal\Pages;

use App\Filament\Resources\Soal\SoalResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSoal extends ListRecords
{
    protected static string $resource = SoalResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah soal')];
    }
}
