<?php

namespace App\Policies;

final class UksPemeriksaanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => 'uks.view', 'create' => 'uks.catat', 'update' => []];
    }
}
