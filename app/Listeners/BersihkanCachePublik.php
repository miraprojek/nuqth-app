<?php

namespace App\Listeners;

use App\Events\ActionBerhasil;
use App\Queries\Publik\BerandaPublik;

/** Menaikkan versi cache Portal Publik saat konten publik berubah (D-117): Galeri, berita, gelombang/jalur SPMB. */
final class BersihkanCachePublik
{
    public function handle(ActionBerhasil $event): void
    {
        if (str_starts_with($event->actionKey, 'cms.') || in_array($event->actionKey, ['spmb.simpan_gelombang', 'spmb.simpan_jalur'], true)) {
            BerandaPublik::lupakan();
        }
    }
}
