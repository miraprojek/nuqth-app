<?php

namespace App\Support\Publik\Demo;

use GdImage;

/**
 * Ilustrasi sementara bergaya sinematik (GD) untuk Portal Publik selama foto pondok asli belum tersedia (D-117):
 * langit fajar/senja zamrud–kuningan, cahaya, kabut, bukit berlapis, dan siluet masjid/asrama/gedung/tenda.
 * Deterministik per benih sehingga hasil dapat dibuat ulang. Bukan foto: akan diganti foto asli pemilik.
 */
final class IlustrasiDemo
{
    private const SUASANA = [
        // [atas, tengah, horizon, cahaya, siluet jauh, siluet dekat, jendela]
        'subuh' => ['#061310', '#0B3B33', '#5E8F7E', '#F4E3B0', '#123B33', '#07120F', '#F2C66A'],
        'senja' => ['#0A1714', '#3A3A28', '#C9A227', '#FFE6A8', '#2A2A1E', '#0B0F0D', '#FFD27A'],
        'pagi' => ['#1B4D43', '#5E9C8A', '#DCE9E2', '#FFFFFF', '#4E7F72', '#1C3A33', '#FFF1C9'],
        'malam' => ['#040B09', '#0A211C', '#1F4A40', '#CFE8DF', '#0E2A24', '#050B09', '#F2C66A'],
    ];

    private GdImage $img;

    private int $w;

    private int $h;

    private NoiseNilai $noise;

    /**
     * @param  'masjid'|'asrama'|'gedung'|'tenda'|'perpustakaan'|'lab'  $subjek
     * @param  'subuh'|'senja'|'pagi'|'malam'  $suasana
     */
    public static function buat(int $lebar, int $tinggi, string $subjek, string $suasana, int $benih): GdImage
    {
        $s = new self;
        $s->w = $lebar;
        $s->h = $tinggi;
        $s->noise = new NoiseNilai($benih);
        $s->img = imagecreatetruecolor($lebar, $tinggi);
        imagealphablending($s->img, true);
        mt_srand($benih);

        $p = self::SUASANA[$suasana];
        $horizon = (int) round($tinggi * ($tinggi > $lebar ? 0.66 : 0.70));

        $s->langit($p[0], $p[1], $p[2], $horizon);
        if ($suasana === 'malam' || $suasana === 'subuh') {
            $s->bintang($horizon, $suasana === 'malam' ? 1.0 : 0.45);
        }
        $cx = (int) ($lebar * (0.25 + mt_rand(0, 50) / 100));
        $s->cahaya($cx, $horizon - (int) ($tinggi * 0.06), (int) (max($lebar, $tinggi) * 0.55), $p[3], $suasana === 'pagi' ? 0.55 : 0.75);
        if ($suasana === 'malam') {
            $s->sabit((int) ($lebar * 0.78), (int) ($tinggi * 0.2), (int) (min($lebar, $tinggi) * 0.05), $p[3], $p[0]);
        }
        $s->kabut($horizon, $p[3], 0.22);
        $s->bukit($horizon - (int) ($tinggi * 0.05), (int) ($tinggi * 0.07), $s->campur($p[4], $p[2], 0.45), 1);
        $s->bukit($horizon + (int) ($tinggi * 0.01), (int) ($tinggi * 0.05), $p[4], 2);

        $skala = min($lebar, $tinggi) / 900;
        $dasar = $horizon + (int) ($tinggi * 0.07);
        match ($subjek) {
            'masjid' => $s->masjid((int) ($lebar * 0.5), $dasar, $skala * 1.15, $p[5], $p[6]),
            'asrama' => $s->asrama($dasar, $skala, $p[5], $p[6]),
            'gedung' => $s->gedung((int) ($lebar * 0.5), $dasar, $skala * 1.1, $p[5], $p[6]),
            'perpustakaan' => $s->gedung((int) ($lebar * 0.5), $dasar, $skala * 0.95, $p[5], $p[6], 7),
            'lab' => $s->asrama($dasar, $skala * 1.25, $p[5], $p[6], 2),
            'tenda' => $s->tenda($dasar, $skala, $p[5], $p[6]),
        };
        $s->pepohonan($dasar, $skala, $p[5]);
        $s->tanah($dasar, $p[5]);
        $s->kabut($dasar + (int) ($tinggi * 0.02), $p[3], 0.12);
        $s->butiran();
        $s->vinyet();

        return $s->img;
    }

