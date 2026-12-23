<?php

namespace App\Policies;

final class KoperasiPoPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['koperasi.view', 'koperasi.po', 'koperasi.po_setujui']];
    }
}
