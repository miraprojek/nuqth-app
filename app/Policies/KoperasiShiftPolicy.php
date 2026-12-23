<?php

namespace App\Policies;

final class KoperasiShiftPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['koperasi.view', 'koperasi.kasir', 'koperasi.shift_verifikasi']];
    }
}
