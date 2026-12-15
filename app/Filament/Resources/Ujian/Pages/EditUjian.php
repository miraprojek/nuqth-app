<?php

namespace App\Filament\Resources\Ujian\Pages;

use App\Actions\Akademik\Ujian\UbahUjian;
use App\Filament\Resources\Ujian\UjianResource;
use App\Filament\Support\Aksi;
use App\Models\Ujian;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditUjian extends EditRecord
{
    protected static string $resource = UjianResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Ujian $ujian */
        $ujian = $this->getRecord();
        $data['kelas_ids'] = $ujian->kelas()->pluck('kelas_id')->map(fn (mixed $v): int => (int) $v)->all();
        $data['soal'] = $ujian->butir()->orderBy('urutan')->get(['soal_id', 'bobot'])->map(fn ($b): array => ['soal_id' => $b->soal_id, 'bobot' => $b->bobot])->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! Aksi::jalankan(app(UbahUjian::class), ['ujian_id' => $record->getKey(), ...CreateUjian::normal($data)])->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }

    protected function getRedirectUrl(): string
    {
        return UjianResource::getUrl('index');
    }
}
