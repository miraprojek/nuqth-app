<?php

namespace App\Filament\Resources\RencanaAjar\Pages;

use App\Actions\Kurikulum\SimpanRencanaAjar;
use App\Filament\Resources\RencanaAjar\RencanaAjarResource;
use App\Filament\Support\Aksi;
use App\Models\RencanaAjar;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditRencanaAjar extends EditRecord
{
    protected static string $resource = RencanaAjarResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var RencanaAjar $rencana */
        $rencana = $this->getRecord();

        return [...$data, 'butir_ids' => $rencana->butir->modelKeys()];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var RencanaAjar $record */
        Aksi::jalankan(app(SimpanRencanaAjar::class), [...Aksi::polos($data), 'rencana_ajar_id' => $record->id, 'butir_ids' => $data['butir_ids'] ?? [], 'isi' => $data['isi'] ?? []]);

        return $record->refresh();
    }

    protected function getRedirectUrl(): string
    {
        return RencanaAjarResource::getUrl('index');
    }
}
