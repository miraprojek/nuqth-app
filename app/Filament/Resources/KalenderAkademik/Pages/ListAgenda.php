<?php

namespace App\Filament\Resources\KalenderAkademik\Pages;

use App\Filament\Resources\KalenderAkademik\KalenderAkademikResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAgenda extends ListRecords
{
    protected static string $resource = KalenderAkademikResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah agenda')];
    }
}
