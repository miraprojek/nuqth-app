<?php

namespace App\Integrations\Payment;

use Illuminate\Support\Carbon;

final readonly class HasilInvoice
{
    public function __construct(
        public string $ref,
        public ?string $url = null,
        public ?string $vaNumber = null,
        public ?string $qrString = null,
        public ?Carbon $kedaluwarsa = null,
    ) {}
}
