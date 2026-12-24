<?php

namespace App\Policies;

final class KoperasiShuPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['keuangan.laporan', 'koperasi.shu_susun', 'koperasi.shu_sahkan']];
    }
}
