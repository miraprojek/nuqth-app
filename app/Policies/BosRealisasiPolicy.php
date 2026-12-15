<?php

namespace App\Policies;

final class BosRealisasiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['bos.view', 'bos.kelola']];
    }
}
