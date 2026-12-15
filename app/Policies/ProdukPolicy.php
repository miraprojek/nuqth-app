<?php

namespace App\Policies;

final class ProdukPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['koperasi.view', 'koperasi.kelola']];
    }
}
