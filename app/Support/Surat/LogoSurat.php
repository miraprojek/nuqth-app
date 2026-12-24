<?php

namespace App\Support\Surat;

use Illuminate\Support\Facades\Storage;

/** Berkas logo surat di disk privat, dinamai SHA-256 isinya dan tidak pernah ditimpa, supaya kop surat lama tetap sama (D-224). */
final class LogoSurat
{
    public const FOLDER = 'surat-logo';

    private const EKSTENSI = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

    /** Salin gambar ke arsip logo; null bila tidak ada atau bukan PNG/JPG. */
    public static function simpan(string $disk, ?string $path): ?string
    {
        if ($path === null || $path === '' || ! Storage::disk($disk)->exists($path)) {
            return null;
        }

        if ($disk === 'local' && preg_match('#^'.self::FOLDER.'/[0-9a-f]{64}\.(png|jpg)$#', $path) === 1) {
            return $path;
        }

        $isi = (string) Storage::disk($disk)->get($path);
        $ekstensi = self::EKSTENSI[(string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($isi)] ?? null;

        if ($ekstensi === null) {
            return null;
        }

        $tujuan = self::FOLDER.'/'.hash('sha256', $isi).'.'.$ekstensi;

        if (! Storage::disk('local')->exists($tujuan)) {
            Storage::disk('local')->put($tujuan, $isi);
        }

        return $tujuan;
    }

    public static function dataUri(?string $path): ?string
    {
        if ($path === null || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:image/'.(str_ends_with($path, '.png') ? 'png' : 'jpeg').';base64,'.base64_encode((string) Storage::disk('local')->get($path));
    }
}
