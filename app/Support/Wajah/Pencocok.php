<?php

namespace App\Support\Wajah;

use App\Enums\JenisOrang;
use App\Models\FaceEmbedding;

/**
 * Mencocokkan embedding wajah dari browser dengan yang terdaftar (D-040).
 * Descriptor face-api = 128 angka; jarak Euclid ≤ ambang (`absensi.wajah_ambang`) = orang yang sama.
 */
final class Pencocok
{
    public const DIMENSI = 128;

    /** Selisih minimal jarak orang terdekat dengan orang kedua; di bawah ini dianggap ragu (1:N). */
    public const SELISIH_RAGU = 0.06;

    /**
     * Aturan validasi untuk satu embedding pada kunci tertentu.
     *
     * @return array<string, mixed>
     */
    public static function aturan(string $kunci): array
    {
        return [
            $kunci => ['required', 'array', 'size:'.self::DIMENSI],
            $kunci.'.*' => ['required', 'numeric', 'between:-2,2'],
        ];
    }

    /**
     * @param  array<mixed>  $vektor
     * @return list<float>
     */
    public static function normalisasi(array $vektor): array
    {
        return array_values(array_map(fn (mixed $x): float => round((float) $x, 6), $vektor));
    }

    /**
     * Vektor nol/datar bukan wajah.
     *
     * @param  array<mixed>  $vektor
     */
    public static function bermakna(array $vektor): bool
    {
        return array_sum(array_map(fn (mixed $x): float => abs((float) $x), $vektor)) > 0.5;
    }

    /**
     * @param  array<int, float|int|string>  $a
     * @param  array<int, float|int|string>  $b
     */
    public static function jarak(array $a, array $b): float
    {
        if (count($a) !== count($b)) {
            return INF;
        }

        $jumlah = 0.0;

        foreach ($a as $i => $x) {
            $d = (float) $x - (float) $b[$i];
            $jumlah += $d * $d;
        }

        return sqrt($jumlah);
    }

    public static function ambang(): float
    {
        $nilai = pengaturan('absensi.wajah_ambang', 0.5);

        return is_numeric($nilai) ? (float) $nilai : 0.5;
    }

    /**
     * 1:1 — jarak terkecil ke embedding milik orang ini (null bila belum terdaftar).
     *
     * @param  list<float>  $vektor
     */
    public function jarakKe(JenisOrang $jenis, int $id, array $vektor): ?float
    {
        $terbaik = null;

        foreach (FaceEmbedding::query()->where('person_type', $jenis->value)->where('person_id', $id)->get() as $e) {
            $j = self::jarak($vektor, $e->vector);
            $terbaik = $terbaik === null ? $j : min($terbaik, $j);
        }

        return $terbaik;
    }

    /**
     * 1:N — orang terdekat di antara yang terdaftar (unit null = semua unit).
     * `ragu` = orang kedua terlalu dekat dengan orang pertama, jangan dipakai.
     *
     * @param  list<float>  $vektor
     * @param  list<int>|null  $hanyaId  batasi kandidat (mis. hanya santri berpersetujuan)
     * @return array{id: int, jarak: float, ragu: bool}|null
     */
    public function cari(JenisOrang $jenis, ?int $unitId, array $vektor, ?array $hanyaId = null): ?array
    {
        $perOrang = [];

        $query = FaceEmbedding::query()->where('person_type', $jenis->value)
            ->when($unitId !== null, fn ($q) => $q->where(fn ($q) => $q->where('unit_id', $unitId)->orWhereNull('unit_id')))
            ->when($hanyaId !== null, fn ($q) => $q->whereIn('person_id', $hanyaId === [] ? [0] : $hanyaId));

        foreach ($query->lazyById(500) as $e) {
            $j = self::jarak($vektor, $e->vector);
            $perOrang[$e->person_id] = min($perOrang[$e->person_id] ?? INF, $j);
        }

        if ($perOrang === []) {
            return null;
        }

        asort($perOrang);
        $urut = array_slice($perOrang, 0, 2, true);
        $id = (int) array_key_first($urut);
        $jarak = $urut[$id];

        if ($jarak > self::ambang()) {
            return null;
        }

        $kedua = count($urut) > 1 ? array_values($urut)[1] : INF;

        return ['id' => $id, 'jarak' => $jarak, 'ragu' => $kedua - $jarak < self::SELISIH_RAGU];
    }
}
