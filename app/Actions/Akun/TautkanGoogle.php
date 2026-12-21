<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Tautkan akun Google ke akun sendiri (Keamanan Akun, Tahap 12A, D-133). R2, hanya pemilik akun yang sedang masuk,
 * bukan agent. Satu akun Google hanya untuk satu akun NUQTH. Tidak ada pendaftaran otomatis dari Google.
 *
 * Input: google_id, google_email?
 */
final class TautkanGoogle extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tautkan akun Google';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && ! $actor->isAgent();
    }

    public function rules(array $input): array
    {
        return [
            'google_id' => ['required', 'string', 'max:64'],
            'google_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $user = User::query()->findOrFail($actor->userId);

        if (User::query()->where('google_id', $input['google_id'])->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['google_id' => 'Akun Google ini sudah ditautkan ke akun lain.']);
        }

        $sebelum = ['google_email' => $user->google_email];
        $user->forceFill(['google_id' => $input['google_id'], 'google_email' => $input['google_email'] ?? null])->save();

        return ActionResult::ok(subject: $user, before: $sebelum, after: ['google_email' => $user->google_email], message: 'Akun Google berhasil ditautkan.');
    }
}
