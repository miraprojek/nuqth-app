<?php

namespace App\Filament\Resources\JadwalCbt\Pages;

use App\Actions\Cbt\SimpanJadwal;
use App\Enums\StatusUjian;
use App\Filament\Resources\JadwalCbt\JadwalCbtResource;
use App\Filament\Support\Aksi;
use App\Models\Ujian;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditJadwalCbt extends EditRecord
{
    protected static string $resource = JadwalCbtResource::class;

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();
        /** @var Ujian $u */
        $u = $this->getRecord();
        abort_unless($u->status === StatusUjian::Draft, 404);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Ujian $u */
        $u = $this->getRecord();

        return [...$data, 'kelas_ids' => $u->kelas()->pluck('kelas_id')->all(), 'sesi' => $u->sesi_json ?? []];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Ujian $record */
        Aksi::jalankan(app(SimpanJadwal::class), [...Aksi::polos($data), 'ujian_id' => $record->id]);

        return $record->refresh();
    }

    protected function getRedirectUrl(): string
    {
        return JadwalCbtResource::getUrl('kelola', ['record' => $this->getRecord()]);
    }
}
