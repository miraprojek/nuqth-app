<?php

namespace App\Policies;

final class ImunisasiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => 'uks.view', 'create' => 'uks.catat', 'update' => []];
    }
}
