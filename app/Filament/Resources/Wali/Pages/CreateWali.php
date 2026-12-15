<?php

namespace App\Filament\Resources\Wali\Pages;

use App\Actions\Santri\BuatWali;
use App\Filament\Resources\Wali\WaliResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateWali extends CreateRecord
{
    protected static string $resource = WaliResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatWali::class), array_filter($data, fn (mixed $v, string $k): bool => $k !== 'nik' || filled($v), ARRAY_FILTER_USE_BOTH))->subject ?? throw new Halt;
    }
}
