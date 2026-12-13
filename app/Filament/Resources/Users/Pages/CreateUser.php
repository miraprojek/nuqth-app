<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Akun\BuatAkun;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            $result = Aksi::jalankan(app(BuatAkun::class), [
                ...$data,
                'units' => array_values(array_map('intval', (array) ($data['units'] ?? []))),
            ]);
        } catch (AuthorizationException $e) {
            Aksi::beritahuGagal('Anda tidak boleh memberikan peran atau unit yang dipilih.');

            throw new Halt;
        }

        return $result->subject ?? throw new Halt;
    }
}
