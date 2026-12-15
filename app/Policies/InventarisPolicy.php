<?php

namespace App\Policies;

/** Akses baca Inventaris (Fase 8); penulisan selalu lewat Action. */
final class InventarisPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['sarpras.view', 'sarpras.kelola']];
    }
}
