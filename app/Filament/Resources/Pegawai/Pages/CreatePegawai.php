<?php

namespace App\Filament\Resources\Pegawai\Pages;

use App\Actions\Kepegawaian\BuatPegawai;
use App\Filament\Resources\Pegawai\PegawaiResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreatePegawai extends CreateRecord
{
    protected static string $resource = PegawaiResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatPegawai::class), EditPegawai::rapikanRahasia($data))->subject ?? throw new Halt;
    }
}
