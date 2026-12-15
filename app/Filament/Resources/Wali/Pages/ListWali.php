<?php

namespace App\Filament\Resources\Wali\Pages;

use App\Filament\Resources\Wali\WaliResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWali extends ListRecords
{
    protected static string $resource = WaliResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah '.mb_strtolower(istilah('wali')))];
    }
}
