<?php

namespace App\Policies;

final class JurnalPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['keuangan.view', 'keuangan.jurnal']];
    }
}
