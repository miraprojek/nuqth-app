<?php

namespace App\Filament\Resources\Ujian\Pages;

use App\Filament\Resources\Ujian\UjianResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListUjian extends ListRecords
{
    protected static string $resource = UjianResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('layarCbt')->label('Buka layar CBT santri')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->url(fn (): string => route('cbt.masuk'), shouldOpenInNewTab: true),
            CreateAction::make()->label('Buat ujian'),
        ];
    }
}
