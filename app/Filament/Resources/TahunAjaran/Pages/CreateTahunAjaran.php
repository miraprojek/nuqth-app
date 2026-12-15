<?php

namespace App\Filament\Resources\TahunAjaran\Pages;

use App\Actions\Akademik\BuatTahunAjaran;
use App\Filament\Resources\TahunAjaran\TahunAjaranResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateTahunAjaran extends CreateRecord
{
    protected static string $resource = TahunAjaranResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatTahunAjaran::class), $data)->subject ?? throw new Halt;
    }
}
