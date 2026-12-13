<?php

namespace App\Filament\Resources\Jadwal\Pages;

use App\Actions\Akademik\UbahJadwal;
use App\Filament\Resources\Jadwal\JadwalResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditJadwal extends EditRecord
{
    protected static string $resource = JadwalResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! Aksi::jalankan(app(UbahJadwal::class), ['jadwal_id' => $record->getKey(), ...Arr::except($data, ['kelas_id'])])->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
