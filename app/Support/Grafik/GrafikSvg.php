<?php

namespace App\Support\Grafik;

use App\Support\Format\AngkaId;

/**
 * Grafik SVG statis murni PHP (Tahap 12D-1): garis, batang mendatar, radar, distribusi. Dipakai inline di dasbor
 * dan sebagai data URI di PDF (DomPDF). Warna token D-110; batang di bawah KKM merah + label angka (bukan warna saja).
 */
final class GrafikSvg
{
    public const ZAMRUD = '#0B5D4B';

    public const KUNINGAN = '#C9A227';

    public const MERAH = '#B91C1C';

    public const GARIS = '#D5DCD9';

    public const TEKS = '#161A19';

    public const REDUP = '#5A6863';

    /** Rentang sumbu nilai 0–100. */
    private const MAKS = 100;

    /**
     * Tren per periode (mis. Sem 1…6), beberapa seri, garis KKM putus-putus.
     *
     * @param  list<string>  $label
     * @param  list<array{nama: string, nilai: list<float|null>, warna?: string}>  $seri
     */
    public static function garis(array $label, array $seri, ?float $kkm = null, int $w = 520, int $h = 220): string
    {
        [$kiri, $atas, $kanan, $bawah] = [34, 14, 12, 40];
        $lebar = $w - $kiri - $kanan;
        $tinggi = $h - $atas - $bawah;
        $n = max(count($label), 1);
        $x = fn (int $i): float => $kiri + ($n === 1 ? $lebar / 2 : 18 + ($lebar - 36) * $i / ($n - 1));
        $y = fn (float $v): float => $atas + $tinggi * (1 - $v / self::MAKS);
        $isi = self::kisi($kiri, $atas, $lebar, $tinggi, $y);

        foreach ($label as $i => $l) {
            $isi .= self::teks($x($i), $h - $bawah + 14, $l, 9, 'middle');
        }

        if ($kkm !== null) {
            $isi .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="%s" stroke-width="1.2" stroke-dasharray="5 3"/>', $kiri, $y($kkm), $kiri + $lebar, $y($kkm), self::MERAH)
                .self::teks($kiri + 3, $y($kkm) + 10, self::kkm($kkm), 8, 'start', self::MERAH);
        }

        // Satu periode saja: titik tiap seri digeser mendatar dan semuanya berlabel, supaya tidak saling menutupi.
        $satu = $n === 1 && count($seri) > 1;

        foreach ($seri as $k => $s) {
            $warna = $s['warna'] ?? self::warna($k);
            $geser = $satu ? ($k - (count($seri) - 1) / 2) * 90 : 0;
            $titik = [];

            foreach ($s['nilai'] as $i => $v) {
                if ($v !== null) {
                    $titik[] = [$x($i) + $geser, $y($v), $v];
                }
            }

            if (count($titik) > 1) {
                $isi .= sprintf('<polyline fill="none" stroke="%s" stroke-width="2.2" points="%s"/>', $warna, implode(' ', array_map(fn (array $t): string => sprintf('%.1f,%.1f', $t[0], $t[1]), $titik)));
            }

            foreach ($titik as $t) {
                $isi .= sprintf('<circle cx="%.1f" cy="%.1f" r="3.2" fill="%s"/>', $t[0], $t[1], $warna)
                    .($k === 0 || $satu ? self::teks($t[0], $t[1] - 7, self::angka($t[2]), 8, 'middle', $k === 0 ? $warna : self::TEKS) : '');
            }
        }

        return self::svg($w, $h + 16, $isi.self::legenda($seri, $kiri, $h + 8));
    }