    private function warna(string $hex, float $alfa = 0.0): int
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x') ?: [0, 0, 0];

        return (int) imagecolorallocatealpha($this->img, (int) $r, (int) $g, (int) $b, (int) round(max(0, min(1, $alfa)) * 127));
    }

    private function campur(string $a, string $b, float $t): string
    {
        $ca = sscanf($a, '#%02x%02x%02x') ?: [0, 0, 0];
        $cb = sscanf($b, '#%02x%02x%02x') ?: [0, 0, 0];

        return sprintf('#%02X%02X%02X', ...array_map(fn (int $i): int => (int) round((int) $ca[$i] + ((int) $cb[$i] - (int) $ca[$i]) * $t), [0, 1, 2]));
    }

    private function langit(string $atas, string $tengah, string $horizon, int $yH): void
    {
        for ($y = 0; $y < $this->h; $y++) {
            $t = $y / max(1, $yH);
            $c = $t < 0.6 ? $this->campur($atas, $tengah, $t / 0.6) : $this->campur($tengah, $horizon, min(1, ($t - 0.6) / 0.4));
            imageline($this->img, 0, $y, $this->w, $y, $this->warna($c));
        }
    }

    private function cahaya(int $cx, int $cy, int $r, string $hex, float $kuat): void
    {
        $langkah = 48;
        for ($i = $langkah; $i >= 1; $i--) {
            $rr = (int) ($r * $i / $langkah);
            $alfa = 1 - ($kuat * 0.06 * (1 - $i / $langkah) ** 0.6);
            imagefilledellipse($this->img, $cx, $cy, $rr * 2, (int) ($rr * 1.4), $this->warna($hex, $alfa));
        }
        imagefilledellipse($this->img, $cx, $cy, (int) ($r * 0.12), (int) ($r * 0.12), $this->warna($hex, 0.15));
    }

    private function bintang(int $yH, float $kerapatan): void
    {
        $n = (int) ($this->w * $this->h / 9000 * $kerapatan);
        for ($i = 0; $i < $n; $i++) {
            $x = mt_rand(0, $this->w);
            $y = (int) (mt_rand(0, 1000) / 1000 * $yH * 0.75);
            $a = 0.25 + mt_rand(0, 70) / 100;
            imagesetpixel($this->img, $x, $y, $this->warna('#F4F1E6', $a));
            if (mt_rand(0, 40) === 0) {
                imagefilledellipse($this->img, $x, $y, 3, 3, $this->warna('#F4F1E6', 0.35));
            }
        }
        // Tiga bintang-8 Kuningan (motif identitas).
        for ($i = 0; $i < 3; $i++) {
            $this->bintang8(mt_rand((int) ($this->w * 0.1), (int) ($this->w * 0.9)), mt_rand((int) ($yH * 0.08), (int) ($yH * 0.4)), mt_rand(5, 9), '#E3C36A', 0.35);
        }
    }

    private function bintang8(int $cx, int $cy, int $r, string $hex, float $alfa): void
    {
        foreach ([0, M_PI / 4] as $putar) {
            $titik = [];
            for ($k = 0; $k < 4; $k++) {
                $sudut = $putar + $k * M_PI / 2 + M_PI / 4;
                $titik[] = (int) ($cx + cos($sudut) * $r);
                $titik[] = (int) ($cy + sin($sudut) * $r);
            }
            imagefilledpolygon($this->img, $titik, $this->warna($hex, $alfa));
        }
    }

    private function sabit(int $cx, int $cy, int $r, string $terang, string $langit): void
    {
        imagefilledellipse($this->img, $cx, $cy, $r * 2, $r * 2, $this->warna($terang, 0.05));
        imagefilledellipse($this->img, $cx + (int) ($r * 0.45), $cy - (int) ($r * 0.15), (int) ($r * 1.8), (int) ($r * 1.8), $this->warna($langit));
    }

    private function kabut(int $y, string $hex, float $kuat): void
    {
        $tinggi = (int) ($this->h * 0.16);
        for ($i = -$tinggi; $i <= $tinggi; $i++) {
            $t = 1 - abs($i) / $tinggi;
            $alfa = 1 - $kuat * $t * $t;
            imageline($this->img, 0, $y + $i, $this->w, $y + $i, $this->warna($hex, $alfa));
        }
    }

    private function bukit(int $dasar, int $amp, string $hex, int $lapis): void
    {
        $titik = [0, $this->h];
        $langkah = max(4, (int) ($this->w / 160));
        for ($x = 0; $x <= $this->w; $x += $langkah) {
            $n = $this->noise->fraktal($x / ($this->w * 0.18) + $lapis * 10, $lapis * 3.3, 4);
            $y = $dasar - (int) (($n - 0.35) * 2 * $amp);
            array_push($titik, $x, $y);
        }
        array_push($titik, $this->w, $this->h);
        imagefilledpolygon($this->img, $titik, $this->warna($hex));
    }

    private function tanah(int $dasar, string $hex): void
    {
        imagefilledrectangle($this->img, 0, $dasar, $this->w, $this->h, $this->warna($hex));
    }

    private function jendela(int $x, int $y, int $w, int $h, string $hex, bool $lengkung = false): void
    {
        $nyala = mt_rand(0, 100) < 72;
        $c = $this->warna($hex, $nyala ? 0.08 : 0.82);
        imagefilledrectangle($this->img, $x, $y + ($lengkung ? (int) ($w / 2) : 0), $x + $w, $y + $h, $c);
        if ($lengkung) {
            imagefilledellipse($this->img, $x + (int) ($w / 2), $y + (int) ($w / 2), $w, $w, $c);
        }
        if ($nyala) {
            // Pendar berlapis tipis (bukan satu elips bertepi tegas).
            for ($k = 8; $k >= 1; $k--) {
                imagefilledellipse($this->img, $x + (int) ($w / 2), $y + (int) ($h / 2), (int) ($w * (1.2 + $k * 0.35)), (int) ($h * (1.05 + $k * 0.12)), $this->warna($hex, 0.985));
            }
        }
    }

    private function masjid(int $cx, int $dasar, float $s, string $siluet, string $jendela): void
    {
        $c = $this->warna($siluet);
        $lb = (int) (520 * $s);
        $tb = (int) (150 * $s);
        imagefilledrectangle($this->img, $cx - $lb / 2, $dasar - $tb, $cx + $lb / 2, $dasar, $c);
        // Drum + kubah utama
        $rd = (int) (120 * $s);
        imagefilledrectangle($this->img, $cx - (int) ($rd * 0.85), $dasar - $tb - (int) (45 * $s), $cx + (int) ($rd * 0.85), $dasar - $tb, $c);
        $yk = $dasar - $tb - (int) (45 * $s);
        imagefilledellipse($this->img, $cx, $yk, $rd * 2, (int) ($rd * 2.15), $c);
        imagefilledrectangle($this->img, $cx - 2, $yk - (int) ($rd * 1.08) - (int) (40 * $s), $cx + 2, $yk - (int) ($rd * 1.0), $c);
        $this->sabitKecil($cx, $yk - (int) ($rd * 1.08) - (int) (48 * $s), (int) (10 * $s), $siluet);
        // Kubah samping
        foreach ([-1, 1] as $sisi) {
            $kx = $cx + $sisi * (int) (175 * $s);
            imagefilledellipse($this->img, $kx, $dasar - $tb, (int) (100 * $s), (int) (110 * $s), $c);
        }
        // Menara
        foreach ([-1, 1] as $sisi) {
            $mx = $cx + $sisi * (int) (330 * $s);
            $mw = (int) (34 * $s);
            $mt = (int) (430 * $s);
            imagefilledrectangle($this->img, $mx - $mw / 2, $dasar - $mt, $mx + $mw / 2, $dasar, $c);
            foreach ([0.45, 0.75] as $f) {
                imagefilledrectangle($this->img, $mx - (int) ($mw * 0.85), $dasar - (int) ($mt * $f), $mx + (int) ($mw * 0.85), $dasar - (int) ($mt * $f) + (int) (10 * $s), $c);
            }
            imagefilledellipse($this->img, $mx, $dasar - $mt, (int) ($mw * 1.3), (int) ($mw * 1.6), $c);
            imagefilledrectangle($this->img, $mx - 1, $dasar - $mt - (int) (40 * $s), $mx + 1, $dasar - $mt, $c);
            $this->jendela($mx - (int) (5 * $s), $dasar - (int) ($mt * 0.62), (int) (10 * $s), (int) (22 * $s), $jendela, true);
        }
        // Jendela lengkung
        $n = 7;
        for ($i = 0; $i < $n; $i++) {
            $jx = $cx - $lb / 2 + (int) (($i + 0.6) * $lb / ($n + 0.2));
            $this->jendela($jx, $dasar - (int) ($tb * 0.78), (int) (26 * $s), (int) (62 * $s), $jendela, true);
        }
    }

    private function sabitKecil(int $cx, int $cy, int $r, string $hex): void
    {
        imagefilledellipse($this->img, $cx, $cy, $r * 2, $r * 2, $this->warna('#E3C36A', 0.1));
        imagefilledellipse($this->img, $cx + (int) ($r * 0.5), $cy - (int) ($r * 0.2), (int) ($r * 1.7), (int) ($r * 1.7), $this->warna($hex));
    }

    private function asrama(int $dasar, float $s, string $siluet, string $jendela, int $lantaiMin = 3): void
    {
        $c = $this->warna($siluet);
        $x = (int) (-40 * $s);
        while ($x < $this->w) {
            $lb = (int) ((260 + mt_rand(0, 180)) * $s);
            $lantai = mt_rand($lantaiMin, $lantaiMin + 2);
            $tl = (int) (62 * $s);
            $tinggi = $lantai * $tl + (int) (20 * $s);
            imagefilledrectangle($this->img, $x, $dasar - $tinggi, $x + $lb, $dasar, $c);
            // Atap pelana
            imagefilledpolygon($this->img, [$x - (int) (12 * $s), $dasar - $tinggi, $x + $lb / 2, $dasar - $tinggi - (int) (48 * $s), $x + $lb + (int) (12 * $s), $dasar - $tinggi], $c);
            for ($l = 0; $l < $lantai; $l++) {
                for ($j = (int) (22 * $s); $j < $lb - (int) (30 * $s); $j += (int) (44 * $s)) {
                    $this->jendela($x + $j, $dasar - $tinggi + (int) (26 * $s) + $l * $tl, (int) (20 * $s), (int) (28 * $s), $jendela);
                }
            }
            $x += $lb + (int) ((30 + mt_rand(0, 60)) * $s);
        }
    }

    private function gedung(int $cx, int $dasar, float $s, string $siluet, string $jendela, int $tiang = 6): void
    {
        $c = $this->warna($siluet);
        $lb = (int) (640 * $s);
        $tb = (int) (240 * $s);
        imagefilledrectangle($this->img, $cx - $lb / 2, $dasar - $tb, $cx + $lb / 2, $dasar, $c);
        imagefilledpolygon($this->img, [$cx - $lb / 2 - (int) (20 * $s), $dasar - $tb, $cx, $dasar - $tb - (int) (90 * $s), $cx + $lb / 2 + (int) (20 * $s), $dasar - $tb], $c);
        $this->bintang8($cx, $dasar - $tb - (int) (40 * $s), (int) (16 * $s), '#E3C36A', 0.3);
        for ($i = 0; $i < $tiang; $i++) {
            $jx = $cx - $lb / 2 + (int) (($i + 0.5) * $lb / $tiang) - (int) (17 * $s);
            $this->jendela($jx, $dasar - (int) ($tb * 0.86), (int) (34 * $s), (int) (96 * $s), $jendela, true);
            $this->jendela($jx + (int) (4 * $s), $dasar - (int) ($tb * 0.36), (int) (26 * $s), (int) (40 * $s), $jendela);
        }
        imagefilledrectangle($this->img, $cx - $lb / 2 - (int) (30 * $s), $dasar - (int) (12 * $s), $cx + $lb / 2 + (int) (30 * $s), $dasar, $c);
    }

    private function tenda(int $dasar, float $s, string $siluet, string $jendela): void
    {
        $c = $this->warna($siluet);
        $x = (int) ($this->w * 0.12);
        while ($x < $this->w * 0.9) {
            $lb = (int) ((150 + mt_rand(0, 90)) * $s);
            $t = (int) ($lb * 0.62);
            imagefilledpolygon($this->img, [$x, $dasar, $x + $lb / 2, $dasar - $t, $x + $lb, $dasar], $c);
            imagefilledpolygon($this->img, [$x + (int) ($lb * 0.42), $dasar, $x + $lb / 2, $dasar - (int) ($t * 0.45), $x + (int) ($lb * 0.58), $dasar], $this->warna($jendela, 0.15));
            $x += $lb + (int) ((40 + mt_rand(0, 80)) * $s);
        }
        // Api unggun
        $ax = (int) ($this->w * 0.5);
        imagefilledellipse($this->img, $ax, $dasar - (int) (8 * $s), (int) (220 * $s), (int) (90 * $s), $this->warna($jendela, 0.82));
        imagefilledpolygon($this->img, [$ax - (int) (14 * $s), $dasar, $ax, $dasar - (int) (46 * $s), $ax + (int) (14 * $s), $dasar], $this->warna($jendela, 0.05));
    }

    private function pepohonan(int $dasar, float $s, string $hex): void
    {
        $c = $this->warna($hex);
        foreach ([[0.0, 0.16], [0.84, 1.0]] as [$a, $b]) {
            $n = mt_rand(3, 6);
            for ($i = 0; $i < $n; $i++) {
                $x = (int) ($this->w * ($a + ($b - $a) * mt_rand(0, 100) / 100));
                $r = (int) ((40 + mt_rand(0, 60)) * $s);
                imagefilledrectangle($this->img, $x - (int) (5 * $s), $dasar - (int) ($r * 1.8), $x + (int) (5 * $s), $dasar, $c);
                for ($k = 0; $k < 5; $k++) {
                    imagefilledellipse($this->img, $x + mt_rand(-$r, $r) / 2, $dasar - (int) ($r * 1.8) + mt_rand(-$r, $r) / 3, $r + mt_rand(0, $r), $r + mt_rand(0, $r / 2), $c);
                }
            }
        }
    }

    /** Butiran film halus dari ubin noise 256 px (cepat). */
    private function butiran(): void
    {
        $ubin = imagecreatetruecolor(256, 256);
        imagealphablending($ubin, false);
        imagesavealpha($ubin, true);
        for ($y = 0; $y < 256; $y++) {
            for ($x = 0; $x < 256; $x++) {
                $v = mt_rand(0, 255);
                imagesetpixel($ubin, $x, $y, (int) imagecolorallocatealpha($ubin, $v, $v, $v, 118));
            }
        }
        imagesettile($this->img, $ubin);
        imagefilledrectangle($this->img, 0, 0, $this->w, $this->h, IMG_COLOR_TILED);
    }

    private function vinyet(): void
    {
        $tepi = (int) (min($this->w, $this->h) * 0.22);
        for ($i = 0; $i < $tepi; $i++) {
            $alfa = 1 - 0.38 * (1 - $i / $tepi) ** 2;
            $c = $this->warna('#000000', $alfa);
            imageline($this->img, 0, $i, $this->w, $i, $c);
            imageline($this->img, 0, $this->h - 1 - $i, $this->w, $this->h - 1 - $i, $c);
            imageline($this->img, $i, 0, $i, $this->h, $c);
            imageline($this->img, $this->w - 1 - $i, 0, $this->w - 1 - $i, $this->h, $c);
        }
    }
}
