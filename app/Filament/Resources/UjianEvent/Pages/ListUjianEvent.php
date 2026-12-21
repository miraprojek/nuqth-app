<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Resources\UjianJenis\UjianJenisResource;
use App\Filament\Support\Aksi;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListUjianEvent extends ListRecords
{
    protected static string $resource = UjianEventResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('jenis')->label('Jenis ujian')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->color('gray')
                ->visible(fn (): bool => Aksi::bisa('ujian_event.kelola'))->url(UjianJenisResource::getUrl('index')),
            CreateAction::make()->label('Buat event'),
        ];
    }
}
