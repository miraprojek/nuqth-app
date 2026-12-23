<?php

namespace App\Support\Dokumen;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Pemeriksaan berkas unggahan di disk privat (Tahap 12D-2): lokasi, ukuran, dan jenis asli dibaca dari isi berkas, bukan dari namanya. */
final class BerkasPrivat
{
    public const FOLDER = 'alumni-berkas';

    public const MIME = ['application/pdf', 'image/jpeg', 'image/png'];

    public const MAKS_KB = 8192;

    private const NAMA = ['application/pdf' => 'PDF', 'image/jpeg' => 'JPG', 'image/png' => 'PNG'];

    /**
     * @param  list<string>  $mime
     * @return array{path: string, mime: string, ukuran: int, sha256: string}
     *
     * @throws ValidationException
     */
    public static function periksa(string $path, string $folder = self::FOLDER, array $mime = self::MIME, int $maksKb = self::MAKS_KB, string $kunci = 'berkas_path'): array
    {
        $gagal = fn (string $pesan): ValidationException => ValidationException::withMessages([$kunci => $pesan]);
        $disk = Storage::disk('local');

        if (preg_match('#^'.preg_quote($folder, '#').'/[A-Za-z0-9._-]+$#', $path) !== 1 || str_contains($path, '..') || ! $disk->exists($path)) {
            throw $gagal('Berkas unggahan tidak ditemukan. Unggah ulang berkasnya.');
        }

        $ukuran = $disk->size($path);
        $asli = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($disk->path($path));

        if ($ukuran > $maksKb * 1024) {
            throw $gagal('Ukuran berkas maksimal '.intdiv($maksKb, 1024).' MB.');
        }

        if (! in_array($asli, $mime, true) || (str_starts_with($asli, 'image/') && @getimagesize($disk->path($path)) === false)) {
            throw $gagal('Isi berkas bukan '.collect($mime)->map(fn (string $m): string => self::NAMA[$m] ?? $m)->join(', ', count($mime) > 2 ? ', atau ' : ' atau ').' yang sah.');
        }

        return ['path' => $path, 'mime' => $asli, 'ukuran' => $ukuran, 'sha256' => (string) hash_file('sha256', $disk->path($path))];
    }
}
