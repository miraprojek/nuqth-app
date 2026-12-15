<?php

namespace App\Policies;

final class RekonsiliasiBankPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['kas.view', 'kas.opname']];
    }
}
