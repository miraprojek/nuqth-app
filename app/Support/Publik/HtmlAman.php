<?php

namespace App\Support\Publik;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Penyaring HTML berita publik (allowlist) tanpa paket tambahan: hanya tag tipografi dasar & tautan http(s)/mailto.
 * Atribut lain, skrip, gaya, dan event handler dibuang (SPEC §14, OWASP XSS).
 */
final class HtmlAman
{
    private const TAG = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'a', 'hr'];

    private const BUANG_ISI = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'svg', 'math', 'form'];

    public static function bersihkan(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $lama = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div id="nq-akar">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($lama);

        $akar = $dom->getElementById('nq-akar');

        if ($akar === null) {
            return e(strip_tags($html));
        }

        self::saring($akar);

        $hasil = '';
        foreach (iterator_to_array($akar->childNodes) as $anak) {
            $hasil .= $dom->saveHTML($anak);
        }

        return trim($hasil);
    }

    private static function saring(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $anak) {
            if ($anak instanceof DOMElement) {
                $tag = strtolower($anak->tagName);

                if (in_array($tag, self::BUANG_ISI, true)) {
                    $node->removeChild($anak);

                    continue;
                }

                self::saring($anak);

                if (! in_array($tag, self::TAG, true)) {
                    // Buka bungkus: pertahankan isi teks, buang elemennya.
                    while ($anak->firstChild !== null) {
                        $node->insertBefore($anak->firstChild, $anak);
                    }
                    $node->removeChild($anak);

                    continue;
                }

                $href = $tag === 'a' ? trim($anak->getAttribute('href')) : '';
                foreach (iterator_to_array($anak->attributes ?? []) as $attr) {
                    $anak->removeAttribute($attr->nodeName);
                }

                if ($tag === 'a') {
                    if (preg_match('~^(https?://|mailto:)~i', $href) === 1) {
                        $anak->setAttribute('href', $href);
                        $anak->setAttribute('rel', 'noopener nofollow');
                    }
                }
            } elseif ($anak->nodeType === XML_COMMENT_NODE || $anak->nodeType === XML_PI_NODE) {
                $node->removeChild($anak);
            }
        }
    }
}
