<?php

namespace App\Actions\Portal;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\User;
use App\Support\Telepon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Pengguna portal memperbarui kontak (email, nomor HP) dan/atau sandinya sendiri. Nomor HP wali ikut
 * disinkronkan ke data wali (dipakai WA & SPMB). Sandi lama wajib untuk perubahan apa pun. R3: hanya
 * manusia (bukan agent); sandi tidak pernah masuk audit.
 *
 * Input: sandi_lama, email?, phone?, password?, password_confirmation?
 */
final class PerbaruiProfilPortal extends Action
{
    use KepemilikanPortal;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Perbarui profil portal';
    }

    public function permission(): string
    {
        return 'portal.profil';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return ! $actor->isSystem() && ! $actor->isAgent() && $actor->userId !== null && parent::authorize($actor, $input);
    }

    public function prepare(array $input): array
    {
        if (array_key_exists('phone', $input)) {
            $input['phone'] = Telepon::untukValidasi($input['phone']);
        }

        return $input;
    }

    public function rules(array $input): array
    {
        return [
            'sandi_lama' => ['required', 'string'],
            'email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:'.Telepon::POLA],
            'password' => ['sometimes', 'nullable', 'string', 'confirmed', Password::defaults()],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $user = User::query()->lockForUpdate()->findOrFail($actor->userId);

        if (! Hash::check((string) $input['sandi_lama'], $user->password)) {
            throw ValidationException::withMessages(['sandi_lama' => 'Sandi saat ini tidak cocok.']);
        }

        $before = [];
        $after = [];

        foreach (['email', 'phone'] as $kolom) {
            if (! array_key_exists($kolom, $input) || blank($input[$kolom]) || $input[$kolom] === $user->{$kolom}) {
                continue;
            }

            if (User::query()->where($kolom, $input[$kolom])->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages([$kolom => ($kolom === 'email' ? 'Email' : 'Nomor HP').' sudah dipakai akun lain.']);
            }

            $before[$kolom] = $user->{$kolom};
            $after[$kolom] = $input[$kolom];
            $user->{$kolom} = $input[$kolom];
        }

        if (filled($input['password'] ?? null)) {
            $user->password = (string) $input['password'];
            $user->wajib_ganti_sandi = false;
            $before['kata_sandi'] = 'lama';
            $after['kata_sandi'] = 'diganti';
        }

        $user->save();

        if (isset($after['phone']) && ($wali = $this->waliPortal($actor)) !== null) {
            $wali->forceFill(['phone' => $after['phone']])->save();
        }

        return ActionResult::ok(
            data: ['id' => $user->id, 'changed' => array_keys($after)],
            subject: $after === [] ? null : $user,
            before: $before,
            after: $after,
            message: $after === [] ? 'Tidak ada perubahan.' : 'Profil diperbarui.',
        );
    }
}
