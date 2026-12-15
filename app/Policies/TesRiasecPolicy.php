<?php

namespace App\Policies;

final class TesRiasecPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['bk.view', 'bk.karier'], 'create' => 'bk.karier', 'update' => []];
    }
}
