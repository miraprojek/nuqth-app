<?php

namespace App\Filament\Pages\Auth;

use App\Actions\Akun\UbahProfilSendiri;
use App\Filament\Support\Aksi;
use Filament\Auth\Pages\EditProfile;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use SensitiveParameter;

/**
 * Profil sendiri: nama, email, kata sandi, verifikasi dua langkah (TOTP, SPEC §3, §14), dan Keamanan Akun
 * (Google & sidik jari/wajah, Tahap 12A).
 * Perubahan data lewat Action Akun\UbahProfilSendiri agar tercatat di audit.
 */
class Profil extends EditProfile
{
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
            ...Arr::wrap($this->getMultiFactorAuthenticationContentComponent()),
            View::make('akun.keamanan')->viewData(fn (): array => ['user' => auth()->user()]),
        ]);
    }

    protected function handleRecordUpdate(Model $record, #[SensitiveParameter] array $data): Model
    {
        $result = Aksi::jalankan(app(UbahProfilSendiri::class), Arr::only($data, ['name', 'email', 'password']));

        if (! $result->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
