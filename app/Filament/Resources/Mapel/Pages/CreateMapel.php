<?php

namespace App\Filament\Resources\Mapel\Pages;

use App\Actions\Akademik\BuatMapel;
use App\Filament\Resources\Mapel\MapelResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateMapel extends CreateRecord
{
    protected static string $resource = MapelResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatMapel::class), $data)->subject ?? throw new Halt;
    }
}
