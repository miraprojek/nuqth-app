<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat & memeriksa "masuk sebagai" pengguna lain (SPEC §6.1: hanya Super Admin, tercatat). R3.
 *
 * Pergantian sesinya dilakukan lapisan web (App\Support\PengalihSesi) setelah Action ini berhasil.
 */
final class MasukSebagai extends Action
{
    use MenargetkanAkun;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Masuk sebagai pengguna lain';
    }

    public function permission(): string
    {
        return 'akun.login_as';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return ! $actor->isSystem()
            && parent::authorize($actor, $input)
            && $this->bolehKelolaTarget($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'user_id' => ['required', 'integer', $this->aturanUserId()],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $target = $this->targetAkun($input);
        abort_if($target === null, 404);

        if ($target->isSuperAdmin()) {
            throw ValidationException::withMessages(['user_id' => 'Tidak dapat masuk sebagai Super Admin.']);
        }

        if (! $target->isActive()) {
            throw ValidationException::withMessages(['user_id' => 'Akun ini nonaktif.']);
        }

        if (! $target->canAccessPanel(Filament::getPanel('admin'))) {
            throw ValidationException::withMessages(['user_id' => 'Akun ini tidak memakai panel admin.']);
        }

        return ActionResult::ok(
            data: ['id' => $target->id],
            subject: $target,
            before: [],
            after: ['masuk_sebagai' => $target->email],
            message: "Anda sekarang masuk sebagai {$target->name}.",
        );
    }
}
