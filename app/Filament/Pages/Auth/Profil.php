<?php

namespace App\Filament\Pages\Auth;

use App\Actions\Akun\UbahProfilSendiri;
use App\Filament\Support\Aksi;
use Filament\Auth\Pages\EditProfile;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use SensitiveParameter;

/**
 * Profil sendiri: nama, email, kata sandi, dan verifikasi dua langkah (TOTP, SPEC §3, §14).
 * Perubahan data lewat Action Akun\UbahProfilSendiri agar tercatat di audit.
 */
class Profil extends EditProfile
{
    protected function handleRecordUpdate(Model $record, #[SensitiveParameter] array $data): Model
    {
        $result = Aksi::jalankan(app(UbahProfilSendiri::class), Arr::only($data, ['name', 'email', 'password']));

        if (! $result->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
