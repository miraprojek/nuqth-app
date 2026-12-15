<?php

namespace App\Policies;

final class AsetTetapPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['aset.view', 'aset.kelola']];
    }
}
