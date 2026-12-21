<?php

namespace App\Filament\Resources\JadwalCbt\Pages;

use App\Actions\Cbt\SimpanJadwal;
use App\Filament\Resources\JadwalCbt\JadwalCbtResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateJadwalCbt extends CreateRecord
{
    protected static string $resource = JadwalCbtResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(SimpanJadwal::class), Aksi::polos($data))->subject ?? throw new Halt;
    }

    protected function getRedirectUrl(): string
    {
        return JadwalCbtResource::getUrl('kelola', ['record' => $this->getRecord()]);
    }
}
