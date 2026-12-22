<?php

namespace App\Actions\Alumni;

use App\Agent\Actor;
use App\Models\Alumni;
use App\Support\AksesUnit;

/** Otorisasi data satu alumni (D-185): petugas di unit alumni itu, atau alumni pemilik akunnya sendiri. */
trait MilikAlumni
{
    protected function alumniUnit(Actor $actor, ?int $alumniId): bool
    {
        $a = Alumni::query()->find($alumniId);

        return $a === null || AksesUnit::boleh($actor, $a->unit_id);
    }

    protected function alumniSendiri(Actor $actor, ?int $alumniId): bool
    {
        return $actor->userId !== null && $alumniId !== null && Alumni::query()->whereKey($alumniId)->where('user_id', $actor->userId)->exists();
    }
}
