<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\User;
use App\Support\AksesAkun;
use App\Support\Peran;
use App\Support\Telepon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Membuat akun baru dengan peran & unit (SPEC §6.1 Pengguna & Akun). R2.
 *
 * Sandi awal dibuat admin; pemilik akun wajib menggantinya saat pertama masuk.
 * Sandi tidak pernah dikembalikan di hasil maupun dicatat di audit.
 */
final class BuatAkun extends Action
{
    use MenargetkanAkun;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tambah akun';
    }

    public function permission(): string
    {
        return 'akun.create';
    }

    public function prepare(array $input): array
    {
        if (array_key_exists('phone', $input)) {
            $input['phone'] = Telepon::untukValidasi($input['phone']);
        }

        if (isset($input['email']) && is_string($input['email'])) {
            $input['email'] = mb_strtolower(trim($input['email']));
        }

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        foreach (self::peranDariInput($input) as $role) {
            if (! AksesAkun::bolehBeriPeran($actor, $role)) {
                return false;
            }
        }

        return $this->bolehBeriUnit($actor, self::idsDariInput($input, 'units'), wajibAda: true);
    }

    public function rules(array $input): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'regex:'.Telepon::POLA, Rule::unique('users', 'phone')],
            'password' => ['required', 'string', Password::defaults()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'distinct', Rule::exists('roles', 'name')],
            'units' => ['sometimes', 'array'],
            'units.*' => ['integer', 'distinct', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'status' => ['sometimes', Rule::in([User::STATUS_AKTIF, User::STATUS_NONAKTIF])],
            'wajib_ganti_sandi' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $roles = self::peranDariInput($input);
        $units = self::idsDariInput($input, 'units');
        $status = $input['status'] ?? User::STATUS_AKTIF;

        if (in_array(Peran::SUPER_ADMIN, $roles, true) && $status === User::STATUS_AKTIF) {
            $this->pastikanKuotaSuperAdmin();
        }

        $user = User::query()->create([
            'name' => $input['name'],
            'email' => $input['email'],
            'phone' => $input['phone'] ?? null,
            'password' => $input['password'],
            'status' => $status,
            'wajib_ganti_sandi' => (bool) ($input['wajib_ganti_sandi'] ?? true),
        ]);

        $user->syncRoles($roles);
        $user->units()->sync($units);

        sort($units);

        return ActionResult::ok(
            data: ['id' => $user->id, 'email' => $user->email],
            subject: $user,
            before: [],
            after: [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'status' => $user->status,
                'roles' => $roles,
                'units' => $units,
            ],
            message: "Akun {$user->email} dibuat.",
        );
    }
}
