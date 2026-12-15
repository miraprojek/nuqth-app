<?php

namespace App\Policies;

final class TagihanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['tagihan.view', 'tagihan.kelola']];
    }
}
