<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Ujian\SimpanEvent;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Models\UjianEvent;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUjianEvent extends EditRecord
{
    protected static string $resource = UjianEventResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var UjianEvent $event */
        $event = $this->getRecord();

        return [...$data, 'kelas_ids' => $event->kelas()->pluck('kelas.id')->all()];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var UjianEvent $record */
        Aksi::jalankan(app(SimpanEvent::class), [...Aksi::polos($data), 'ujian_event_id' => $record->id]);

        return $record->refresh();
    }

    protected function getRedirectUrl(): string
    {
        return UjianEventResource::getUrl('kelola', ['record' => $this->getRecord()]);
    }
}
