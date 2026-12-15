<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Support\AksesAkun;
use App\Support\Peran;
use Illuminate\Validation\Rule;

/**
 * Mengganti peran sebuah akun (SPEC §5). R3.
 *
 * Pemisahan tugas sementara (D-019): tidak bisa mengubah peran diri sendiri; peran istimewa
 * butuh `peran.assign`; Super Admin maks. 2 dan yang terakhir tidak bisa dicabut.
 */
final class UbahPeranAkun extends Action
{
    use MenargetkanAkun;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah peran akun';
    }

    public function permission(): string
    {
        return 'akun.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input) || ! $this->bolehKelolaTarget($actor, $input)) {
            return false;
        }

        $target = $this->targetAkun($input);
        $lama = $target?->getRoleNames()->all() ?? [];
        $baru = self::peranDariInput($input);

        foreach (array_merge(array_diff($baru, $lama), array_diff($lama, $baru)) as $role) {
            if (! AksesAkun::bolehBeriPeran($actor, (string) $role)) {
                return false;
            }
        }

        return true;
    }

    public function rules(array $input): array
    {
        return [
            'user_id' => ['required', 'integer', $this->aturanUserId()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'distinct', Rule::exists('roles', 'name')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $user = $this->targetAkun($input);
        abort_if($user === null, 404);

        $lama = $user->getRoleNames()->sort()->values()->all();
        $baru = collect(self::peranDariInput($input))->sort()->values()->all();

        if ($lama === $baru) {
            return ActionResult::ok(data: ['id' => $user->id], before: [], after: [], warnings: ['Tidak ada perubahan.']);
        }

        $jadiSuperAdmin = in_array(Peran::SUPER_ADMIN, $baru, true);

        if ($jadiSuperAdmin && ! in_array(Peran::SUPER_ADMIN, $lama, true) && $user->isActive()) {
            $this->pastikanKuotaSuperAdmin();
        }

        if (! $jadiSuperAdmin) {
            $this->pastikanBukanSuperAdminTerakhir($user, 'roles');
        }

        $user->syncRoles($baru);

        return ActionResult::ok(
            data: ['id' => $user->id, 'roles' => $baru],
            subject: $user,
            before: ['roles' => $lama],
            after: ['roles' => $baru],
            message: "Peran {$user->email} diperbarui.",
        );
    }
}
