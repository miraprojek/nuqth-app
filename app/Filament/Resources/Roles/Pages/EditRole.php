<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Actions\Akun\UbahIzinPeran;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Support\Aksi;
use App\Support\Peran;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Role $role */
        $role = $this->getRecord();

        $data['label'] = (string) pengaturan("peran.{$role->name}", '');
        $data['izin'] = $role->permissions()
            ->pluck('name')
            ->groupBy(fn (string $izin): string => explode('.', $izin)[0])
            ->map(fn ($izin): array => $izin->values()->all())
            ->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Role $record */
        $input = ['role' => $record->name, 'label' => $data['label'] ?? ''];

        if ($record->name !== Peran::SUPER_ADMIN) {
            $input['permissions'] = RoleResource::izinDariForm($data);
        }

        if (! Aksi::jalankan(app(UbahIzinPeran::class), $input)->isOk()) {
            throw new Halt;
        }

        return $record->refresh();
    }
}
