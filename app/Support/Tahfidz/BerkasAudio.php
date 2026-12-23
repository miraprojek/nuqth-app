<?php

namespace App\Support\Tahfidz;

use App\Support\Dokumen\BerkasPrivat;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Berkas rekaman setoran (D-201): disk privat `local`, nama acak, jenis dibaca dari isinya.
 * `finfo` membaca rekaman browser sebagai `video/webm` atau `video/mp4`; keduanya diterima hanya bila tidak ada trek video.
 */
final class BerkasAudio
{
    public const FOLDER = 'setoran-audio';

    /** Jenis asli → jenis yang dikirim ke pemutar. */
    public const MIME = [
        'audio/mpeg' => 'audio/mpeg', 'audio/mp3' => 'audio/mpeg',
        'audio/mp4' => 'audio/mp4', 'audio/x-m4a' => 'audio/mp4', 'video/mp4' => 'audio/mp4',
        'audio/webm' => 'audio/webm', 'video/webm' => 'audio/webm',
        'audio/ogg' => 'audio/ogg', 'application/ogg' => 'audio/ogg',
        'audio/wav' => 'audio/wav', 'audio/x-wav' => 'audio/wav', 'audio/vnd.wave' => 'audio/wav',
    ];

    public const BITRATE = 40000;

    /** Perekam berhenti lewat timer, jadi durasi berkas boleh sedikit lewat. */
    private const TOLERANSI_DETIK = 10;

    /** Batas unggahan sementara Livewire. */
    private const MAKS_LIVEWIRE = 12 * 1048576;

    /**
     * Batas yang benar-benar berlaku: nilai terkecil dari pengaturan aplikasi, PHP, dan Livewire.
     * `rekam` = detik saat perekam berhenti sendiri, dengan cadangan 25% untuk bitrate yang tidak tepat.
     *
     * @return array{byte: int, detik: int, rekam: int}
     */
    public static function batas(): array
    {
        $byte = (int) min(max(1, (int) pengaturan('tahfidz.audio_maks_mb', 10)) * 1048576, UploadedFile::getMaxFilesize(), self::MAKS_LIVEWIRE);
        $detik = max(1, (int) pengaturan('tahfidz.audio_maks_menit', 5)) * 60;

        return ['byte' => $byte, 'detik' => $detik, 'rekam' => min($detik, intdiv($byte * 8, (int) (self::BITRATE * 1.25)))];
    }

    /** Pindahkan unggahan ke folder privat dengan nama acak; isinya baru diperiksa di Action. */
    /** @throws ValidationException */
    public static function simpanUnggahan(UploadedFile $berkas): string
    {
        $path = $berkas->storeAs(self::FOLDER, Str::random(40), 'local');

        return is_string($path) ? $path : throw ValidationException::withMessages(['path' => 'Rekaman gagal disimpan. Coba lagi.']);
    }

    /**
     * @return array{path: string, mime: string, ukuran: int, sha256: string, durasi: int|null}
     *
     * @throws ValidationException
     */
    public static function periksa(string $path, ?int $durasiPerekam): array
    {
        $gagal = fn (string $pesan): ValidationException => ValidationException::withMessages(['path' => $pesan]);
        $batas = self::batas();

        try {
            $b = BerkasPrivat::periksa($path, self::FOLDER, array_keys(self::MIME), intdiv($batas['byte'], 1024), 'path');
        } catch (ValidationException $e) {
            // Pesan BerkasPrivat ditulis untuk gambar dan PDF.
            throw str_contains($e->getMessage(), 'Isi berkas') ? $gagal('Isi berkas bukan rekaman suara MP3, M4A, OGG, WebM, atau WAV yang sah.') : $e;
        }

        $asli = Storage::disk('local')->path($path);
        $isi = (string) file_get_contents($asli);

        if (! self::hanyaAudio($isi, self::MIME[$b['mime']])) {
            throw $gagal('Berkas berisi video atau tidak memuat suara. Unggah rekaman suara saja.');
        }

        $durasi = self::MIME[$b['mime']] === 'audio/wav' ? self::durasiWav($isi) : $durasiPerekam;

        if ($durasi !== null && ($durasi < 1 || $durasi > $batas['detik'] + self::TOLERANSI_DETIK)) {
            throw $gagal('Durasi rekaman harus antara 1 detik dan '.intdiv($batas['detik'], 60).' menit.');
        }

        return [...$b, 'mime' => self::MIME[$b['mime']], 'durasi' => $durasi];
    }

    /** WebM: CodecID (elemen 0x86) `V_…` = trek video. MP4: kotak `hdlr` berjenis `vide`. Jenis lain sudah dipastikan `finfo`. */
    private static function hanyaAudio(string $isi, string $mime): bool
    {
        return match ($mime) {
            'audio/webm' => preg_match('/\x86[\x80-\xFF]V_[A-Z]/', $isi) !== 1 && preg_match('/\x86[\x80-\xFF]A_[A-Z]/', $isi) === 1,
            'audio/mp4' => preg_match('/hdlr.{8}vide/s', $isi) !== 1 && preg_match('/hdlr.{8}soun/s', $isi) === 1,
            default => true,
        };
    }

    /** Durasi WAV PCM dari potongan `fmt ` dan `data`; 0 bila susunannya rusak. */
    private static function durasiWav(string $isi): int
    {
        $laju = 0;

        for ($i = 12; $i + 8 <= strlen($isi);) {
            $jenis = substr($isi, $i, 4);
            $panjang = (int) unpack('V', $isi, $i + 4)[1];

            if ($jenis === 'fmt ' && $i + 20 <= strlen($isi)) {
                $laju = (int) unpack('V', $isi, $i + 16)[1];
            } elseif ($jenis === 'data') {
                return $laju > 0 ? (int) ceil(min($panjang, strlen($isi) - $i - 8) / $laju) : 0;
            }

            $i += 8 + $panjang + ($panjang % 2);
        }

        return 0;
    }
}
