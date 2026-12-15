<?php

namespace App\Policies;

final class PaymentInvoicePolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['pembayaran.view', 'pembayaran.terima']];
    }
}
