<?php

namespace App\Support\Ujian;

use App\Models\Kelas;
use App\Models\UjianEvent;

/** Nomor peserta dari pola event, mis. `{JENIS}{TA}{SMT}-{URUT:4}` → `PAS26271-0007`. */
final class NomorPeserta
{
    /** Penanda yang dikenal; `{URUT}` wajib agar nomor unik. */
    public const PENANDA = '/\{(JENIS|TA|SMT|UNIT|TINGKAT|URUT(?::[1-6])?)\}/';

    public static function sah(string $pola): bool
    {
        return preg_match('/\{URUT(?::[1-6])?\}/', $pola) === 1
            && preg_match('/^[A-Za-z0-9\-\/.]*$/', (string) preg_replace(self::PENANDA, '', $pola)) === 1;
    }

    public static function buat(UjianEvent $event, Kelas $kelas, int $urut): string
    {
        return (string) preg_replace_callback(self::PENANDA, fn (array $m): string => match (true) {
            $m[1] === 'JENIS' => strtoupper($event->jenis_ujian),
            $m[1] === 'TA' => (string) preg_replace('/\D*\d{2}(\d{2})\D+\d{2}(\d{2})\D*/', '$1$2', $event->tahunAjaran->nama),
            $m[1] === 'SMT' => (string) $event->semester->value,
            $m[1] === 'UNIT' => $event->unit->kode,
            $m[1] === 'TINGKAT' => (string) $kelas->tingkat,
            default => str_pad((string) $urut, (int) (explode(':', $m[1])[1] ?? 3), '0', STR_PAD_LEFT),
        }, $event->pola_no_peserta);
    }
}
