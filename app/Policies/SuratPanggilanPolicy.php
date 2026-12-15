<?php

namespace App\Policies;

final class SuratPanggilanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => 'bk.view', 'create' => 'bk.surat', 'update' => 'bk.surat'];
    }
}