    /**
     * Batang mendatar per mapel: merah bila di bawah KKM, angka selalu tertulis. `$awal` memaksa awal sumbu; 0 = skala persen, angka dibulatkan.
     *
     * @param  list<array{label: string, nilai: float|null, kkm?: float|null}>  $data
     */
    public static function batang(array $data, int $w = 520, ?int $awal = null): string
    {
        $persen = $awal === 0;
        [$kiri, $atas, $baris] = [150, 18, 18];
        $lebar = $w - $kiri - 52;
        $tinggi = max(count($data), 1) * $baris;
        $ada = array_filter(array_column($data, 'nilai'), fn (?float $v): bool => $v !== null);
        // Sumbu mulai 50 (atau puluhan di bawah nilai terendah) agar selisih antarmapel terbaca.
        $awal ??= $ada === [] ? 50 : (int) min(50, floor(min($ada) / 10) * 10);
        $x = fn (float $v): float => $kiri + $lebar * ($v - $awal) / (self::MAKS - $awal);
        $isi = '';

        for ($v = $awal; $v <= self::MAKS; $v += 10) {
            $isi .= sprintf('<line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="%s" stroke-width="0.7"/>', $x($v), $atas, $x($v), $atas + $tinggi, self::GARIS)
                .self::teks($x($v), $atas + $tinggi + 11, (string) $v, 8, 'middle', self::REDUP);
        }

        foreach ($data as $i => $d) {
            $y = $atas + $i * $baris;
            $v = $d['nilai'];
            $kkm = $d['kkm'] ?? null;
            $merah = $kkm !== null && $v !== null && $v < $kkm;
            $isi .= self::teks($kiri - 6, $y + 12, mb_strimwidth($d['label'], 0, 28, '…'), 9, 'end')
                .($v === null ? '' : sprintf('<rect x="%d" y="%d" width="%.1f" height="12" fill="%s"/>', $kiri, $y + 3, $x($v) - $kiri, $merah ? self::MERAH : self::ZAMRUD))
                .self::teks(($v === null ? $kiri : $x($v)) + 4, $y + 12, $v === null ? '–' : ($persen ? AngkaId::nilai($v, 0) : self::angka($v)).($merah ? ' ▼' : ''), 8.5, 'start', $merah ? self::MERAH : self::TEKS);

            if ($kkm !== null && $kkm >= $awal) {
                $isi .= sprintf('<line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="%s" stroke-width="1.2" stroke-dasharray="3 2"/>', $x($kkm), $y, $x($kkm), $y + $baris, self::KUNINGAN);
            }
        }

        $kkm = array_values(array_unique(array_filter(array_column($data, 'kkm'), fn (?float $v): bool => $v !== null)));

        if ($kkm !== []) {
            $isi .= self::teks($x(max($awal, min($kkm))), $atas - 5, count($kkm) === 1 ? self::kkm($kkm[0]) : 'KKM per mapel', 8, 'middle', self::REDUP);
        }

        return self::svg($w, $atas + $tinggi + 18, $isi);
    }

    /**
     * Radar rumpun/bidang: satu poligon per seri (mis. santri vs rata-rata kelas).
     *
     * @param  list<string>  $sumbu
     * @param  list<array{nama: string, nilai: list<float|null>, warna?: string}>  $seri
     */
    public static function radar(array $sumbu, array $seri, int $ukuran = 280): string
    {
        $n = count($sumbu);

        if ($n < 3) {
            return self::svg($ukuran, 40, self::teks($ukuran / 2, 24, 'Butuh ≥ 3 rumpun untuk radar.', 9, 'middle', self::REDUP));
        }

        // Kanvas lebih lebar dari tinggi supaya label sumbu kiri/kanan tidak terpotong.
        $w = $ukuran + 110;
        $c = $ukuran / 2;
        $cx = $w / 2;
        $r = $c - 30;
        $titik = fn (int $i, float $v): array => [$cx + $r * $v / self::MAKS * sin(2 * M_PI * $i / $n), $c - $r * $v / self::MAKS * cos(2 * M_PI * $i / $n)];
        $isi = '';

        foreach ([25, 50, 75, 100] as $cincin) {
            $isi .= sprintf('<polygon fill="none" stroke="%s" stroke-width="0.8" points="%s"/>', self::GARIS, implode(' ', array_map(fn (int $i): string => vsprintf('%.1f,%.1f', $titik($i, $cincin)), range(0, $n - 1))));
        }

        foreach ($sumbu as $i => $s) {
            [$x, $y] = $titik($i, 100);
            [$lx, $ly] = $titik($i, 108);
            $isi .= sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="0.8"/>', $cx, $c, $x, $y, self::GARIS);

            // Label paling banyak dua baris; label atas naik agar tidak menimpa jaring.
            $potong = explode("\n", wordwrap($s, 14, "\n"), 2);
            $ly += $ly < $c - $r ? 3 - 10 * (count($potong) - 1) : 3;

            foreach ($potong as $j => $p) {
                $isi .= self::teks($lx, $ly + 10 * $j, mb_strimwidth(str_replace("\n", ' ', $p), 0, 18, '…'), 8, abs($lx - $cx) < 4 ? 'middle' : ($lx > $cx ? 'start' : 'end'));
            }
        }

        foreach ($seri as $k => $s) {
            $warna = $s['warna'] ?? self::warna($k);
            $isi .= sprintf('<polygon fill="%s" fill-opacity="0.18" stroke="%s" stroke-width="1.8" points="%s"/>', $warna, $warna, implode(' ', array_map(fn (int $i): string => vsprintf('%.1f,%.1f', $titik($i, (float) ($s['nilai'][$i] ?? 0))), range(0, $n - 1))));
        }

        return self::svg($w, $ukuran + 16, $isi.self::legenda($seri, 8, $ukuran + 8));
    }

