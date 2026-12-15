<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;

/**
 * Mencatat kembalinya admin dari sesi "masuk sebagai". R1, hanya untuk manusia.
 */
final class AkhiriMasukSebagai extends Action
{
    use MenargetkanAkun;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kembali dari masuk sebagai';
    }

    public function permission(): string
    {
        return 'akun.login_as';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return ! $actor->isAgent() && ! $actor->isSystem() && parent::authorize($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'user_id' => ['required', 'integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $target = $this->targetAkun($input);

        return ActionResult::ok(
            subject: $target,
            before: ['masuk_sebagai' => $target?->email],
            after: ['masuk_sebagai' => null],
        );
    }
}
