<?php

namespace App\Policies;

final class KasTransaksiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['kas.view', 'kas.catat']];
    }
}
