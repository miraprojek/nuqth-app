<?php

namespace App\Policies;

final class UtangPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['utang.view', 'utang.kelola', 'utang.bayar']];
    }
}
