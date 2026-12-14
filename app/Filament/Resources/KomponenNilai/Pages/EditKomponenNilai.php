<?php

namespace App\Filament\Resources\KomponenNilai\Pages;

use App\Actions\Akademik\UbahKomponenNilai;
use App\Filament\Resources\KomponenNilai\KomponenNilaiResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditKomponenNilai extends EditRecord
{
    protected static string $resource = KomponenNilaiResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $input = ['komponen_nilai_id' => $record->getKey(), ...Arr::except(CreateKomponenNilai::normal($data), ['unit_id'])];

        if (! Aksi::jalankan(app(UbahKomponenNilai::class), $input)->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
