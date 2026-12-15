<?php

namespace App\Policies;

final class CutiPengajuanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['cuti.view', 'cuti.ajukan', 'cuti.setujui', 'cuti.kelola']];
    }
}
