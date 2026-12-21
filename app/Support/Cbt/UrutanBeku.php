<?php

namespace App\Support\Cbt;

use App\Enums\JenisSoal;
use App\Models\Soal;
use Random\Randomizer;

/**
 * Urutan soal & opsi yang dibekukan saat peserta mulai (docs/referensi/cbt-an-naba.md §5.2, §7.4): objektif di depan,
 * esai di belakang bila diacak; kolom kanan menjodohkan selalu diacak.
 *
 * Browser hanya menerima kode menurut posisi tampil (A, B, …), bukan kunci asli, supaya urutan penulisan guru
 * tidak menjadi petunjuk. Yang disimpan dan dinilai selalu kunci asli.
 *
 * @phpstan-type Butir array{id: int, o?: list<string>, k?: list<string>}
 */
final class UrutanBeku
{
    /**
     * @param  list<Soal>  $soal  menurut nomor
     * @return list<Butir>
     */
    public static function susun(array $soal, int $jumlah, bool $acakSoal, bool $acakOpsi, ?Randomizer $acak = null): array
    {
        $acak ??= new Randomizer;
        $soal = $acakSoal ? $acak->shuffleArray($soal) : $soal;
        $soal = $jumlah > 0 ? array_slice($soal, 0, $jumlah) : $soal;

        if ($acakSoal) {
            $esai = fn (Soal $s): bool => $s->jenis === JenisSoal::Esai;
            $soal = [...array_filter($soal, fn (Soal $s): bool => ! $esai($s)), ...array_filter($soal, $esai)];
        }

        return array_map(function (Soal $s) use ($acak, $acakOpsi): array {
            $opsi = (array) $s->opsi_json;

            return match ($s->jenis) {
                JenisSoal::Pg, JenisSoal::PgKompleks => ['id' => $s->id, 'o' => $acakOpsi ? $acak->shuffleArray(array_column($opsi, 'k')) : array_column($opsi, 'k')],
                JenisSoal::Menjodohkan => ['id' => $s->id, 'k' => $acak->shuffleArray(array_column($opsi['kanan'] ?? [], 'k'))],
                default => ['id' => $s->id],
            };
        }, $soal);
    }

    /** Kode tampil untuk posisi ke-$i. */
    public static function kode(int $i): string
    {
        return chr(65 + $i);
    }

    /**
     * Jawaban kunci asli → kode tampil.
     *
     * @param  Butir  $butir
     */
    public static function keBrowser(array $butir, mixed $jawaban): mixed
    {
        return self::petakan($butir, $jawaban, fn (array $urut): array => array_combine($urut, array_map(self::kode(...), array_keys($urut))));
    }

    /**
     * Kode tampil dari browser → kunci asli; kode tak dikenal dibuang.
     *
     * @param  Butir  $butir
     */
    public static function dariBrowser(array $butir, mixed $jawaban): mixed
    {
        return self::petakan($butir, $jawaban, fn (array $urut): array => array_combine(array_map(self::kode(...), array_keys($urut)), $urut));
    }

    /**
     * @param  Butir  $butir
     * @param  callable(list<string>): array<string, string>  $peta
     */
    private static function petakan(array $butir, mixed $jawaban, callable $peta): mixed
    {
        $urut = $butir['o'] ?? $butir['k'] ?? null;

        if ($urut === null || $jawaban === null) {
            return $jawaban;
        }

        $peta = $peta($urut);
        $ganti = fn (mixed $v): ?string => is_string($v) ? ($peta[$v] ?? null) : null;

        if (! is_array($jawaban)) {
            return $ganti($jawaban);
        }

        $hasil = array_filter(array_map($ganti, $jawaban), fn (?string $v): bool => $v !== null);

        return isset($butir['o']) ? array_values($hasil) : $hasil;
    }
}
