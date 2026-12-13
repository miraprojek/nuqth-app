<?php

namespace App\Filament\Resources\Santri\Pages;

use App\Actions\Santri\UbahSantri;
use App\Filament\Resources\Santri\SantriResource;
use App\Filament\Support\Aksi;
use App\Models\Santri;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditSantri extends EditRecord
{
    protected static string $resource = SantriResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    /** Kolom rahasia tersembunyi dari toArray(); diisi manual hanya untuk pemegang izin. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Santri $santri */
        $santri = $this->getRecord();

        if (SantriResource::bolehRahasia()) {
            $data['nik'] = $santri->nik;
            $data['catatan_kesehatan_terbatas'] = $santri->catatan_kesehatan_terbatas;
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $hasil = Aksi::jalankan(app(UbahSantri::class), [
            'santri_id' => $record->getKey(),
            ...Arr::except($data, ['unit_id', 'kelas_id']),
        ]);

        if (! $hasil->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }

    protected function getRedirectUrl(): string
    {
        return SantriResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
