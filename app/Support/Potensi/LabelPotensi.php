<?php

namespace App\Support\Potensi;

use App\Models\PotensiInstrumen;
use App\Models\PotensiKategori;
use Closure;

/** Label band yang layak dibaca santri dan wali. Untuk SQ, label terendah menjadi "Sedang Tumbuh" (§B4, D-198). */
final class LabelPotensi
{
    public const SQ_TERENDAH = 'Sedang Tumbuh';

    /** @return Closure(string): string */
    public static function peta(PotensiInstrumen $instrumen): Closure
    {
        $terendah = $instrumen->jenis_analisis === 'SQ' ? $instrumen->kategori()->orderBy('batas_atas')->value('label') : null;

        return fn (string $label): string => $terendah !== null && $label === $terendah ? self::SQ_TERENDAH : $label;
    }

    /** Band untuk skor total (rata-rata persen semua dimensi). */
    public static function total(PotensiInstrumen $instrumen, ?float $skor): string
    {
        $band = $instrumen->kategori()->whereNull('dimensi_kode')->orderBy('batas_atas')->get();

        return $skor === null ? '' : (string) ($band->first(fn (PotensiKategori $k): bool => $skor <= $k->batas_atas) ?? $band->last())?->label;
    }
}
