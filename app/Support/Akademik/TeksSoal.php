<?php

namespace App\Support\Akademik;

use Illuminate\Support\HtmlString;

/**
 * Tampilan teks soal/opsi yang aman: di-escape, baris baru dipertahankan, rumus `$…$` (inline) dan
 * `$$…$$` (blok) menjadi MathML, dan setiap rangkaian huruf Arab dibungkus `<span dir="rtl" lang="ar">`
 * (font Amiri, line-height 2, ≥ 20 px — SPEC §15A.4). Paragraf yang mayoritas Arab diberi `dir="rtl"`.
 */
final class TeksSoal
{
    /** Huruf Arab (termasuk bentuk presentasi) tanpa angka/tanda baca. */
    private const HURUF = '\x{0600}-\x{0605}\x{0608}\x{060B}\x{060E}-\x{061A}\x{061C}-\x{064A}\x{064B}-\x{065F}\x{066E}-\x{06D5}\x{06D6}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFC}';

    public static function html(?string $teks): HtmlString
    {
        $teks = (string) $teks;

        if ($teks === '') {
            return new HtmlString('');
        }

        $bagian = preg_split('/(\$\$.+?\$\$|\$[^$\n]+?\$)/us', $teks, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $html = '';

        foreach ($bagian as $b) {
            if (str_starts_with($b, '$$') && str_ends_with($b, '$$') && strlen($b) > 4) {
                $html .= Rumus::keMathml(substr($b, 2, -2), blok: true);
            } elseif (str_starts_with($b, '$') && str_ends_with($b, '$') && strlen($b) > 2) {
                $html .= Rumus::keMathml(substr($b, 1, -1));
            } else {
                $html .= self::bungkusArab(nl2br(e($b), false));
            }
        }

        return new HtmlString($html);
    }

    /** Teks didominasi huruf Arab (untuk arah paragraf). */
    public static function dominanArab(?string $teks): bool
    {
        $teks = (string) preg_replace('/\$[^$]*\$/u', '', (string) $teks);
        $arab = preg_match_all('/['.self::HURUF.']/u', $teks);
        $latin = preg_match_all('/[A-Za-z]/', $teks);

        return $arab > 0 && $arab >= $latin;
    }

    public static function adaArab(?string $teks): bool
    {
        return preg_match('/['.self::HURUF.']/u', (string) $teks) === 1;
    }

    /** Atribut arah untuk elemen pembungkus. */
    public static function arah(?string $teks): string
    {
        return self::dominanArab($teks) ? 'rtl' : 'auto';
    }

    private static function bungkusArab(string $html): string
    {
        // Rangkaian: huruf Arab, boleh diselingi spasi/angka/tanda baca, diawali & diakhiri huruf Arab.
        $pola = '/['.self::HURUF.'](?:[\s\x{060C}\x{061B}\x{061F}\x{066A}-\x{066D}0-9\x{0660}-\x{0669}.,:;!?()«»\-–]*['.self::HURUF.'])*/u';

        return (string) preg_replace_callback($pola, fn (array $m): string => '<span dir="rtl" lang="ar" class="nq-arab">'.$m[0].'</span>', $html);
    }
}
