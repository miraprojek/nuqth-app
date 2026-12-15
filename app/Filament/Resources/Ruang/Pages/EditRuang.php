<?php

namespace App\Filament\Resources\Ruang\Pages;

use App\Actions\Akademik\UbahRuang;
use App\Filament\Resources\Ruang\RuangResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditRuang extends EditRecord
{
    protected static string $resource = RuangResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! Aksi::jalankan(app(UbahRuang::class), ['ruang_id' => $record->getKey(), ...$data])->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
