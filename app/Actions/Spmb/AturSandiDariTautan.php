<?php

namespace App\Actions\Spmb;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\TautanSandi;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Pemilik akun portal mengatur sandinya lewat tautan sekali pakai (dari daftar ulang SPMB). Token hanya dicocokkan
 * dengan hash-nya; sandi & token tidak pernah masuk hasil atau audit. R1.
 *
 * Input: token, password, password_confirmation.
 */
final class AturSandiDariTautan extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur sandi dari tautan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return true; // dibuktikan oleh token
    }

    public function rules(array $input): array
    {
        return [
            'token' => ['required', 'string', 'size:48'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tautan = TautanSandi::cari((string) $input['token']);
        if ($tautan === null) {
            throw ValidationException::withMessages(['token' => 'Tautan tidak berlaku atau sudah dipakai. Minta tautan baru ke panitia.']);
        }

        $user = $tautan->user;
        $user->forceFill(['password' => $input['password'], 'wajib_ganti_sandi' => false])->save();
        $tautan->update(['dipakai_pada' => now()]);

        return ActionResult::ok(data: ['email' => $user->email], subject: $user, before: [], after: ['sandi_diatur' => true, 'tujuan' => $tautan->tujuan],
            message: 'Sandi berhasil diatur. Silakan masuk ke portal.');
    }
}
