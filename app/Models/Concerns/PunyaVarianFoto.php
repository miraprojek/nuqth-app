<?php

namespace App\Models\Concerns;

use App\Support\Publik\AsetPublik;
use Illuminate\Database\Eloquent\Model;

/**
 * Akses URL varian foto (disk `public`) dengan cadangan berjenjang: varian → asli → aset demo lokal (D-117).
 * Kolom: foto_asli, foto_besar, foto_detail, foto_kartu, foto_kartu2x, foto_mini, warna_dominan.
 *
 * @mixin Model
 */
trait PunyaVarianFoto
{
    /** Kolom varian yang dikelola job OlahVarianGaleri. */
    public const KOLOM_VARIAN = ['foto_besar', 'foto_detail', 'foto_kartu', 'foto_kartu2x', 'foto_mini'];

    /** URL varian (besar|detail|kartu|kartu2x|mini); null bila tidak ada foto sama sekali. */
    public function urlFoto(string $varian = 'detail'): ?string
    {
        $urutan = match ($varian) {
            'besar' => ['foto_besar', 'foto_detail', 'foto_asli'],
            'kartu' => ['foto_kartu', 'foto_kartu2x', 'foto_detail', 'foto_asli'],
            'kartu2x' => ['foto_kartu2x', 'foto_detail', 'foto_kartu', 'foto_asli'],
            'mini' => ['foto_mini', 'foto_kartu', 'foto_detail', 'foto_asli'],
            default => ['foto_detail', 'foto_besar', 'foto_asli'],
        };

        foreach ($urutan as $kolom) {
            $path = $this->getAttribute($kolom);

            if (is_string($path) && $path !== '') {
                return AsetPublik::url($path);
            }
        }

        return null;
    }

    public function sudahDiolah(): bool
    {
        return filled($this->getAttribute('foto_kartu')) && filled($this->getAttribute('foto_detail'));
    }

    public function warnaLatar(): string
    {
        $warna = $this->getAttribute('warna_dominan');

        return is_string($warna) && preg_match('/^#[0-9A-Fa-f]{6}$/', $warna) === 1 ? $warna : '#1F3A33';
    }
}
