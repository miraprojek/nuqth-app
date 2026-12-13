<?php

namespace App\Filament\Resources\JamPelajaran\Pages;

use App\Actions\Akademik\BuatJamPelajaran;
use App\Filament\Resources\JamPelajaran\JamPelajaranResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateJamPelajaran extends CreateRecord
{
    protected static string $resource = JamPelajaranResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatJamPelajaran::class), $data)->subject ?? throw new Halt;
    }
}
