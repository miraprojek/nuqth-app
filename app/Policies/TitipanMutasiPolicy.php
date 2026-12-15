<?php

namespace App\Policies;

final class TitipanMutasiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['pembayaran.view', 'pembayaran.terima']];
    }
}
