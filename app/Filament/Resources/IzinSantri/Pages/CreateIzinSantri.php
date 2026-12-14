<?php

namespace App\Filament\Resources\IzinSantri\Pages;

use App\Actions\Absensi\AjukanIzinSantri;
use App\Filament\Resources\IzinSantri\IzinSantriResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateIzinSantri extends CreateRecord
{
    protected static string $resource = IzinSantriResource::class;

    protected static ?string $title = 'Ajukan izin';

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(AjukanIzinSantri::class), $data)->subject ?? throw new Halt;
    }

    protected function getRedirectUrl(): string
    {
        return IzinSantriResource::getUrl();
    }
}
