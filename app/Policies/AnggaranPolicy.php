<?php

namespace App\Policies;

final class AnggaranPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['anggaran.view', 'anggaran.kelola', 'anggaran.sahkan']];
    }
}
