<?php

namespace App\Policies;

final class DonasiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['donasi.view', 'donasi.kelola']];
    }
}
