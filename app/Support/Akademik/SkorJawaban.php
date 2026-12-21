<?php

namespace App\Support\Akademik;

use App\Enums\JenisSoal;
use App\Models\Soal;
use App\Models\SoalOpsi;

/**
 * Penilaian otomatis satu jawaban CBT (D-058). Esai → null (dikoreksi ustadz).
 *
 * - PG: benar penuh / nol.
 * - PG kompleks: maks(0, (benar dipilih − salah dipilih) ÷ jumlah kunci) × bobot; "benar" hanya bila tepat sama.
 * - Isian: cocok dengan salah satu kunci setelah dinormalkan (huruf kecil, spasi, harakat & tatwil Arab, variasi alif).
 * - Menjodohkan: proporsional jumlah pasangan tepat.
 */
final class SkorJawaban
{
    /**
     * @return array{skor: float|null, benar: bool|null}
     */
    public static function nilai(Soal $soal, mixed $jawaban, int $bobot): array
    {
        if ($soal->jenis === JenisSoal::Esai) {
            return ['skor' => null, 'benar' => null];
        }

        if ($jawaban === null || $jawaban === '' || $jawaban === []) {
            return ['skor' => 0.0, 'benar' => false];
        }

        $opsi = $soal->opsi;

        return match ($soal->jenis) {
            JenisSoal::Pg => self::pg($opsi->firstWhere('id', (int) (is_scalar($jawaban) ? $jawaban : 0)), $bobot),
            JenisSoal::PgKompleks => self::kompleks($opsi->where('is_benar', true)->pluck('id')->map(fn ($i): int => (int) $i)->all(), (array) $jawaban, $bobot),
            JenisSoal::Isian => self::isian((array) ($soal->kunci ?? []), is_scalar($jawaban) ? (string) $jawaban : '', $bobot),
            JenisSoal::Menjodohkan => self::jodoh($opsi->pluck('id')->map(fn ($i): int => (int) $i)->all(), (array) $jawaban, $bobot),
            JenisSoal::Bs => ['skor' => null, 'benar' => null], // hanya ada di bank CBT, dinilai SkorCbt
        };
    }

    /** @return array{skor: float, benar: bool} */
    private static function pg(?SoalOpsi $dipilih, int $bobot): array
    {
        $benar = $dipilih->is_benar ?? false;

        return ['skor' => $benar ? (float) $bobot : 0.0, 'benar' => $benar];
    }

    /**
     * @param  list<int>  $kunci
     * @param  array<int|string, mixed>  $pilihan
     * @return array{skor: float, benar: bool}
     */
    private static function kompleks(array $kunci, array $pilihan, int $bobot): array
    {
        $pilihan = array_values(array_unique(array_map('intval', $pilihan)));

        if ($kunci === []) {
            return ['skor' => 0.0, 'benar' => false];
        }

        $tepat = count(array_intersect($pilihan, $kunci));
        $salah = count(array_diff($pilihan, $kunci));
        $benar = $salah === 0 && $tepat === count($kunci);

        return ['skor' => HitungNilai::bulat(max(0, ($tepat - $salah) / count($kunci)) * $bobot), 'benar' => $benar];
    }

    /**
     * @param  array<int|string, mixed>  $kunci
     * @return array{skor: float, benar: bool}
     */
    private static function isian(array $kunci, string $jawaban, int $bobot): array
    {
        $j = self::normal($jawaban);
        $benar = $j !== '' && collect($kunci)->contains(fn (mixed $k): bool => is_scalar($k) && self::normal((string) $k) === $j);

        return ['skor' => $benar ? (float) $bobot : 0.0, 'benar' => $benar];
    }

    /**
     * @param  list<int>  $baris  id opsi (setiap baris = pasangan kiri–kanan yang benar)
     * @param  array<int|string, mixed>  $jawaban  id kiri => id baris yang pasangannya dipilih
     * @return array{skor: float, benar: bool}
     */
    private static function jodoh(array $baris, array $jawaban, int $bobot): array
    {
        if ($baris === []) {
            return ['skor' => 0.0, 'benar' => false];
        }

        $tepat = 0;

        foreach ($baris as $id) {
            if (isset($jawaban[$id]) && (int) $jawaban[$id] === $id) {
                $tepat++;
            }
        }

        return ['skor' => HitungNilai::bulat($tepat / count($baris) * $bobot), 'benar' => $tepat === count($baris)];
    }

    /** Normalisasi jawaban isian: huruf kecil, spasi tunggal, tanpa harakat/tatwil, alif disamakan. */
    public static function normal(string $teks): string
    {
        $teks = mb_strtolower(trim($teks));
        $teks = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $teks);
        $teks = strtr($teks, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا']);
        $teks = (string) preg_replace('/[.,;:!?،؛؟"\']+$/u', '', $teks);

        return trim((string) preg_replace('/\s+/u', ' ', $teks));
    }
}
