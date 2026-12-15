<?php

namespace App\Filament\Resources\JamPelajaran\Pages;

use App\Actions\Akademik\UbahJamPelajaran;
use App\Filament\Resources\JamPelajaran\JamPelajaranResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditJamPelajaran extends EditRecord
{
    protected static string $resource = JamPelajaranResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! Aksi::jalankan(app(UbahJamPelajaran::class), ['jam_pelajaran_id' => $record->getKey(), ...Arr::except($data, ['unit_id', 'profil'])])->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
