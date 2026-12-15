<?php

namespace App\Policies;

final class OutletPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['koperasi.view', 'koperasi.kelola']];
    }
}
