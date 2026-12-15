<?php

namespace App\Actions\Absensi\Concerns;

use App\Enums\JenisPerangkat;
use App\Models\PerangkatAbsen;
use Illuminate\Support\Str;

/**
 * Token & kode aktivasi perangkat: dibuat acak, hanya hash-nya yang disimpan, tampil sekali (D-042).
 */
trait RahasiaPerangkat
{
    /** Masa berlaku tautan aktivasi kiosk. */
    protected const JAM_AKTIVASI = 24;

    /**
     * Isi rahasia baru: pembaca RFID → token Bearer; kiosk → kode aktivasi (token dibuat saat diaktifkan).
     *
     * @return array{nilai: array<string, mixed>, rahasia: array<string, string>}
     */
    protected function rahasiaBaru(JenisPerangkat $jenis): array
    {
        if ($jenis === JenisPerangkat::PembacaRfid) {
            $token = 'nqp_'.Str::random(40);

            return [
                'nilai' => ['token_hash' => PerangkatAbsen::hashToken($token), 'kode_aktivasi_hash' => null, 'kode_aktivasi_kedaluwarsa' => null],
                'rahasia' => ['token' => $token],
            ];
        }

        $kode = Str::random(32);

        return [
            'nilai' => [
                'token_hash' => null, // tablet lama otomatis keluar
                'kode_aktivasi_hash' => PerangkatAbsen::hashToken($kode),
                'kode_aktivasi_kedaluwarsa' => now()->addHours(self::JAM_AKTIVASI),
            ],
            'rahasia' => ['kode_aktivasi' => $kode, 'url_aktivasi' => route('kiosk.aktivasi', ['kode' => $kode])],
        ];
    }
}
