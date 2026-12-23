<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Masking data pribadi sebelum dicatat/ditampilkan (SPEC §2 prinsip 7, §13.8).
 */
final class Masker
{
    public const HIDDEN = '[disembunyikan]';

    /** Kunci yang nilainya tidak pernah boleh dicatat (cocok persis). */
    private const SECRET_KEYS = ['nik', 'nik_hash', 'otp', 'pin', 'pin_belanja', 'pin_baru', 'pin_baru_confirmation', 'pin_hash', 'kode_otp', 'rekening', 'nomor_rekening', 'catatan_kesehatan_terbatas',
        // Biometrik & foto bukti mentah (Fase 3B): tidak pernah masuk audit/log.
        'embedding', 'sampel', 'vector', 'foto', 'kode_aktivasi',
        // Kode akses peserta CBT (Fase 4).
        'kode_akses', 'qr_acak',
        // Bank soal CBT (Tahap 12C-1): kunci jawaban & isi berkas impor/gambar.
        'kunci_json', 'baris_soal', 'berkas_gambar', 'resume_key', 'jawaban_peserta',
        // Pembinaan (Fase 5): rincian kesehatan, isi laporan perundungan & identitas pelapor (D-068, D-070).
        'keluhan', 'obat', 'tindakan_medis', 'catatan_medis', 'korban', 'terlapor', 'isi_laporan',
        'pelapor_nama', 'pelapor_kontak', 'tanggapan_laporan',
        // E-voting (Fase 8, D-098): pilihan & kode pemilih tidak pernah masuk audit agar suara tidak terkait ke pemilih.
        'evoting_kandidat_id', 'kode_pemilih',
        // Hasil IQ dari psikolog (12E-2, D-196): input Action ikut tersimpan di audit, jadi nilainya harus disembunyikan di sini.
        'skor_iq', 'klasifikasi_iq', 'aspek_iq', 'rekomendasi_psikolog', 'baris_iq'];

    /** Bagian nama kunci yang menandakan rahasia. */
    private const SECRET_FRAGMENTS = ['password', 'sandi', 'token', 'secret', 'api_key', 'recovery_code', 'rahasia'];

    /** Bagian nama kunci yang menandakan nomor HP. */
    private const PHONE_FRAGMENTS = ['phone', 'hp', 'telepon', 'whatsapp', 'wa_number'];

    /**
     * 081234567890 → 0812*****890 (4 digit awal + 3 digit akhir terlihat).
     */
    public static function phone(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return $phone;
        }

        $length = mb_strlen($phone);

        if ($length <= 7) {
            return str_repeat('*', $length);
        }

        return mb_substr($phone, 0, 4).str_repeat('*', $length - 7).mb_substr($phone, -3);
    }

    /** Nama untuk halaman publik: kata pertama utuh, sisanya inisial ("Ahmad Fauzi Rahman" → "Ahmad F••• R•••"). */
    public static function nama(string $nama): string
    {
        $kata = preg_split('/\s+/u', trim($nama), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $depan = array_shift($kata) ?? '';

        return implode(' ', [$depan, ...array_map(fn (string $k): string => mb_substr($k, 0, 1).'•••', $kata)]);
    }

    /**
     * Buang rahasia dan masking nomor HP secara rekursif.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public static function payload(array $payload): array
    {
        $masked = [];

        foreach ($payload as $key => $value) {
            // Kunci flatten seperti "pondok.telepon" dinilai dari segmen terakhirnya.
            $name = strtolower(Str::afterLast((string) $key, '.'));

            if (self::isSecret($name)) {
                $masked[$key] = self::HIDDEN;
            } elseif (is_array($value)) {
                $masked[$key] = self::payload($value);
            } elseif (is_string($value) && self::isPhone($name)) {
                $masked[$key] = self::phone($value);
            } else {
                $masked[$key] = $value;
            }
        }

        return $masked;
    }

    private static function isSecret(string $key): bool
    {
        if (in_array($key, self::SECRET_KEYS, true)) {
            return true;
        }

        foreach (self::SECRET_FRAGMENTS as $fragment) {
            if (str_contains($key, $fragment)) {
                return true;
            }
        }

        return false;
    }

    private static function isPhone(string $key): bool
    {
        if (str_contains($key, 'phone')) {
            return true;
        }

        foreach (self::PHONE_FRAGMENTS as $fragment) {
            if ($key === $fragment || str_starts_with($key, $fragment.'_') || str_ends_with($key, '_'.$fragment)) {
                return true;
            }
        }

        return false;
    }
}
