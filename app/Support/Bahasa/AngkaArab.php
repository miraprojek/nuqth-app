<?php

namespace App\Support\Bahasa;

use App\Support\Dokumen\ArabPdf;

/** Angka Arab-Indic untuk rapor versi Arab (Tahap 12D-1): 79.72 → ٧٩٫٧٢. */
final class AngkaArab
{
    public static function dari(int|float|string|null $angka, ?int $desimal = null): string
    {
        if ($angka === null || $angka === '') {
            return '';
        }

        $teks = $desimal === null ? (string) $angka : number_format((float) $angka, $desimal, '.', '');

        return ArabPdf::angkaArab($teks);
    }
}
