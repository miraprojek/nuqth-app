<?php

namespace App\Policies;

final class TabunganMutasiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['tabungan.view', 'tabungan.kelola']];
    }
}
