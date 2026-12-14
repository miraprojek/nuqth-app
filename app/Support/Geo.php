<?php

namespace App\Support;

/**
 * Perhitungan lokasi untuk geofence pondok (SPEC §6.4): titik + radius di pengaturan `absensi.geofence`.
 */
final class Geo
{
    private const JARI_JARI_BUMI_M = 6371000.0;

    /** Jarak dua titik (meter), rumus haversine. */
    public static function jarak(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::JARI_JARI_BUMI_M * asin(min(1.0, sqrt($a)));
    }

    /**
     * Titik geofence dari pengaturan (yang tidak lengkap diabaikan).
     *
     * @return list<array{nama: string, lat: float, lng: float, radius_m: int}>
     */
    public static function titik(): array
    {
        $daftar = pengaturan('absensi.geofence', []);
        $hasil = [];

        foreach (is_array($daftar) ? $daftar : [] as $t) {
            if (! is_array($t) || ! is_numeric($t['lat'] ?? null) || ! is_numeric($t['lng'] ?? null) || ! is_numeric($t['radius_m'] ?? null)) {
                continue;
            }

            $hasil[] = ['nama' => (string) ($t['nama'] ?? 'Pondok'), 'lat' => (float) $t['lat'], 'lng' => (float) $t['lng'], 'radius_m' => (int) $t['radius_m']];
        }

        return $hasil;
    }

    /**
     * Posisi terhadap geofence: di dalam salah satu titik, atau jarak ke titik terdekat.
     * Null bila geofence belum diatur.
     *
     * @return array{di_dalam: bool, nama: string, jarak_m: int}|null
     */
    public static function cek(float $lat, float $lng): ?array
    {
        $terdekat = null;

        foreach (self::titik() as $t) {
            $jarak = self::jarak($lat, $lng, $t['lat'], $t['lng']);
            $di = $jarak <= $t['radius_m'];

            if ($terdekat === null || ($di && ! $terdekat['di_dalam']) || ($di === $terdekat['di_dalam'] && $jarak < $terdekat['jarak'])) {
                $terdekat = ['di_dalam' => $di, 'nama' => $t['nama'], 'jarak' => $jarak];
            }
        }

        return $terdekat === null ? null : ['di_dalam' => $terdekat['di_dalam'], 'nama' => $terdekat['nama'], 'jarak_m' => (int) round($terdekat['jarak'])];
    }
}
