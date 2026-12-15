<?php

namespace App\Policies;

final class BuktiTransferPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['pembayaran.view', 'pembayaran.verifikasi']];
    }
}
