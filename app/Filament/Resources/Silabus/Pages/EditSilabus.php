<?php

namespace App\Filament\Resources\Silabus\Pages;

use App\Actions\Kurikulum\SimpanSilabus;
use App\Filament\Resources\Silabus\SilabusResource;
use App\Filament\Support\Aksi;
use App\Models\Silabus;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditSilabus extends EditRecord
{
    protected static string $resource = SilabusResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Silabus $silabus */
        $silabus = $this->getRecord();

        foreach ([0, 1, 2] as $kunci) {
            $data["butir_{$kunci}"] = $silabus->butir->filter(fn ($b): bool => ($b->semester ?? 0) === $kunci)
                ->map(fn ($b): array => ['id' => $b->id, 'cabang_ilmu' => $b->cabang_ilmu, 'materi' => $b->materi])->values()->all();
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Silabus $record */
        $kunci = ['mapel_id' => $record->mapel_id, 'tahun_ajaran' => $record->tahun_ajaran, 'jalur' => $record->jalur->value, 'tingkat' => $record->tingkat];
        Aksi::jalankan(app(SimpanSilabus::class), [...SilabusResource::untukAction($data), ...$kunci]);

        return $record->refresh();
    }

    protected function getRedirectUrl(): string
    {
        return SilabusResource::getUrl('index');
    }
}
