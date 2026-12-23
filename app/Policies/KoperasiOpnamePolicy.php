<?php

namespace App\Policies;

final class KoperasiOpnamePolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['koperasi.view', 'koperasi.opname', 'koperasi.opname_sahkan']];
    }
}
