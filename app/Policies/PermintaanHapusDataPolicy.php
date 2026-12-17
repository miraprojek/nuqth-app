<?php

namespace App\Policies;

/** Akses baca permintaan hapus data (Fase 10); penanganan lewat Action TanganiHapusData. */
final class PermintaanHapusDataPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['cms.privasi', 'cms.view']];
    }
}
