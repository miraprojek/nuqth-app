<?php

namespace App\Mutu;

use App\Mutu\Indikator\HasilBelajar;
use App\Mutu\Indikator\Indicator;
use App\Mutu\Indikator\KarakterKebiasaan;
use App\Mutu\Indikator\Kebinekaan;
use App\Mutu\Indikator\KehadiranSantri;
use App\Mutu\Indikator\Keuangan;
use App\Mutu\Indikator\KualitasPembelajaran;
use App\Mutu\Indikator\PenyerapanLulusan;
use App\Mutu\Indikator\RasaAman;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Rapor Pondok — 8 indikator kesehatan (SPEC §8.2, D-105).
 *
 * Skor total = rata-rata indikator yang memenuhi syarat data minimum, hanya bila ≥ 3 bidang memenuhi.
 * Hasil di-cache per cakupan unit per hari (6 jam); tombol "Perbarui" (Action Mutu\PerbaruiRaporPondok)
 * menghitung ulang dan menyimpan snapshot harian untuk tren.
 */
final class RaporPondok
{
    public const MIN_BIDANG = 3;

    public const TTL = 21600;

    /** @var list<class-string<Indicator>> */
    public const INDIKATOR = [
        HasilBelajar::class,
        KehadiranSantri::class,
        KarakterKebiasaan::class,
        RasaAman::class,
        KualitasPembelajaran::class,
        Kebinekaan::class,
        Keuangan::class,
        PenyerapanLulusan::class,
    ];

    /** @return array<string, Indicator> */
    public function indikator(): array
    {
        $hasil = [];
        foreach (self::INDIKATOR as $kelas) {
            $i = app($kelas);
            $hasil[$i->key()] = $i;
        }

        return $hasil;
    }

    /** Dari cache bila ada; selain itu dihitung lalu disimpan. */
    public function hasil(KonteksRapor $konteks): HasilRapor
    {
        $simpan = Cache::get($this->kunci($konteks));

        if (is_array($simpan)) {
            return HasilRapor::fromArray($simpan);
        }

        return $this->perbarui($konteks);
    }

    /** Hitung ulang sekarang dan timpa cache. */
    public function perbarui(KonteksRapor $konteks): HasilRapor
    {
        $hasil = $this->hitung($konteks);
        Cache::put($this->kunci($konteks), $hasil->toArray(), self::TTL);

        return $hasil;
    }

    public function hitung(KonteksRapor $konteks): HasilRapor
    {
        $indikator = array_values(array_map(fn (Indicator $i): HasilIndikator => $i->hitung($konteks), $this->indikator()));

        return self::rangkum($indikator, CarbonImmutable::now(), $konteks->cakupan());
    }

    /**
     * Rumus skor total (murni, teruji unit).
     *
     * @param  list<HasilIndikator>  $indikator
     */
    public static function rangkum(array $indikator, CarbonImmutable $pada, string $cakupan = 'semua'): HasilRapor
    {
        $cukup = array_values(array_filter($indikator, fn (HasilIndikator $i): bool => $i->cukup && $i->skor !== null));
        $skor = count($cukup) >= self::MIN_BIDANG
            ? (int) round(array_sum(array_map(fn (HasilIndikator $i): int => (int) $i->skor, $cukup)) / count($cukup))
            : null;

        return new HasilRapor($indikator, $skor, count($cukup), $pada, $cakupan);
    }

    private function kunci(KonteksRapor $konteks): string
    {
        return 'rapor-pondok:'.$konteks->cakupan().':'.$konteks->tanggal->toDateString();
    }
}
