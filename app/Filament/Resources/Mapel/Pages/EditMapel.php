<?php

namespace App\Filament\Resources\Mapel\Pages;

use App\Actions\Akademik\UbahMapel;
use App\Filament\Resources\Mapel\MapelResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditMapel extends EditRecord
{
    protected static string $resource = MapelResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! Aksi::jalankan(app(UbahMapel::class), ['mapel_id' => $record->getKey(), ...Arr::except($data, ['unit_id'])])->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
