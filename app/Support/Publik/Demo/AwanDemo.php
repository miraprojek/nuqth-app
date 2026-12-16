<?php

namespace App\Support\Publik\Demo;

use GdImage;

/**
 * Tekstur awan putih di atas hitam pekat untuk `mix-blend-mode: screen` (D-117). Dibangun dari medan kerapatan
 * beresolusi rendah: ratusan gumpalan Gaussian bergerombol + noise fraktal berlapis, kurva jenuh lembut, lalu
 * diperbesar bilinear dan di-blur bertingkat — sehingga tepinya berkabut, bukan lingkaran kaku.
 */
final class AwanDemo
{
    /**
     * @param  'bawah'|'atas'  $arah  bawah = rapat di bawah memudar ke atas; atas = rapat di atas memudar ke bawah
     */
    public static function buat(int $lebar, int $tinggi, int $benih, string $arah = 'bawah', float $kerapatan = 1.0): GdImage
    {
        mt_srand($benih);
        $w = 420;
        $h = max(60, (int) round($w * $tinggi / $lebar));
        $medan = array_fill(0, $w * $h, 0.0);
        $noise = new NoiseNilai($benih);

        // Gumpalan bergerombol sepanjang pita. Makin jauh dari dasar pita, makin kecil & makin tipis — tidak ada
        // gumpalan terpencil yang tampak seperti bintik. Koordinat dibungkus horizontal → tekstur bisa diulang mulus.
        $kelompok = 9;
        for ($k = 0; $k < $kelompok; $k++) {
            $cx = ($k + mt_rand(0, 100) / 100) / $kelompok * $w;
            $jumlah = mt_rand(24, 36);
            for ($i = 0; $i < $jumlah; $i++) {
                $x = $cx + self::gauss() * $w * 0.08;
                $t = min(0.5, abs(self::gauss()) * 0.26); // 0 = dasar pita
                $y = $arah === 'bawah' ? $h * (1.0 - $t) : $h * $t;
                $r = $h * (0.16 + mt_rand(0, 100) / 100 * 0.2) * (1.0 - $t * 0.8);
                $a = (0.30 + mt_rand(0, 100) / 100 * 0.35) * (1.0 - $t * 1.5) * $kerapatan;
                foreach ([-$w, 0, $w] as $geser) {
                    self::gumpal($medan, $w, $h, $x + $geser, $y, max(6.0, $r), max(0.04, $a));
                }
            }
        }

        $gambar = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y++) {
            $v = $y / ($h - 1);
            $jarak = $arah === 'bawah' ? 1 - $v : $v; // 0 = tepi pekat
            $vertikal = 1 - self::halus(0.15, 0.95, $jarak);
            for ($x = 0; $x < $w; $x++) {
                // Noise yang bisa diulang horizontal: campur f(x) dan f(x - w) menurut posisi.
                $u = $x / $w;
                $besar = $noise->fraktal($x / 120, $y / 60, 4) * (1 - $u) + $noise->fraktal(($x - $w) / 120, $y / 60, 4) * $u;
                $halus = $noise->fraktal($x / 40 + 31, $y / 22, 3) * (1 - $u) + $noise->fraktal(($x - $w) / 40 + 31, $y / 22, 3) * $u;
                $d = $medan[$y * $w + $x] * (0.35 + $besar * 1.0 + $halus * 0.35);
                $d = (1 - exp(-1.15 * $d)) * (0.78 + 0.22 * $besar); // jenuh lembut + tekstur dalam awan
                $d *= 0.15 + 0.85 * $vertikal;
                $g = (int) round(max(0, min(1, $d)) ** 1.35 * 238);
                imagesetpixel($gambar, $x, $y, ($g << 16) | ($g << 8) | $g);
            }
        }
        for ($i = 0; $i < 3; $i++) {
            imagefilter($gambar, IMG_FILTER_GAUSSIAN_BLUR);
        }

        $besar = imagecreatetruecolor($lebar, $tinggi);
        imagecopyresampled($besar, $gambar, 0, 0, 0, 0, $lebar, $tinggi, $w, $h);
        for ($i = 0; $i < 4; $i++) {
            imagefilter($besar, IMG_FILTER_GAUSSIAN_BLUR);
        }

        return $besar;
    }

    /** @param  array<int, float>  $medan */
    private static function gumpal(array &$medan, int $w, int $h, float $cx, float $cy, float $r, float $a): void
    {
        $x0 = max(0, (int) floor($cx - $r * 2.2));
        $x1 = min($w - 1, (int) ceil($cx + $r * 2.2));
        $y0 = max(0, (int) floor($cy - $r * 2.2));
        $y1 = min($h - 1, (int) ceil($cy + $r * 2.2));
        $s2 = 2 * ($r * 0.75) ** 2;

        for ($y = $y0; $y <= $y1; $y++) {
            $dy = ($y - $cy) * 1.25; // sedikit pipih: awan lebih lebar dari tinggi
            for ($x = $x0; $x <= $x1; $x++) {
                $dx = $x - $cx;
                $medan[$y * $w + $x] += $a * exp(-($dx * $dx + $dy * $dy) / $s2);
            }
        }
    }

    private static function gauss(): float
    {
        $u = max(1e-6, mt_rand() / mt_getrandmax());
        $v = mt_rand() / mt_getrandmax();

        return sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
    }

    private static function halus(float $a, float $b, float $x): float
    {
        $t = max(0, min(1, ($x - $a) / ($b - $a)));

        return $t * $t * (3 - 2 * $t);
    }
}
