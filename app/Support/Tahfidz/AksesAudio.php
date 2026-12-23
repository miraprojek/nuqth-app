<?php

namespace App\Support\Tahfidz;

use App\Agent\Actor;
use App\Models\SetoranHafalan;
use App\Models\User;
use App\Support\AksesUnit;
use App\Support\Pembinaan\AksesPembinaan;
use App\Support\Peran;
use Illuminate\Support\Facades\DB;

/**
 * Hak atas rekaman setoran (D-202). Merekam: staf ber-`tahfidz.rekam` untuk setoran yang ia uji, halaqah binaan, atau kamar binaan.
 * Akun tanpa peran panel (santri, wali, alumni) dan AI agent ditolak walau izinnya diberikan. Portal hanya memutar, lewat `KonteksPortal`.
 */
final class AksesAudio
{
    public static function bolehRekam(Actor $actor, SetoranHafalan $s): bool
    {
        return $actor->isSystem() || self::bisaDirekam($actor, [$s]) !== [];
    }

    /**
     * Setoran yang boleh direkam Actor, untuk daftar (tanpa kueri per baris).
     *
     * @param  iterable<SetoranHafalan>  $setoran
     * @return list<int>
     */
    public static function bisaDirekam(Actor $actor, iterable $setoran): array
    {
        if (! self::staf($actor) || ! $actor->can('tahfidz.rekam')) {
            return [];
        }

        $unit = AksesUnit::ids($actor);
        $halaqah = AksesPembinaan::santriHalaqah($actor);
        $kamar = AksesPembinaan::kamar($actor);
        $penghuni = $kamar === null ? null : DB::table('kamar_penghuni')->whereIn('kamar_id', $kamar)->whereNull('selesai')->pluck('santri_id')->map(fn (mixed $id): int => (int) $id)->all();
        $ids = [];

        foreach ($setoran as $s) {
            $binaan = $s->penguji_id === $actor->userId || $halaqah === null || $penghuni === null || in_array($s->santri_id, [...$halaqah, ...$penghuni], true);

            if ($binaan && ($unit === null || in_array($s->unit_id, $unit, true))) {
                $ids[] = $s->id;
            }
        }

        return $ids;
    }

    /** Pemutaran di panel; di Portal kepemilikan diperiksa `KonteksPortal::milik()`. */
    public static function bolehDengar(Actor $actor, SetoranHafalan $s): bool
    {
        return self::staf($actor) && $actor->can('tahfidz.view') && AksesUnit::boleh($actor, $s->unit_id)
            && (AksesPembinaan::santri($actor, $s->santri_id) || self::bolehRekam($actor, $s));
    }

    private static function staf(Actor $actor): bool
    {
        return ! $actor->isAgent() && $actor->userId !== null
            && (User::query()->find($actor->userId)?->getRoleNames()->contains(fn (string $peran): bool => Peran::bolehPanel($peran)) ?? false);
    }
}
