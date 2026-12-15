<?php

namespace App\Filament\Resources\Soal\Pages;

use App\Actions\Akademik\Ujian\UbahSoal;
use App\Filament\Resources\Soal\SoalResource;
use App\Filament\Support\Aksi;
use App\Models\Soal;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditSoal extends EditRecord
{
    protected static string $resource = SoalResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Soal $soal */
        $soal = $this->getRecord();
        $data['opsi'] = $soal->opsi()->orderBy('urutan')->get()->map(fn ($o): array => ['teks' => $o->teks, 'pasangan' => $o->pasangan, 'is_benar' => $o->is_benar])->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $input = ['soal_id' => $record->getKey(), 'jenis' => $record->getAttribute('jenis')->value, ...CreateSoal::normal($data)];

        if (! Aksi::jalankan(app(UbahSoal::class), $input)->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
