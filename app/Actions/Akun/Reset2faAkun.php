<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;

/**
 * Mematikan verifikasi dua langkah sebuah akun (mis. HP hilang). Pemilik akun
 * yang perannya wajib 2FA akan diminta memasang ulang saat masuk. R3.
 */
final class Reset2faAkun extends Action
{
    use MenargetkanAkun;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Reset verifikasi dua langkah';
    }

    public function permission(): string
    {
        return 'akun.reset_2fa';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehKelolaTarget($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'user_id' => ['required', 'integer', $this->aturanUserId()],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $user = $this->targetAkun($input);
        abort_if($user === null, 404);

        if (! $user->hasAppAuthentication()) {
            return ActionResult::ok(data: ['id' => $user->id], before: [], after: [], warnings: ['Akun ini belum memakai verifikasi dua langkah.']);
        }

        $user->forceFill([
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
        ])->save();

        return ActionResult::ok(
            data: ['id' => $user->id],
            subject: $user,
            before: ['dua_langkah' => true],
            after: ['dua_langkah' => false],
            message: "Verifikasi dua langkah {$user->email} direset.",
        );
    }
}
