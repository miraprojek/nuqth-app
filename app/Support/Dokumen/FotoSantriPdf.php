<?php

namespace App\Support\Dokumen;

use App\Models\Santri;
use App\Support\Publik\OlahGambar;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Pas foto 3×4 santri untuk PDF (D-173): kolom `santri.foto` di disk privat `local` → JPEG 300×400 sebagai data URI.
 * GD murni, tanpa URL HTTP. Null bila foto kosong, hilang, rusak, atau path mencurigakan (templat menampilkan bingkai).
 */
final class FotoSantriPdf
{
    public const LEBAR = 300;

    public const TINGGI = 400;

    private const MUTU = 82;

    public static function dataUri(Santri $santri): ?string
    {
        $path = str_replace('\\', '/', trim((string) $santri->foto));

        if ($path === '' || str_starts_with($path, '/') || str_contains($path, ':') || str_contains($path, "\0") || in_array('..', explode('/', $path), true)) {
            return null;
        }

        try {
            $disk = Storage::disk('local');

            if (! $disk->exists($path)) {
                return null;
            }

            $berkas = $disk->path($path);
            $asal = OlahGambar::muat($berkas);

            // OlahGambar sudah memutar bila ekstensi exif ada; tanpa ekstensi itu, orientasi dibaca langsung dari berkas.
            if (! function_exists('exif_read_data')) {
                $asal = self::putar($asal, self::orientasi((string) file_get_contents($berkas, length: 262144)));
            }

            return 'data:image/jpeg;base64,'.base64_encode(self::jpeg(OlahGambar::ubah($asal, self::LEBAR, self::TINGGI)));
        } catch (Throwable) {
            return null;
        }
    }

    /** Tag Orientation (0x0112) dari segmen EXIF APP1 JPEG; 1 bila tidak ada. */
    public static function orientasi(string $jpeg): int
    {
        if (! str_starts_with($jpeg, "\xFF\xD8")) {
            return 1;
        }

        for ($i = 2; $i + 4 <= strlen($jpeg) && $jpeg[$i] === "\xFF" && $jpeg[$i + 1] !== "\xDA";) {
            $panjang = unpack('n', $jpeg, $i + 2)[1];

            if ($jpeg[$i + 1] === "\xE1" && substr($jpeg, $i + 4, 6) === "Exif\0\0") {
                return self::orientasiTiff(substr($jpeg, $i + 10, $panjang - 8));
            }

            $i += 2 + $panjang;
        }

        return 1;
    }

    private static function orientasiTiff(string $tiff): int
    {
        if (strlen($tiff) < 10) {
            return 1;
        }

        [$pendek, $panjang] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
        $ifd = unpack($panjang, $tiff, 4)[1];
        $jumlah = $ifd + 2 <= strlen($tiff) ? unpack($pendek, $tiff, $ifd)[1] : 0;

        for ($k = 0; $k < $jumlah && $ifd + 14 + $k * 12 <= strlen($tiff); $k++) {
            $entri = $ifd + 2 + $k * 12;

            if (unpack($pendek, $tiff, $entri)[1] === 0x0112) {
                return unpack($pendek, $tiff, $entri + 8)[1];
            }
        }

        return 1;
    }

    private static function putar(GdImage $img, int $orientasi): GdImage
    {
        $sudut = [3 => 180, 6 => -90, 8 => 90][$orientasi] ?? 0;

        return $sudut === 0 ? $img : (imagerotate($img, $sudut, 0) ?: $img);
    }

    /** Latar putih dulu: PNG/WebP transparan tidak menjadi hitam di JPEG. */
    private static function jpeg(GdImage $img): string
    {
        $dasar = imagecreatetruecolor(self::LEBAR, self::TINGGI);
        imagefill($dasar, 0, 0, (int) imagecolorallocate($dasar, 255, 255, 255));
        imagecopy($dasar, $img, 0, 0, 0, 0, self::LEBAR, self::TINGGI);

        ob_start();
        imagejpeg($dasar, null, self::MUTU);

        return (string) ob_get_clean();
    }
}
