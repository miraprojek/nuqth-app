<?php

namespace App\Policies;

final class PelanggaranPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['bk.view', 'bk.catat'], 'create' => 'bk.catat', 'update' => []];
    }
}
