<?php

namespace App\Filament\Resources\JadwalCbt\Pages;

use App\Filament\Resources\JadwalCbt\JadwalCbtResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListJadwalCbt extends ListRecords
{
    protected static string $resource = JadwalCbtResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Buat jadwal')];
    }
}
