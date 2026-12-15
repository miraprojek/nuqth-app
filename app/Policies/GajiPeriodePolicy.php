<?php

namespace App\Policies;

final class GajiPeriodePolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['gaji.view', 'gaji.kelola', 'gaji.posting']];
    }
}
