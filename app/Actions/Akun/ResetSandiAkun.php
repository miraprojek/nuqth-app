<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Admin menetapkan sandi sementara; pemilik akun wajib menggantinya saat masuk berikutnya.
 * Semua sesi akun itu diakhiri. Sandi tidak pernah dikembalikan atau dicatat. R3.
 */
final class ResetSandiAkun extends Action
{
    use MenargetkanAkun;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Reset kata sandi akun';
    }

    public function permission(): string
    {
        return 'akun.reset_sandi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehKelolaTarget($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'user_id' => ['required', 'integer', $this->aturanUserId()],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $user = $this->targetAkun($input);
        abort_if($user === null, 404);

        $user->forceFill([
            'password' => $input['password'],
            'wajib_ganti_sandi' => true,
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('sessions')->where('user_id', $user->id)->delete();

        return ActionResult::ok(
            data: ['id' => $user->id],
            subject: $user,
            before: [],
            after: ['reset' => true, 'sesi_diakhiri' => true],
            message: "Kata sandi {$user->email} direset. Pemilik akun wajib menggantinya saat masuk.",
        );
    }
}
