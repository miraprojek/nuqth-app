<?php

namespace App\Filament\Resources\TahunAjaran\Pages;

use App\Actions\Akademik\UbahTahunAjaran;
use App\Filament\Resources\TahunAjaran\TahunAjaranResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditTahunAjaran extends EditRecord
{
    protected static string $resource = TahunAjaranResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $result = Aksi::jalankan(app(UbahTahunAjaran::class), [
            'tahun_ajaran_id' => $record->getKey(),
            ...Arr::only($data, ['nama', 'mulai', 'selesai']),
        ]);

        if (! $result->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
