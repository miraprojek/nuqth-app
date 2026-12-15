<?php

namespace App\Policies;

final class PembayaranPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['pembayaran.view', 'pembayaran.terima']];
    }
}
