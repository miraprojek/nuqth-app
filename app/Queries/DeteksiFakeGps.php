<?php

namespace App\Queries;

use App\Enums\JenisOrang;
use App\Models\AbsensiWajah;
use App\Support\Geo;
use Carbon\CarbonImmutable;

/**
 * Deteksi lokasi palsu di server (SPEC §6.4 "Deteksi Fake GPS", D-045). Hasil = daftar alasan; kosong = wajar.
 * Lokasi yang dicurigai tidak ditolak, tetapi masuk antrean persetujuan.
 */
final class DeteksiFakeGps
{
    /**
     * @return list<string>
     */
    public function periksa(JenisOrang $jenis, int $id, float $lat, float $lng, ?float $akurasi, bool $mocked, CarbonImmutable $waktu): array
    {
        $alasan = [];

        if ($mocked) {
            $alasan[] = 'Perangkat melaporkan lokasi tiruan (mock location).';
        }

        $maks = (int) pengaturan('absensi.akurasi_gps_maks_m', 100);

        if ($akurasi === null) {
            $alasan[] = 'Akurasi lokasi tidak dilaporkan perangkat.';
        } elseif ($akurasi < 1) {
            $alasan[] = 'Akurasi lokasi tidak wajar (< 1 m), ciri aplikasi lokasi palsu.';
        } elseif ($akurasi > $maks) {
            $alasan[] = 'Akurasi lokasi terlalu rendah ('.(int) round($akurasi)." m > {$maks} m).";
        }

        $sebelum = AbsensiWajah::query()->withoutGlobalScopes()
            ->where('person_type', $jenis->value)->where('person_id', $id)
            ->whereNotNull('lat')->where('waktu', '<=', $waktu)->where('waktu', '>=', $waktu->subDay())
            ->latest('waktu')->first();

        if ($sebelum !== null) {
            $meter = Geo::jarak((float) $sebelum->lat, (float) $sebelum->lng, $lat, $lng);
            $detik = max(1, $waktu->getTimestamp() - $sebelum->waktu->getTimestamp());
            $kmj = ($meter / 1000) / ($detik / 3600);
            $batas = (int) pengaturan('absensi.kecepatan_maks_kmh', 200);

            if ($meter > 1000 && $kmj > $batas) {
                $alasan[] = sprintf('Lompatan lokasi %.1f km dalam %d menit (± %d km/jam).', $meter / 1000, (int) ceil($detik / 60), (int) round($kmj));
            }
        }

        $kembar = AbsensiWajah::query()->withoutGlobalScopes()
            ->where('person_type', $jenis->value)->where('person_id', $id)
            ->where('lat', round($lat, 7))->where('lng', round($lng, 7))
            ->whereDate('waktu', '<>', $waktu->toDateString())
            ->latest('waktu')->value('waktu');

        if ($kembar !== null) {
            $alasan[] = 'Koordinat persis sama dengan absen '.CarbonImmutable::parse((string) $kembar)->format('d/m/Y').' (GPS asli hampir tidak pernah sama persis).';
        }

        return $alasan;
    }
}
