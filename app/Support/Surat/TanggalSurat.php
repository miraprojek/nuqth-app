<?php

namespace App\Support\Surat;

use App\Support\Waktu\Hijriah;
use Illuminate\Support\Carbon;

/**
 * Tanggal ganda Masehi dan Hijriah di surat resmi (D-225). Satu koreksi berlaku untuk semua tanggal di satu surat,
 * jadi tanggal surat dan tenggatnya tidak pernah saling bertentangan. Rapor dan ijazah tidak memakai koreksi ini.
 */
final class TanggalSurat
{
    public static function koreksi(?int $koreksi): int
    {
        return $koreksi ?? (int) pengaturan('surat.koreksi_hijriah', 1);
    }

    /** @return array{iso: string, masehi: string, hijriah: string} */
    public static function ganda(Carbon|string $tanggal, ?int $koreksi): array
    {
        $t = Carbon::parse($tanggal)->startOfDay();

        return ['iso' => $t->toDateString(), 'masehi' => $t->translatedFormat('j F Y'), 'hijriah' => Hijriah::dari($t->copy()->addDays(self::koreksi($koreksi)))['teks']];
    }

    public static function teks(Carbon|string $tanggal, ?int $koreksi): string
    {
        $g = self::ganda($tanggal, $koreksi);

        return "{$g['masehi']} M / {$g['hijriah']}";
    }
}
