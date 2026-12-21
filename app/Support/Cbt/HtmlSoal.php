<?php

namespace App\Support\Cbt;

use App\Models\SoalGambar;
use App\Support\Akademik\TeksSoal;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use Illuminate\Support\HtmlString;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * HTML soal CBT. Disimpan bersih (daftar elemen yang diizinkan, tanpa style/class/skrip, gambar hanya sebagai
 * `data-id`), lalu ditampilkan dengan URL gambar bertanda tangan, Arab RTL, dan rumus MathML.
 */
final class HtmlSoal
{
    private const ELEMEN = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'ul', 'ol', 'li', 'blockquote', 'table', 'thead', 'tbody', 'tr'];

    /** @param  list<int>  $gambarSah  id gambar milik bank ini; gambar lain dibuang */
    public static function bersih(?string $html, array $gambarSah = []): string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return '';
        }

        $atur = (new HtmlSanitizerConfig)->withMaxInputLength(60_000);

        foreach (self::ELEMEN as $elemen) {
            $atur = $atur->allowElement($elemen);
        }

        $atur = $atur->allowElement('td', ['colspan', 'rowspan'])->allowElement('th', ['colspan', 'rowspan'])
            ->allowElement('img', ['data-id', 'alt'])->blockElement('div')->blockElement('span')->blockElement('a')
            ->blockElement('h1')->blockElement('h2')->blockElement('h3');
        $html = (new HtmlSanitizer($atur))->sanitize($html);

        return trim((string) preg_replace_callback('/<img\b[^>]*>/i', function (array $m) use ($gambarSah): string {
            $id = preg_match('/data-id="(\d+)"/', $m[0], $id) === 1 ? (int) $id[1] : 0;
            $alt = preg_match('/alt="([^"]*)"/', $m[0], $a) === 1 ? $a[1] : '';

            return in_array($id, $gambarSah, true) ? '<img data-id="'.$id.'" alt="'.$alt.'">' : '';
        }, $html));
    }

    /** Teks biasa (impor, soal lama, kolom isian) menjadi HTML aman. */
    public static function dariTeks(?string $teks): string
    {
        $teks = trim((string) $teks);

        return $teks === '' ? '' : '<p>'.nl2br(e($teks), false).'</p>';
    }

    /** Kebalikan `dariTeks()` untuk kolom isian teks. */
    public static function keTeks(?string $html): string
    {
        $html = (string) preg_replace(['/<br\s*\/?>\R?/i', '/<\/(p|li|tr|blockquote)>\s*(?=<)/i'], "\n", (string) $html);

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function kosong(?string $html): bool
    {
        return self::keTeks($html) === '' && ! str_contains((string) $html, '<img ');
    }

    /** @return list<int> */
    public static function gambarIds(string $html): array
    {
        preg_match_all('/data-id="(\d+)"/', $html, $m);

        return array_values(array_unique(array_map(intval(...), $m[1])));
    }

    /** @param  array<int, int>  $peta  id gambar lama => baru (duplikat bank) */
    public static function gantiGambar(?string $html, array $peta): ?string
    {
        return $html === null ? null : (string) preg_replace_callback('/data-id="(\d+)"/', fn (array $m): string => 'data-id="'.($peta[(int) $m[1]] ?? $m[1]).'"', $html);
    }

    /**
     * Siap tampil. Gambar masih berupa penanda `data-id` bila $pakaiGambar false (untuk disimpan di cache);
     * panggil `pasangGambar()` saat dikirim agar tanda tangan URL-nya segar.
     */
    public static function tampil(?string $html, string $arah = 'auto', bool $pakaiGambar = true): HtmlString
    {
        if ($html === null || $html === '') {
            return new HtmlString('');
        }

        $dok = HTMLDocument::createFromString('<!DOCTYPE html><meta charset="utf-8"><body>'.$html.'</body>', LIBXML_NOERROR);
        $badan = $dok->body;

        if ($badan === null) {
            return new HtmlString('');
        }

        foreach ($badan->querySelectorAll('p, li, td, th, blockquote') as $blok) {
            /** @var Element $blok */
            $rtl = $arah === 'rtl' || ($arah === 'auto' && TeksSoal::dominanArab($blok->textContent));
            $blok->setAttribute('dir', $rtl ? 'rtl' : ($arah === 'ltr' ? 'ltr' : 'auto'));
        }

        self::olahTeks($badan);
        $hasil = $badan->innerHTML;

        return new HtmlString($pakaiGambar ? self::pasangGambar($hasil) : $hasil);
    }

    public static function pasangGambar(string $html): string
    {
        return (string) preg_replace_callback('/<img data-id="(\d+)"/', fn (array $m): string => '<img loading="lazy" class="nq-soal-gambar" src="'.e(SoalGambar::url((int) $m[1])).'"', $html);
    }

    /** Arab & rumus hanya diolah pada simpul teks, jadi tag dan atribut tidak pernah tersentuh. */
    private static function olahTeks(Node $simpul): void
    {
        foreach (iterator_to_array($simpul->childNodes) as $anak) {
            if (! $anak instanceof Text) {
                self::olahTeks($anak);

                continue;
            }

            $teks = $anak->textContent;

            if (trim((string) $teks) === '' || (! TeksSoal::adaArab($teks) && ! str_contains((string) $teks, '$'))) {
                continue;
            }

            $wadah = $anak->ownerDocument?->createElement('span');
            $wadah->innerHTML = (string) TeksSoal::html($teks);
            $anak->replaceWith(...iterator_to_array($wadah->childNodes));
        }
    }
}
