<?php

namespace App\Policies;

final class AkunPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['keuangan.view', 'keuangan.akun'], 'create' => 'keuangan.akun', 'update' => 'keuangan.akun'];
    }
}
