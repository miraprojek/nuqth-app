<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Akun\UbahAkun;
use App\Actions\Akun\UbahPeranAkun;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\Aksi;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $user */
        $user = $this->getRecord();

        $data['roles'] = $user->getRoleNames()->all();
        $data['units'] = $user->units()->pluck('units.id')->map(fn (mixed $id): string => (string) $id)->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        try {
            DB::transaction(function () use ($record, $data): void {
                Aksi::jalankan(app(UbahAkun::class), [
                    'user_id' => $record->id,
                    ...Arr::only($data, ['name', 'email', 'phone']),
                    'units' => array_values(array_map('intval', (array) ($data['units'] ?? []))),
                ]);

                $peran = array_values((array) ($data['roles'] ?? []));
                $lama = $record->getRoleNames()->all();
                sort($peran);
                sort($lama);

                if (array_key_exists('roles', $data) && $peran !== $lama) {
                    $result = Aksi::jalankan(app(UbahPeranAkun::class), ['user_id' => $record->id, 'roles' => $peran]);

                    if (! $result->isOk()) {
                        throw new Halt;
                    }
                }
            });
        } catch (AuthorizationException) {
            Aksi::beritahuGagal('Anda tidak boleh mengubah akun, peran, atau unit ini.');

            throw new Halt;
        }

        return $record->refresh();
    }
}
