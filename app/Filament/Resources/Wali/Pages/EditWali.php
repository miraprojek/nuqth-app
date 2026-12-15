<?php

namespace App\Filament\Resources\Wali\Pages;

use App\Actions\Santri\UbahWali;
use App\Filament\Resources\Wali\WaliResource;
use App\Filament\Support\Aksi;
use App\Models\Wali;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditWali extends EditRecord
{
    protected static string $resource = WaliResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Wali $wali */
        $wali = $this->getRecord();

        if (WaliResource::bolehRahasia()) {
            $data['nik'] = $wali->nik;
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! Aksi::jalankan(app(UbahWali::class), ['wali_id' => $record->getKey(), ...$data])->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
