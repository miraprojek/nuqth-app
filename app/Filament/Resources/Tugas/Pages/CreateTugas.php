<?php

namespace App\Filament\Resources\Tugas\Pages;

use App\Actions\Akademik\Tugas\BuatTugas;
use App\Filament\Resources\Tugas\TugasResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateTugas extends CreateRecord
{
    protected static string $resource = TugasResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatTugas::class), Aksi::polos($data))->subject ?? throw new Halt;
    }

    protected function getRedirectUrl(): string
    {
        return TugasResource::getUrl('index');
    }
}
