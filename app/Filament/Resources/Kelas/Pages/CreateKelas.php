<?php

namespace App\Filament\Resources\Kelas\Pages;

use App\Actions\Akademik\BuatKelas;
use App\Filament\Resources\Kelas\KelasResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateKelas extends CreateRecord
{
    protected static string $resource = KelasResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatKelas::class), $data)->subject ?? throw new Halt;
    }
}
