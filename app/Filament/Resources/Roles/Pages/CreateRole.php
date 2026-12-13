<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Actions\Akun\BuatPeran;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $result = Aksi::jalankan(app(BuatPeran::class), [
            'name' => $data['name'] ?? null,
            'label' => $data['label'] ?? null,
            'permissions' => RoleResource::izinDariForm($data),
        ]);

        return $result->subject ?? throw new Halt;
    }
}
