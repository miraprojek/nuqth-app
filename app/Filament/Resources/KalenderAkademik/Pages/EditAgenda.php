<?php

namespace App\Filament\Resources\KalenderAkademik\Pages;

use App\Actions\Akademik\UbahAgendaKalender;
use App\Filament\Resources\KalenderAkademik\KalenderAkademikResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditAgenda extends EditRecord
{
    protected static string $resource = KalenderAkademikResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $result = Aksi::jalankan(app(UbahAgendaKalender::class), ['agenda_id' => $record->getKey(), ...$data]);

        if (! $result->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
