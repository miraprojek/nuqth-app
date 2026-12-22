<?php

namespace App\Support\Dokumen;

/** Label nomor pegawai di dokumen; awalan tidak digandakan bila data sudah memuatnya (NIY-0006 tetap NIY-0006). */
final class NomorPegawai
{
    public static function label(?string $nomor, string $awalan = 'NIY'): string
    {
        $nomor = trim((string) $nomor);

        return $nomor === '' || preg_match('/^(NIY|NIP|NUPTK)[\s.:\-]/i', $nomor) === 1 ? $nomor : "{$awalan}. {$nomor}";
    }
}
