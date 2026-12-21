<?php

namespace App\Filament\Resources\Silabus\Pages;

use App\Actions\Kurikulum\SimpanSilabus;
use App\Filament\Resources\Silabus\SilabusResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateSilabus extends CreateRecord
{
    protected static string $resource = SilabusResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(SimpanSilabus::class), SilabusResource::untukAction($data))->subject ?? throw new Halt;
    }

    protected function getRedirectUrl(): string
    {
        return SilabusResource::getUrl('index');
    }
}
