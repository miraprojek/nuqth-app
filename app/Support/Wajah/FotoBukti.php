<?php

namespace App\Support\Wajah;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Foto bukti absen di luar geofence / curiga fake GPS (SPEC §6.4). Bukan untuk pengenalan wajah.
 * Disimpan di disk privat `local`, dihapus setelah masa retensi (`absensi.retensi_foto_bukti_hari`).
 */
final class FotoBukti
{
    public const DISK = 'local';

    public const FOLDER = 'absensi-lokasi';

    /** Foto jurnal mengajar berstempel (D-142): tidak ikut retensi foto bukti absen. */
    public const FOLDER_JURNAL = 'jurnal-mengajar';

    public const MAKS_BYTE = 600 * 1024;

    /** Isi gambar dari data URI JPEG/PNG/WebP; null bila bukan gambar yang sah. */
    public static function dekode(mixed $dataUri): ?string
    {
        if (! is_string($dataUri) || preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=\s]+)$#', $dataUri, $m) !== 1) {
            return null;
        }

        $isi = base64_decode($m[2], true);

        if ($isi === false || strlen($isi) > self::MAKS_BYTE || @getimagesizefromstring($isi) === false) {
            return null;
        }

        return $isi;
    }

    /**
     * Siapkan path dan tulis berkas SETELAH transaksi commit (D-010: dry_run tidak menulis berkas).
     */
    public static function simpanSetelahCommit(string $isi, string $folder = self::FOLDER): string
    {
        $path = $folder.'/'.now()->format('Y/m').'/'.Str::uuid().'.jpg';

        DB::afterCommit(fn () => Storage::disk(self::DISK)->put($path, $isi));

        return $path;
    }
}
