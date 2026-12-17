<?php

namespace App\Support\Publik;

use GdImage;
use RuntimeException;

/**
 * Pengolah gambar GD murni untuk Galeri Pondok & berita (D-117) — tanpa paket tambahan.
 * Menghasilkan WebP ber-hash (cache-busting): besar ≤ 2400 px, detail ≤ 1600 px, kartu 406×536 & 812×1072 (203:268),
 * mini 240×240, plus warna dominan untuk placeholder.
 */
final class OlahGambar
{
    /** varian => [lebar, tinggi|null (null = proporsional), mutu WebP] */
    public const VARIAN = [
        'besar' => [2400, null, 78],
        'detail' => [1600, null, 80],
        'kartu' => [406, 536, 82],
        'kartu2x' => [812, 1072, 80],
        'mini' => [240, 240, 80],
    ];

    public static function muat(string $berkas): GdImage
    {
        $data = @file_get_contents($berkas);

        if ($data === false || $data === '') {
            throw new RuntimeException('Berkas gambar tidak dapat dibaca.');
        }

        $info = @getimagesizefromstring($data);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('Format gambar harus JPG, PNG, atau WebP.');
        }

        if ($info[0] * $info[1] > 40_000_000) {
            throw new RuntimeException('Resolusi gambar terlalu besar (maks. 40 megapiksel).');
        }

        $img = @imagecreatefromstring($data);

        if (! $img instanceof GdImage) {
            throw new RuntimeException('Gambar rusak atau tidak didukung.');
        }

        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $img = self::putarExif($img, $berkas);
        }

        imagepalettetotruecolor($img);

        return $img;
    }

    /**
     * Ubah ukuran: $tinggi null = proporsional (tidak pernah memperbesar); selain itu cover-crop tengah.
     */
    public static function ubah(GdImage $src, int $lebar, ?int $tinggi): GdImage
    {
        $sw = imagesx($src);
        $sh = imagesy($src);

        if ($tinggi === null) {
            $skala = min(1, $lebar / $sw);
            $dw = max(1, (int) round($sw * $skala));
            $dh = max(1, (int) round($sh * $skala));
            $dst = self::kanvas($dw, $dh);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $dw, $dh, $sw, $sh);

            return $dst;
        }

        $rasio = $lebar / $tinggi;
        if ($sw / $sh > $rasio) {
            $ch = $sh;
            $cw = (int) round($sh * $rasio);
            $cx = (int) round(($sw - $cw) / 2);
            $cy = 0;
        } else {
            $cw = $sw;
            $ch = (int) round($sw / $rasio);
            $cx = 0;
            $cy = (int) round(($sh - $ch) * 0.42); // sedikit di atas tengah: wajah/kubah tidak terpotong
        }

        $dst = self::kanvas($lebar, $tinggi);
        imagecopyresampled($dst, $src, 0, 0, $cx, $cy, $lebar, $tinggi, $cw, $ch);

        return $dst;
    }

    public static function webp(GdImage $img, int $mutu = 80): string
    {
        ob_start();
        imagewebp($img, null, $mutu);

        return (string) ob_get_clean();
    }

    /** Warna rata-rata (diredupkan sedikit) sebagai latar placeholder, #RRGGBB. */
    public static function warnaDominan(GdImage $img): string
    {
        $kecil = self::kanvas(1, 1);
        imagecopyresampled($kecil, $img, 0, 0, 0, 0, 1, 1, imagesx($img), imagesy($img));
        $rgb = imagecolorat($kecil, 0, 0);
        $r = (int) (($rgb >> 16 & 0xFF) * 0.8);
        $g = (int) (($rgb >> 8 & 0xFF) * 0.8);
        $b = (int) (($rgb & 0xFF) * 0.8);

        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }

    private static function kanvas(int $w, int $h): GdImage
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, (int) imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);

        return $img;
    }

    private static function putarExif(GdImage $img, string $berkas): GdImage
    {
        $exif = @exif_read_data($berkas);
        $orientasi = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $sudut = match ($orientasi) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($sudut === 0) {
            return $img;
        }

        $hasil = imagerotate($img, $sudut, 0);

        return $hasil instanceof GdImage ? $hasil : $img;
    }
}
