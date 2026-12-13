<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Mengaktifkan/menonaktifkan akun. Akun nonaktif tidak bisa masuk dan sesinya diakhiri. R3.
 */
final class UbahStatusAkun extends Action
{
    use MenargetkanAkun;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah status akun';
    }

    public function permission(): string
    {
        return 'akun.status';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehKelolaTarget($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'user_id' => ['required', 'integer', $this->aturanUserId()],
            'status' => ['required', Rule::in([User::STATUS_AKTIF, User::STATUS_NONAKTIF])],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $user = $this->targetAkun($input);
        abort_if($user === null, 404);

        $lama = $user->status;
        $baru = (string) $input['status'];

        if ($lama === $baru) {
            return ActionResult::ok(data: ['id' => $user->id], before: [], after: [], warnings: ['Tidak ada perubahan.']);
        }

        if ($baru === User::STATUS_NONAKTIF) {
            $this->pastikanBukanSuperAdminTerakhir($user, 'status');
        } elseif ($user->isSuperAdmin()) {
            $this->pastikanKuotaSuperAdmin($user->id);
        }

        $user->update(['status' => $baru]);

        if ($baru === User::STATUS_NONAKTIF) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        return ActionResult::ok(
            data: ['id' => $user->id, 'status' => $baru],
            subject: $user,
            before: ['status' => $lama],
            after: ['status' => $baru],
            message: $baru === User::STATUS_AKTIF ? "Akun {$user->email} diaktifkan." : "Akun {$user->email} dinonaktifkan.",
        );
    }
}
