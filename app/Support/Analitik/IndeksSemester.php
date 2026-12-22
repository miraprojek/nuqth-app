<?php

namespace App\Support\Analitik;

use App\Enums\Jenjang;
use App\Enums\ProgramTmi;
use App\Enums\TipeRombel;

/**
 * Indeks semester berjalan (Tahap 12D-1, murni): Formal SMP/MTs kelas 7–9 dan SMA/MA/SMK kelas 10–12 → Sem 1–6;
 * Pondok TMI program Biasa kelas 1–6 → Sem 1–12, program Intensif kelas 1–3 → Sem 1–6.
 */
final class IndeksSemester
{
    /** Semester ke-berapa (1-basis); null bila tingkat di luar rentang jalur. */
    public static function dari(TipeRombel $jalur, ?Jenjang $jenjang, int $tingkat, int $semester, ?ProgramTmi $program = null): ?int
    {
        $awal = self::tingkatAwal($jalur, $jenjang);
        $indeks = ($tingkat - $awal) * 2 + $semester;

        return $indeks >= 1 && $indeks <= self::maks($jalur, $program) ? $indeks : null;
    }

    public static function maks(TipeRombel $jalur, ?ProgramTmi $program = null): int
    {
        return $jalur === TipeRombel::PondokTmi && $program !== ProgramTmi::Intensif ? 12 : 6;
    }

    private static function tingkatAwal(TipeRombel $jalur, ?Jenjang $jenjang): int
    {
        return match (true) {
            $jalur === TipeRombel::PondokTmi => 1,
            in_array($jenjang, [Jenjang::Smp, Jenjang::Mts], true) => 7,
            default => 10,
        };
    }
}
