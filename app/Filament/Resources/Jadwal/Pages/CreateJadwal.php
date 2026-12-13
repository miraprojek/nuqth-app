<?php

namespace App\Filament\Resources\Jadwal\Pages;

use App\Actions\Akademik\BuatJadwal;
use App\Filament\Resources\Jadwal\JadwalResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateJadwal extends CreateRecord
{
    protected static string $resource = JadwalResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatJadwal::class), $data)->subject ?? throw new Halt;
    }
}
