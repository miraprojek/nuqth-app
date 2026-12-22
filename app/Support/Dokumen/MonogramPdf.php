<?php

namespace App\Support\Dokumen;

use RuntimeException;

/** Lambang bulat berinisial untuk kop/sampul saat logo lembaga belum diatur (D-172). PNG via GD: huruf di SVG dompdf hilang karena subset font. */
final class MonogramPdf
{
    /** @var array<string, string> */
    private static array $hasil = [];

    public static function dataUri(string $nama): string
    {
        $huruf = self::inisial($nama);

        return self::$hasil[$huruf] ??= self::gambar($huruf);
    }

    public static function inisial(string $nama): string
    {
        $inti = (string) preg_replace('/\(.*?\)|\b(Pondok|Pesantren|Yayasan|SMP|SMA|SMK|MTs|MA|TMI)\b/iu', '', $nama);
        $kata = array_values(array_filter(preg_split('/[^\pL\pN]+/u', $inti) ?: []));

        return mb_strtoupper(implode('', array_map(fn (string $k): string => mb_substr($k, 0, 1), array_slice($kata, 0, 2)))) ?: 'P';
    }

    private static function gambar(string $huruf): string
    {
        $sisi = 400;
        $gd = imagecreatetruecolor($sisi, $sisi) ?: throw new RuntimeException('GD gagal membuat kanvas monogram.');
        imagesavealpha($gd, true);
        imagefill($gd, 0, 0, (int) imagecolorallocatealpha($gd, 255, 255, 255, 127));
        $zamrud = (int) imagecolorallocate($gd, 0x0B, 0x5D, 0x4B);
        imagefilledellipse($gd, 200, 200, 396, 396, $zamrud);
        imagefilledellipse($gd, 200, 200, 356, 356, (int) imagecolorallocate($gd, 0xC9, 0xA2, 0x27));
        imagefilledellipse($gd, 200, 200, 346, 346, $zamrud);

        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        $k = imagettfbbox(100, 0, $font, $huruf) ?: [0, 0, 0, 0, 0, 0, 0, 0];
        imagettftext($gd, 100, 0, (int) (200 - ($k[0] + $k[2]) / 2), (int) (200 - ($k[1] + $k[7]) / 2), (int) imagecolorallocate($gd, 255, 255, 255), $font, $huruf);

        ob_start();
        imagepng($gd);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }
}
