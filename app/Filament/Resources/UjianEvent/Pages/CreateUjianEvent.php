<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Ujian\SimpanEvent;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateUjianEvent extends CreateRecord
{
    protected static string $resource = UjianEventResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(SimpanEvent::class), Aksi::polos($data))->subject ?? throw new Halt;
    }

    protected function getRedirectUrl(): string
    {
        return UjianEventResource::getUrl('kelola', ['record' => $this->getRecord()]);
    }
}
