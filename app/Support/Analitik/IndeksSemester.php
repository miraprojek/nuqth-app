<?php

namespace App\Support\Analitik;

use App\Enums\Jenjang;
use App\Enums\ProgramTmi;
use App\Enums\TipeRombel;

/**
 * Indeks semester berjalan (Tahap 12D-1, murni): Formal SMP/MTs kelas 7–9 dan SMA/MA/SMK kelas 10–12 → Sem 1–6;
 * Pondok TMI program Biasa kelas 1–6 → Sem 1–12, program Intensif 1/3/6 Int → Sem 1–6 (D-179).
 */
final class IndeksSemester
{
    /** Semester ke-berapa (1-basis); null bila tingkat di luar rentang jalur. */
    public static function dari(TipeRombel $jalur, ?Jenjang $jenjang, int $tingkat, int $semester, ?ProgramTmi $program = null): ?int
    {
        // Rombel Intensif bertingkat 1, 3, 6: yang dihitung urutan tahunnya, bukan angka tingkatnya.
        $tahun = $jalur === TipeRombel::PondokTmi
            ? array_search($tingkat, ($program ?? ProgramTmi::Biasa)->tingkat(), true)
            : $tingkat - self::tingkatAwal($jenjang);

        if ($tahun === false) {
            return null;
        }

        $indeks = $tahun * 2 + $semester;

        return $indeks >= 1 && $indeks <= self::maks($jalur, $program) ? $indeks : null;
    }

    public static function maks(TipeRombel $jalur, ?ProgramTmi $program = null): int
    {
        return $jalur === TipeRombel::PondokTmi && $program !== ProgramTmi::Intensif ? 12 : 6;
    }

    private static function tingkatAwal(?Jenjang $jenjang): int
    {
        return in_array($jenjang, [Jenjang::Smp, Jenjang::Mts], true) ? 7 : 10;
    }
}
