<?php

namespace App\Policies;

final class PenjualanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['koperasi.view', 'koperasi.kelola', 'koperasi.kasir']];
    }
}
