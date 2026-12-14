<?php

namespace App\Policies;

final class PrestasiSantriPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['bk.view', 'bk.catat', 'kesiswaan.view'], 'create' => 'bk.catat', 'update' => []];
    }
}
