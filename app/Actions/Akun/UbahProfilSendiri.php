<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\ActorContext;
use App\Agent\Risk;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * User mengubah profilnya sendiri (nama, email, sandi). R3: hanya manusia, bukan agent.
 *
 * Sandi boleh dikirim sudah di-hash (form profil Filament meng-hash sebelum menyimpan dan
 * memvalidasi kebijakan sandi di form); sandi mentah divalidasi Password::defaults().
 */
final class UbahProfilSendiri extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah profil sendiri';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return ! $actor->isSystem() && ! $actor->isAgent() && $actor->userId !== null;
    }

    public function rules(array $input): array
    {
        $id = ActorContext::current()?->userId;
        $sandi = $input['password'] ?? null;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($id)],
            'password' => is_string($sandi) && Hash::isHashed($sandi)
                ? ['sometimes', 'string']
                : ['sometimes', 'string', Password::defaults()],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $user = User::query()->findOrFail($actor->userId);

        [$before, $after] = $this->ubahModel($user, Arr::only($input, ['name', 'email']));

        if (filled($input['password'] ?? null)) {
            $user->forceFill(['password' => $input['password'], 'wajib_ganti_sandi' => false])->save();
            $before['kata_sandi'] = 'lama';
            $after['kata_sandi'] = 'diganti';
        }

        return ActionResult::ok(
            data: ['id' => $user->id, 'changed' => array_keys($after)],
            subject: $after === [] ? null : $user,
            before: $before,
            after: $after,
        );
    }
}
