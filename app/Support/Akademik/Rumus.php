<?php

namespace App\Support\Akademik;

/**
 * Rumus di soal: subset LaTeX → MathML bawaan peramban (D-059, tanpa pustaka JS).
 *
 * Didukung: angka, huruf (variabel), operator, ^ dan _ (dengan/atau tanpa kurung kurawal), \frac{a}{b},
 * \sqrt{x}, \sqrt[n]{x}, \text{…}, \left/\right (diabaikan), huruf Yunani umum, dan simbol
 * \times \div \pm \cdot \le \ge \neq \approx \infty \degree \sum \int \to \rightarrow.
 * Perintah yang tidak dikenal ditampilkan sebagai teks apa adanya. Semua keluaran di-escape.
 */
final class Rumus
{
    private const SIMBOL = [
        'times' => '×', 'div' => '÷', 'pm' => '±', 'mp' => '∓', 'cdot' => '·', 'le' => '≤', 'leq' => '≤', 'ge' => '≥', 'geq' => '≥',
        'neq' => '≠', 'ne' => '≠', 'approx' => '≈', 'infty' => '∞', 'degree' => '°', 'circ' => '°', 'to' => '→', 'rightarrow' => '→',
        'leftarrow' => '←', 'Rightarrow' => '⇒', 'sum' => '∑', 'int' => '∫', 'prod' => '∏', 'partial' => '∂', 'in' => '∈',
        'angle' => '∠', 'perp' => '⊥', 'parallel' => '∥', 'percent' => '%', 'ldots' => '…', 'cdots' => '⋯',
    ];

    private const YUNANI = [
        'alpha' => 'α', 'beta' => 'β', 'gamma' => 'γ', 'delta' => 'δ', 'epsilon' => 'ε', 'theta' => 'θ', 'lambda' => 'λ',
        'mu' => 'μ', 'pi' => 'π', 'rho' => 'ρ', 'sigma' => 'σ', 'tau' => 'τ', 'phi' => 'φ', 'omega' => 'ω',
        'Gamma' => 'Γ', 'Delta' => 'Δ', 'Theta' => 'Θ', 'Lambda' => 'Λ', 'Sigma' => 'Σ', 'Phi' => 'Φ', 'Omega' => 'Ω',
    ];

    private string $src = '';

    private int $pos = 0;

    public static function keMathml(string $latex, bool $blok = false): string
    {
        $p = new self;
        $p->src = $latex;
        $p->pos = 0;
        $isi = $p->urutan(null);
        $tex = htmlspecialchars($latex, ENT_QUOTES | ENT_XML1, 'UTF-8');

        return '<math xmlns="http://www.w3.org/1998/Math/MathML" display="'.($blok ? 'block' : 'inline').'">'
            .'<semantics><mrow>'.$isi.'</mrow><annotation encoding="application/x-tex">'.$tex.'</annotation></semantics></math>';
    }

    /** Urutan atom sampai penutup ($akhir) atau habis. */
    private function urutan(?string $akhir): string
    {
        $out = '';

        while ($this->pos < strlen($this->src)) {
            $c = $this->src[$this->pos];

            if ($akhir !== null && $c === $akhir) {
                $this->pos++;

                return $out;
            }

            $atom = $this->atom();

            if ($atom === null) {
                continue;
            }

            $out .= $this->skrip($atom);
        }

        return $out;
    }

    /** Tempelkan ^ dan _ setelah atom. */
    private function skrip(string $dasar): string
    {
        $atas = null;
        $bawah = null;

        for ($i = 0; $i < 2; $i++) {
            $this->lewatiSpasi();
            $c = $this->src[$this->pos] ?? '';

            if ($c === '^' && $atas === null) {
                $this->pos++;
                $atas = $this->argumen();
            } elseif ($c === '_' && $bawah === null) {
                $this->pos++;
                $bawah = $this->argumen();
            }
        }

        return match (true) {
            $atas !== null && $bawah !== null => "<msubsup>{$dasar}<mrow>{$bawah}</mrow><mrow>{$atas}</mrow></msubsup>",
            $atas !== null => "<msup>{$dasar}<mrow>{$atas}</mrow></msup>",
            $bawah !== null => "<msub>{$dasar}<mrow>{$bawah}</mrow></msub>",
            default => $dasar,
        };
    }

