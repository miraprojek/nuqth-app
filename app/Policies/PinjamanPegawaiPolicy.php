<?php

namespace App\Policies;

final class PinjamanPegawaiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['gaji.pinjaman', 'gaji.view']];
    }
}
