<?php

namespace App\Support;

use App\Agent\Actor;
use App\Agent\ActorContext;
use App\Models\AgentToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cakupan unit sebuah Actor (SPEC §4.2, docs/DECISIONS.md D-015).
 *
 * null  = tidak dibatasi (sistem, Super Admin, pemegang `unit.akses_semua`).
 * array = id unit yang boleh diakses (dari pivot unit_user).
 */
final class AksesUnit
{
    public const IZIN_SEMUA = 'unit.akses_semua';

    /**
     * @return list<int>|null
     */
    public static function ids(Actor $actor): ?array
    {
        $dasar = self::idsDasar($actor);

        // Token agent boleh dibatasi ke sebagian unit penanggung jawabnya (D-125).
        $batasToken = $actor->agentTokenId === null ? null : AgentToken::unitBatas($actor->agentTokenId);

        if ($batasToken === null) {
            return $dasar;
        }

        return $dasar === null ? $batasToken : array_values(array_intersect($dasar, $batasToken));
    }

    /**
     * @return list<int>|null
     */
    private static function idsDasar(Actor $actor): ?array
    {
        if ($actor->isSystem() || $actor->can(self::IZIN_SEMUA)) {
            return null;
        }

        if ($actor->perangkatId !== null) {
            // Perangkat absen: unitnya sendiri; perangkat tanpa unit melayani semua unit.
            $unit = DB::table('perangkat_absen')->where('id', $actor->perangkatId)->value('unit_id');

            return is_numeric($unit) ? [(int) $unit] : null;
        }

        if ($actor->userId === null) {
            return [];
        }

        return self::idsMilik($actor->userId);
    }

    /** Apakah Actor boleh menulis/membaca data milik unit ini. Unit null = data lintas unit. */
    public static function boleh(Actor $actor, ?int $unitId): bool
    {
        $ids = self::ids($actor);

        if ($ids === null) {
            return true;
        }

        return $unitId !== null && in_array($unitId, $ids, true);
    }

    /**
     * Cakupan untuk global scope Eloquent: Actor yang sedang menjalankan Action,
     * atau user web yang login. Tanpa keduanya (console/queue) tidak dibatasi.
     *
     * @return list<int>|null
     */
    public static function idsTerbatasSaatIni(): ?array
    {
        $actor = ActorContext::current();

        if ($actor === null) {
            $user = auth()->user();

            if (! $user instanceof User) {
                return null;
            }

            $actor = Actor::fromUser($user);
        }

        return self::ids($actor);
    }

    /**
     * @return list<int>
     */
    public static function idsMilik(int $userId): array
    {
        return DB::table('unit_user')
            ->where('user_id', $userId)
            ->pluck('unit_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }
}
