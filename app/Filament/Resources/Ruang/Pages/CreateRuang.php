<?php

namespace App\Filament\Resources\Ruang\Pages;

use App\Actions\Akademik\BuatRuang;
use App\Filament\Resources\Ruang\RuangResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateRuang extends CreateRecord
{
    protected static string $resource = RuangResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatRuang::class), $data)->subject ?? throw new Halt;
    }
}
