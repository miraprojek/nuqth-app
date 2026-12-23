<?php

namespace App\Filament\Resources\Santri\Pages;

use App\Filament\Resources\Santri\SantriResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewSantri extends ViewRecord
{
    protected static string $resource = SantriResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...SantriResource::aksiCetak(),
            EditAction::make(),
            ActionGroup::make([
                SantriResource::aksiPinBelanja(),
                SantriResource::aksiMutasi(),
                SantriResource::aksiHapus(),
            ]),
        ];
    }
}
