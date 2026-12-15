<?php

namespace App\Filament\Resources\JadwalPiket\Pages;

use App\Actions\Absensi\BuatJadwalPiket;
use App\Filament\Resources\JadwalPiket\JadwalPiketResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateJadwalPiket extends CreateRecord
{
    protected static string $resource = JadwalPiketResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatJadwalPiket::class), $data)->subject ?? throw new Halt;
    }

    protected function getRedirectUrl(): string
    {
        return JadwalPiketResource::getUrl();
    }
}
