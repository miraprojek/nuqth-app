<?php

namespace App\Policies;

final class GajiKomponenPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['gaji.view', 'gaji.kelola']];
    }
}
