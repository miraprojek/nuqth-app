<?php

namespace App\Support\Tahfidz;

/**
 * Kalkulasi murni tahfidz (D-061: pembantu di luar app/Actions): capaian 30 juz dari rentang ayat yang
 * sudah lulus disetorkan (ziyadah), predikat nilai, dan "tertinggal" terhadap target.
 */
final class HitungTahfidz
{
    /**
     * Gabungkan rentang indeks global yang tumpang tindih/bersambung lalu hitung capaian per juz.
     *
     * @param  iterable<array{0: int, 1: int}>  $rentang  [indeks_awal, indeks_akhir]
     * @return array{ayat_hafal: int, juz_penuh: int, per_juz: list<int>, rentang: list<array{0: int, 1: int}>}
     */
    public static function capaian(iterable $rentang): array
    {
        $daftar = [];

        foreach ($rentang as [$a, $b]) {
            $a = max(1, min((int) $a, (int) $b));
            $b = min(Mushaf::JUMLAH_AYAT, max((int) $a, (int) $b));
            $daftar[] = [$a, $b];
        }

        usort($daftar, fn (array $x, array $y): int => $x[0] <=> $y[0]);

        $gabung = [];

        foreach ($daftar as [$a, $b]) {
            $n = count($gabung);

            if ($n > 0 && $a <= $gabung[$n - 1][1] + 1) {
                $gabung[$n - 1][1] = max($gabung[$n - 1][1], $b);
            } else {
                $gabung[] = [$a, $b];
            }
        }

        $perJuz = array_fill(0, Mushaf::JUMLAH_JUZ, 0);

        foreach ($gabung as [$a, $b]) {
            for ($juz = Mushaf::juzDariIndeks($a); $juz <= Mushaf::juzDariIndeks($b); $juz++) {
                [$ja, $jb] = Mushaf::rentangJuz($juz);
                $irisan = min($b, $jb) - max($a, $ja) + 1;

                if ($irisan > 0) {
                    $perJuz[$juz - 1] += $irisan;
                }
            }
        }

        $penuh = 0;

        foreach ($perJuz as $i => $n) {
            if ($n >= Mushaf::ayatDalamJuz($i + 1)) {
                $penuh++;
            }
        }

        return [
            'ayat_hafal' => array_sum($perJuz),
            'juz_penuh' => $penuh,
            'per_juz' => $perJuz,
            'rentang' => $gabung,
        ];
    }

    /** Persen hafal satu juz (0–100, dibulatkan ke bawah agar 100 hanya bila benar-benar penuh). */
    public static function persenJuz(int $juz, int $ayatHafal): int
    {
        $total = Mushaf::ayatDalamJuz($juz);

        return $ayatHafal >= $total ? 100 : (int) floor($ayatHafal * 100 / $total);
    }

    /**
     * Capaian terhadap daftar juz target (persen ayat target yang sudah hafal).
     *
     * @param  list<int>  $perJuz
     * @param  list<int>  $juzTarget
     */
    public static function persenTarget(array $perJuz, array $juzTarget): float
    {
        $total = 0;
        $hafal = 0;

        foreach (array_unique($juzTarget) as $juz) {
            $total += Mushaf::ayatDalamJuz($juz);
            $hafal += min($perJuz[$juz - 1] ?? 0, Mushaf::ayatDalamJuz($juz));
        }

        return $total === 0 ? 0.0 : round($hafal * 100 / $total, 1);
    }

    /**
     * Persen yang seharusnya sudah tercapai hari ini bila target dikejar merata dari mulai sampai target_selesai.
     */
    public static function persenSeharusnya(\DateTimeInterface $mulai, \DateTimeInterface $selesai, \DateTimeInterface $hariIni): float
    {
        $total = max(1, $selesai->getTimestamp() - $mulai->getTimestamp());
        $jalan = $hariIni->getTimestamp() - $mulai->getTimestamp();

        return round(max(0, min(100, $jalan * 100 / $total)), 1);
    }

    /** Rata-rata nilai (dibulatkan 2 desimal). */
    public static function rata(int ...$nilai): float
    {
        return $nilai === [] ? 0.0 : round(array_sum($nilai) / count($nilai), 2);
    }

    /** Predikat tahfidz umum di pesantren. */
    public static function predikat(float $nilai): string
    {
        return match (true) {
            $nilai >= 90 => 'Mumtaz',
            $nilai >= 80 => 'Jayyid Jiddan',
            $nilai >= 70 => 'Jayyid',
            $nilai >= 60 => 'Maqbul',
            default => 'Rasib',
        };
    }

    public static function lulus(float $nilai): bool
    {
        return $nilai >= (float) pengaturan('tahfidz.nilai_lulus', 70);
    }
}
