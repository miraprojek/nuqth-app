<?php

namespace App\Filament\Resources\RencanaAjar\Pages;

use App\Actions\Kurikulum\SimpanRencanaAjar;
use App\Filament\Resources\RencanaAjar\RencanaAjarResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateRencanaAjar extends CreateRecord
{
    protected static string $resource = RencanaAjarResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(SimpanRencanaAjar::class), [...Aksi::polos($data), 'butir_ids' => $data['butir_ids'] ?? [], 'isi' => $data['isi'] ?? []])->subject ?? throw new Halt;
    }

    protected function getRedirectUrl(): string
    {
        return RencanaAjarResource::getUrl('index');
    }
}
