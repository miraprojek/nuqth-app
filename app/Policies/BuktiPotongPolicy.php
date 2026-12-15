<?php

namespace App\Policies;

final class BuktiPotongPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['pajak.view', 'pajak.kelola']];
    }
}
