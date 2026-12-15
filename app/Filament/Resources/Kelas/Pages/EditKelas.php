<?php

namespace App\Filament\Resources\Kelas\Pages;

use App\Actions\Akademik\UbahKelas;
use App\Filament\Resources\Kelas\KelasResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditKelas extends EditRecord
{
    protected static string $resource = KelasResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! Aksi::jalankan(app(UbahKelas::class), ['kelas_id' => $record->getKey(), ...Arr::except($data, ['unit_id', 'tahun_ajaran_id'])])->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
