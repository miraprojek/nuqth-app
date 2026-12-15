<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Support\Telepon;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Mengubah data akun (nama, email, HP) dan unit yang ditugaskan. R2.
 * Peran, status, dan sandi diubah lewat Action tersendiri (R3).
 */
final class UbahAkun extends Action
{
    use MenargetkanAkun, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah data akun';
    }

    public function permission(): string
    {
        return 'akun.update';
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
        if (! parent::authorize($actor, $input) || ! $this->bolehKelolaTarget($actor, $input, bukanDiriSendiri: false)) {
            return false;
        }

        return ! array_key_exists('units', $input)
            || $this->bolehBeriUnit($actor, self::idsDariInput($input, 'units'), wajibAda: false);
    }

    public function rules(array $input): array
    {
        $id = is_numeric($input['user_id'] ?? null) ? (int) $input['user_id'] : null;

        return [
            'user_id' => ['required', 'integer', $this->aturanUserId()],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($id)],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:'.Telepon::POLA, Rule::unique('users', 'phone')->ignore($id)],
            'units' => ['sometimes', 'array'],
            'units.*' => ['integer', 'distinct', Rule::exists('units', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $user = $this->targetAkun($input);
        abort_if($user === null, 404);

        [$before, $after] = $this->ubahModel($user, Arr::only($input, ['name', 'email', 'phone']));

        if (array_key_exists('units', $input)) {
            $lama = $user->units()->withoutGlobalScope('unit')->pluck('units.id')->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();
            $baru = $this->gabungUnit($actor, self::idsDariInput($input, 'units'), $lama);

            if ($baru !== $lama) {
                $user->units()->sync($baru);
                $before['units'] = $lama;
                $after['units'] = $baru;
            }
        }

        return ActionResult::ok(
            data: ['id' => $user->id, 'changed' => array_keys($after)],
            subject: $after === [] ? null : $user,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
