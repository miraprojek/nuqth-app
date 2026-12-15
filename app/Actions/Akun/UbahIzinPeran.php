<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Support\Peran;
use App\Support\Settings;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Mengubah label dan izin sebuah peran (SPEC §5). Super Admin selalu memegang semua izin. R3.
 */
final class UbahIzinPeran extends Action
{
    public function __construct(private readonly Settings $settings) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah izin peran';
    }

    public function permission(): string
    {
        return 'peran.update';
    }

    public function rules(array $input): array
    {
        return [
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
            'label' => ['sometimes', 'nullable', 'string', 'max:50'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(Peran::semuaIzin())],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $role = Role::query()->where('name', (string) $input['role'])->where('guard_name', 'web')->firstOrFail();

        $before = [];
        $after = [];

        if (array_key_exists('label', $input)) {
            $lama = (string) $this->settings->get("peran.{$role->name}", '');
            $baru = (string) ($input['label'] ?? '');

            if ($lama !== $baru) {
                $this->settings->set("peran.{$role->name}", $baru);
                $before['label'] = $lama;
                $after['label'] = $baru;
            }
        }

        if (array_key_exists('permissions', $input)) {
            if ($role->name === Peran::SUPER_ADMIN) {
                throw ValidationException::withMessages([
                    'permissions' => 'Izin Super Admin tidak dapat diubah: Super Admin selalu memegang semua izin.',
                ]);
            }

            $lama = $role->permissions()->pluck('name')->sort()->values()->all();
            $baru = array_values(array_map('strval', (array) $input['permissions']));
            sort($baru);

            if ($lama !== $baru) {
                $role->syncPermissions($baru);
                $before['permissions'] = $lama;
                $after['permissions'] = $baru;
            }
        }

        return ActionResult::ok(
            data: ['role' => $role->name, 'changed' => array_keys($after)],
            subject: $after === [] ? null : $role,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
