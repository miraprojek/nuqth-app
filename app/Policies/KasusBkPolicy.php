<?php

namespace App\Policies;

final class KasusBkPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['bk.view', 'bk.kasus'], 'create' => 'bk.kasus', 'update' => 'bk.kasus'];
    }
}
