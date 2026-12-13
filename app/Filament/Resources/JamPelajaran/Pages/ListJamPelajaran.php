<?php

namespace App\Filament\Resources\JamPelajaran\Pages;

use App\Filament\Resources\JamPelajaran\JamPelajaranResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListJamPelajaran extends ListRecords
{
    protected static string $resource = JamPelajaranResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah jam pelajaran')];
    }
}
