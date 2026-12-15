<?php

namespace App\Filament\Resources\Units\Pages;

use App\Actions\Organisasi\BuatUnit;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateUnit extends CreateRecord
{
    protected static string $resource = UnitResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $result = Aksi::jalankan(app(BuatUnit::class), $data);

        return $result->subject ?? throw new Halt;
    }
}
