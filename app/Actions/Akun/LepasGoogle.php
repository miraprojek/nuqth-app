<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\User;

/** Lepas tautan Google dari akun sendiri (Tahap 12A). R2, pemilik akun saja. */
final class LepasGoogle extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Lepas tautan akun Google';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && ! $actor->isAgent();
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $user = User::query()->findOrFail($actor->userId);

        if ($user->google_id === null) {
            return ActionResult::ok(message: 'Akun Google memang belum ditautkan.');
        }

        $sebelum = ['google_email' => $user->google_email];
        $user->forceFill(['google_id' => null, 'google_email' => null])->save();

        return ActionResult::ok(subject: $user, before: $sebelum, after: ['google_email' => null], message: 'Tautan akun Google dilepas.');
    }
}
