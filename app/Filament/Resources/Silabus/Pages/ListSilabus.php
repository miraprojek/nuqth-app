<?php

namespace App\Filament\Resources\Silabus\Pages;

use App\Filament\Resources\Silabus\SilabusResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSilabus extends ListRecords
{
    protected static string $resource = SilabusResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah silabus')];
    }
}
