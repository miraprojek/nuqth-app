<?php

namespace App\Policies;

final class OpnameKasPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['kas.view', 'kas.opname']];
    }
}
