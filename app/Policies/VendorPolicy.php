<?php

namespace App\Policies;

final class VendorPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['keuangan.view', 'keuangan.akun', 'kas.catat'], 'create' => 'keuangan.akun', 'update' => 'keuangan.akun'];
    }
}
