<?php

namespace App\Support\Cbt;

use App\Enums\JenisSoal;
use App\Enums\ModeSkor;
use App\Models\Soal;

/** Rumus skor & pembersihan jawaban CBT (docs/referensi/cbt-an-naba.md §5.3, §8). Jawaban memakai kunci opsi asli. */
final class SkorCbt
{
    public const MAKS_ESAI = 5000;

    /** Angka skor/nilai untuk layar: koma desimal, tanpa nol di belakang; kosong = tanda pisah. */
    public static function tampil(float|string|null $nilai): string
    {
        return $nilai === null ? '—' : rtrim(rtrim(number_format((float) $nilai, 2, ',', '.'), '0'), ',');
    }

    /** Skor butir (0 – bobot, 2 desimal); null = esai menunggu guru. */
    public static function skor(JenisSoal $jenis, mixed $kunci, mixed $jawaban, ModeSkor $mode, float $bobot): ?float
    {
        $pecahan = self::pecahan($jenis, $kunci, $jawaban);

        if ($pecahan === null) {
            return null;
        }

        return round($bobot * ($mode === ModeSkor::Mutlak && $pecahan < 1 ? 0 : $pecahan), 2);
    }

    /** Bagian benar 0–1 menurut rumus parsial; null untuk esai. */
    private static function pecahan(JenisSoal $jenis, mixed $kunci, mixed $jawaban): ?float
    {
        if ($jenis === JenisSoal::Esai) {
            return null;
        }

        if (! self::terjawab($jenis, $jawaban)) {
            return 0.0;
        }

        if ($jenis === JenisSoal::Pg) {
            return $jawaban === $kunci ? 1.0 : 0.0;
        }

        $kunci = (array) $kunci;
        $jawaban = (array) $jawaban;

        if ($jenis === JenisSoal::PgKompleks) {
            $benar = count(array_intersect($jawaban, $kunci));

            return max(0, ($benar - (count($jawaban) - $benar)) / count($kunci));
        }

        $benar = count(array_filter($kunci, fn (mixed $v, int|string $k): bool => ($jawaban[$k] ?? null) === $v, ARRAY_FILTER_USE_BOTH));

        return $benar / count($kunci);
    }

    public static function terjawab(JenisSoal $jenis, mixed $jawaban): bool
    {
        return $jenis === JenisSoal::Esai || $jenis === JenisSoal::Pg
            ? is_string($jawaban) && trim($jawaban) !== ''
            : is_array($jawaban) && $jawaban !== [];
    }

    /** Hanya nilai yang sah untuk soal ini yang disimpan; selebihnya dibuang (masukan dari browser tidak dipercaya). */
    public static function bersih(Soal $soal, mixed $jawaban): mixed
    {
        $opsi = (array) $soal->opsi_json;

        switch ($soal->jenis) {
            case JenisSoal::Pg:
                return is_string($jawaban) && in_array($jawaban, array_column($opsi, 'k'), true) ? $jawaban : null;
            case JenisSoal::PgKompleks:
                $pilih = array_values(array_intersect(array_column($opsi, 'k'), array_filter((array) $jawaban, is_string(...))));

                return $pilih === [] ? null : $pilih;
            case JenisSoal::Bs:
                return self::pasangan($jawaban, array_column($opsi, 'k'), ['B', 'S']);
            case JenisSoal::Menjodohkan:
                return self::pasangan($jawaban, array_column($opsi['kiri'] ?? [], 'k'), array_column($opsi['kanan'] ?? [], 'k'));
            default:
                $teks = is_string($jawaban) ? mb_substr(str_replace("\0", '', $jawaban), 0, self::MAKS_ESAI) : '';

                return trim($teks) === '' ? null : $teks;
        }
    }

    /**
     * @param  list<string>  $kiri
     * @param  list<string>  $sah
     * @return array<int|string, string>|null
     */
    private static function pasangan(mixed $jawaban, array $kiri, array $sah): ?array
    {
        $hasil = [];

        foreach ($kiri as $k) {
            $v = is_array($jawaban) ? ($jawaban[$k] ?? null) : null;

            if (is_string($v) && in_array($v, $sah, true)) {
                $hasil[$k] = $v;
            }
        }

        return $hasil === [] ? null : $hasil;
    }
}
