<?php

namespace App\Filament\Resources\Units\Pages;

use App\Actions\Organisasi\UbahUnit;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditUnit extends EditRecord
{
    protected static string $resource = UnitResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $result = Aksi::jalankan(app(UbahUnit::class), ['unit_id' => $record->getKey(), ...$data]);

        if (! $result->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