    /**
     * Sebaran nilai dalam rentang 10 poin + garis KKM.
     *
     * @param  list<float>  $nilai
     */
    public static function distribusi(array $nilai, ?float $kkm = null, int $w = 520, int $h = 200): string
    {
        [$kiri, $atas, $bawah] = [28, 24, 30];
        $wadah = array_fill(0, 10, 0);

        foreach ($nilai as $v) {
            $wadah[min(9, max(0, (int) floor($v / 10)))]++;
        }

        $puncak = max(max($wadah), 1);
        $lebar = ($w - $kiri - 10) / 10;
        $tinggi = $h - $atas - $bawah;
        $isi = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="%s"/>', $kiri, $atas + $tinggi, $w - 10, $atas + $tinggi, self::GARIS);

        foreach ($wadah as $i => $jml) {
            $x = $kiri + $i * $lebar;
            $t = $tinggi * $jml / $puncak;
            $bawahKkm = $kkm !== null && ($i + 1) * 10 <= $kkm;
            $isi .= ($jml === 0 ? '' : sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="%s"/>', $x + 2, $atas + $tinggi - $t, $lebar - 4, $t, $bawahKkm ? self::MERAH : self::ZAMRUD)
                .self::teks($x + $lebar / 2, $atas + $tinggi - $t - 3, (string) $jml, 8.5, 'middle'))
                .self::teks($x + $lebar / 2, $h - $bawah + 13, ($i * 10).'–'.($i === 9 ? 100 : $i * 10 + 9), 7.5, 'middle', self::REDUP);
        }

        if ($kkm !== null) {
            $xk = $kiri + $lebar * $kkm / 10;
            $isi .= sprintf('<line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="%s" stroke-width="1.4" stroke-dasharray="5 3"/>', $xk, $atas - 12, $xk, $atas + $tinggi, self::MERAH)
                .self::teks($xk + 3, $atas - 12, self::kkm($kkm), 8, 'start', self::MERAH);
        }

        return self::svg($w, $h, $isi);
    }

    /** SVG sebagai data URI untuk <img> di PDF. */
    public static function dataUri(string $svg): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private static function kisi(int $kiri, int $atas, int $lebar, int $tinggi, \Closure $y): string
    {
        $isi = '';

        foreach ([0, 25, 50, 75, 100] as $v) {
            $isi .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="%s" stroke-width="0.7"/>', $kiri, $y($v), $kiri + $lebar, $y($v), self::GARIS)
                .self::teks($kiri - 4, $y($v) + 3, (string) $v, 8, 'end', self::REDUP);
        }

        return $isi;
    }

    /** @param list<array{nama: string, warna?: string}> $seri */
    private static function legenda(array $seri, int $x, int $y): string
    {
        $isi = '';

        foreach ($seri as $k => $s) {
            $isi .= sprintf('<rect x="%d" y="%d" width="10" height="4" fill="%s"/>', $x, $y - 4, $s['warna'] ?? self::warna($k))
                .self::teks($x + 14, $y, $s['nama'], 8.5);
            $x += 24 + (int) (mb_strlen($s['nama']) * 5);
        }

        return $isi;
    }

    private static function teks(float $x, float $y, string $t, float $ukuran, string $jangkar = 'start', string $warna = self::TEKS): string
    {
        return sprintf('<text x="%.1f" y="%.1f" font-size="%s" text-anchor="%s" fill="%s">%s</text>', $x, $y, $ukuran, $jangkar, $warna, htmlspecialchars($t, ENT_XML1));
    }

    private static function svg(int $w, int $h, string $isi): string
    {
        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" font-family="DejaVu Sans, sans-serif" role="img">%s</svg>', $w, $h, $w, $h, $isi);
    }

    private static function warna(int $k): string
    {
        return [self::ZAMRUD, self::KUNINGAN, self::REDUP][$k % 3];
    }

    private static function angka(float $v): string
    {
        return AngkaId::nilai($v);
    }

    private static function kkm(float $v): string
    {
        return 'KKM '.AngkaId::nilai($v, floor($v) === $v ? 0 : 2);
    }
}
