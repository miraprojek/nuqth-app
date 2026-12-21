<?php

namespace App\Support\Akademik;

use App\Support\Geo;
use App\Support\Publik\OlahGambar;
use Carbon\CarbonInterface;
use GdImage;

/**
 * Stempel foto jurnal mengajar (Tahap 12B, D-142), GD murni: tanggal, jam server, GPS, nama guru, dan rombel
 * ditulis pada foto. Semua teks berasal dari server, tidak pernah dari kiriman peramban.
 */
final class StempelFoto
{
    public const LEBAR_MAKS = 1280;

    private const FONT = 'vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf';

    /**
     * Posisi terhadap area pondok; null bila koordinat pondok belum diatur atau GPS tidak tersedia.
     *
     * @return array{di_dalam: bool, nama: string, jarak_m: int}|null
     */
    public static function jarak(?float $lat, ?float $lng): ?array
    {
        return $lat === null || $lng === null ? null : Geo::cek($lat, $lng);
    }

    /** @return list<string> */
    public static function baris(CarbonInterface $waktu, ?float $lat, ?float $lng, ?int $akurasi, string $guru, string $rombel): array
    {
        $jarak = self::jarak($lat, $lng);
        $gps = $lat === null || $lng === null
            ? 'GPS tidak tersedia'
            : sprintf('GPS %.5f, %.5f', $lat, $lng).($akurasi === null ? '' : " (±{$akurasi} m)");
        $baris = [$waktu->translatedFormat('l, j F Y').' · '.$waktu->format('H:i:s T'), $gps];

        if ($jarak !== null) {
            $baris[] = $jarak['di_dalam'] ? "Di area {$jarak['nama']}" : self::meter($jarak['jarak_m'])." dari {$jarak['nama']}";
        }

        return [...$baris, $guru, $rombel];
    }

    public static function meter(int $m): string
    {
        return $m < 1000 ? "{$m} m" : number_format($m / 1000, 1, ',', '.').' km';
    }

    /**
     * Foto berstempel di sudut kiri bawah (JPEG, lebar maks. 1280 px); null bila gambar rusak atau terlalu besar.
     *
     * @param  list<string>  $baris
     */
    public static function terapkan(string $isi, array $baris): ?string
    {
        $info = @getimagesizefromstring($isi);

        if ($info === false || $info[0] * $info[1] > 40_000_000) {
            return null;
        }

        $asli = @imagecreatefromstring($isi);

        if (! $asli instanceof GdImage) {
            return null;
        }

        imagepalettetotruecolor($asli);
        $img = OlahGambar::ubah($asli, self::LEBAR_MAKS, null);
        [$w, $h] = [imagesx($img), imagesy($img)];
        $font = base_path(self::FONT);
        $ukuran = max(8.0, min($w, $h * 1.4) / 36);

        // Nama yang sangat panjang: perkecil huruf, jangan keluar dari foto.
        while ($ukuran > 5 && self::lebar($baris, $ukuran, $font) > $w * 0.86) {
            $ukuran -= 0.5;
        }

        $tinggi = (int) round($ukuran * 1.9);
        $sela = (int) round($ukuran);
        $garis = max(2, (int) round($ukuran / 4));
        $kanan = min($w - 1, $sela * 4 + self::lebar($baris, $ukuran, $font));
        $bawah = $h - $sela;
        $atas = max(0, $bawah - $tinggi * count($baris) - $sela);

        imagefilledrectangle($img, $sela, $atas, $kanan, $bawah, (int) imagecolorallocatealpha($img, 0x07, 0x12, 0x0F, 38));
        imagefilledrectangle($img, $sela, $atas, $sela + $garis, $bawah, (int) imagecolorallocate($img, 0xC9, 0xA2, 0x27));
        $putih = (int) imagecolorallocate($img, 255, 255, 255);

        foreach ($baris as $i => $b) {
            imagettftext($img, $ukuran, 0, $sela * 2 + $garis, $atas + $tinggi * ($i + 1), $putih, $font, $b);
        }

        ob_start();
        imagejpeg($img, null, 80);

        return (string) ob_get_clean();
    }

    /** @param  list<string>  $baris */
    private static function lebar(array $baris, float $ukuran, string $font): int
    {
        $lebar = 0;

        foreach ($baris as $b) {
            $kotak = imagettfbbox($ukuran, 0, $font, $b);
            $lebar = max($lebar, $kotak === false ? 0 : abs($kotak[2] - $kotak[0]));
        }

        return $lebar;
    }
}