    /** Argumen {…} atau satu atom. */
    private function argumen(): string
    {
        $this->lewatiSpasi();

        if (($this->src[$this->pos] ?? '') === '{') {
            $this->pos++;

            return $this->urutan('}');
        }

        return $this->atom() ?? '';
    }

    private function atom(): ?string
    {
        $c = $this->src[$this->pos];

        if ($c === ' ' || $c === "\t" || $c === "\n") {
            $this->pos++;

            return null;
        }

        if ($c === '{') {
            $this->pos++;

            return '<mrow>'.$this->urutan('}').'</mrow>';
        }

        if ($c === '}') {
            $this->pos++; // kurung tutup tanpa pasangan: abaikan

            return null;
        }

        if ($c === '\\') {
            return $this->perintah();
        }

        if (preg_match('/\G\d+(?:[.,]\d+)?/', $this->src, $m, 0, $this->pos) === 1) {
            $this->pos += strlen($m[0]);

            return '<mn>'.self::e($m[0]).'</mn>';
        }

        if (preg_match('/\G[A-Za-z]/', $this->src, $m, 0, $this->pos) === 1) {
            $this->pos++;

            return '<mi>'.self::e($m[0]).'</mi>';
        }

        // Satu karakter UTF-8 lain (operator, kurung, huruf non-Latin).
        preg_match('/\G./us', $this->src, $m, 0, $this->pos);
        $karakter = $m[0] ?? $c;
        $this->pos += strlen($karakter);

        return '<mo>'.self::e($karakter === '*' ? '·' : ($karakter === '-' ? '−' : $karakter)).'</mo>';
    }

    private function perintah(): string
    {
        $this->pos++; // "\"

        if (preg_match('/\G[A-Za-z]+/', $this->src, $m, 0, $this->pos) !== 1) {
            $c = $this->src[$this->pos] ?? '';
            $this->pos++;

            return match ($c) {
                ',', ';', ' ', '!' => '<mspace width="0.2em"/>',
                '{', '}', '%', '$', '#', '&', '_' => '<mo>'.self::e($c).'</mo>',
                '\\' => '<mspace linebreak="newline"/>',
                default => '<mo>'.self::e($c).'</mo>',
            };
        }

        $nama = $m[0];
        $this->pos += strlen($nama);

        return match (true) {
            $nama === 'frac' || $nama === 'dfrac' || $nama === 'tfrac' => '<mfrac><mrow>'.$this->argumen().'</mrow><mrow>'.$this->argumen().'</mrow></mfrac>',
            $nama === 'sqrt' => $this->akar(),
            $nama === 'text' || $nama === 'mathrm' => '<mtext>'.self::e($this->teksMentah()).'</mtext>',
            $nama === 'left' || $nama === 'right' => '',
            isset(self::YUNANI[$nama]) => '<mi>'.self::YUNANI[$nama].'</mi>',
            isset(self::SIMBOL[$nama]) => '<mo>'.self::SIMBOL[$nama].'</mo>',
            default => '<mtext>'.self::e('\\'.$nama).'</mtext>',
        };
    }

    private function akar(): string
    {
        $this->lewatiSpasi();

        if (($this->src[$this->pos] ?? '') === '[') {
            $this->pos++;
            $derajat = $this->urutan(']');

            return '<mroot><mrow>'.$this->argumen().'</mrow><mrow>'.$derajat.'</mrow></mroot>';
        }

        return '<msqrt>'.$this->argumen().'</msqrt>';
    }

    private function teksMentah(): string
    {
        $this->lewatiSpasi();

        if (($this->src[$this->pos] ?? '') !== '{') {
            return '';
        }

        $tutup = strpos($this->src, '}', $this->pos);
        $tutup = $tutup === false ? strlen($this->src) : $tutup;
        $teks = substr($this->src, $this->pos + 1, $tutup - $this->pos - 1);
        $this->pos = min(strlen($this->src), $tutup + 1);

        return $teks;
    }

    private function lewatiSpasi(): void
    {
        while (($this->src[$this->pos] ?? '') === ' ') {
            $this->pos++;
        }
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
