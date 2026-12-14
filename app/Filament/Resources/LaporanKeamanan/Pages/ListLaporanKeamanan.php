<?php

namespace App\Filament\Resources\LaporanKeamanan\Pages;

use App\Filament\Resources\LaporanKeamanan\LaporanKeamananResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLaporanKeamanan extends ListRecords
{
    protected static string $resource = LaporanKeamananResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Buat laporan')];
    }
}
