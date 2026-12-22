<?php

namespace App\Support\Ijazah;

use App\Models\PengaturanIjazah;
use App\Support\Publik\OlahGambar;
use Illuminate\Support\Facades\Storage;

/**
 * Ornamen latar ijazah pondok (Tahap 12D-2): unggahan lembaga dikecilkan ke A4 ±200 dpi dan disimpan privat.
 * Ornamen contoh bawaan repo hanya untuk pratinjau, tidak pernah untuk ijazah resmi.
 */
final class OrnamenIjazah
{
    public const LEBAR = 1654;

    public const TINGGI = 2339;

    public const FOLDER = 'ijazah/ornamen';

    /** Tempat unggahan mentah sebelum diolah. */
    public const UNGGAHAN = 'ijazah/unggah';

    /** Olah unggahan mentah lalu kembalikan path privat hasilnya. */
    public static function simpan(string $berkas, int $unitId): string
    {
        $asal = OlahGambar::muat($berkas);
        // Diregangkan penuh ke A4 (bukan dipotong) supaya sudut ornamen tidak hilang.
        $d = imagecreatetruecolor(self::LEBAR, self::TINGGI);
        imagefill($d, 0, 0, (int) imagecolorallocate($d, 255, 255, 255));
        imagecopyresampled($d, $asal, 0, 0, 0, 0, self::LEBAR, self::TINGGI, imagesx($asal), imagesy($asal));
        ob_start();
        imagejpeg($d, null, 85);
        $isi = (string) ob_get_clean();
        $path = self::FOLDER."/unit-{$unitId}-".substr(hash('sha256', $isi), 0, 16).'.jpg';
        Storage::disk('local')->put($path, $isi);

        return $path;
    }

    public static function dataUri(PengaturanIjazah $p): string
    {
        $isi = self::resmi($p) ? Storage::disk('local')->get((string) $p->ornamen_path) : file_get_contents(resource_path('images/ijazah/ornamen-contoh.jpg'));

        return 'data:image/jpeg;base64,'.base64_encode((string) $isi);
    }

    /** Lembaga sudah mengunggah ornamennya sendiri dan berkasnya masih ada. */
    public static function resmi(PengaturanIjazah $p): bool
    {
        return filled($p->ornamen_path) && Storage::disk('local')->exists((string) $p->ornamen_path);
    }
}
