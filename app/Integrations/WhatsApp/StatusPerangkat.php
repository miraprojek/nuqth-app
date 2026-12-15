<?php

namespace App\Integrations\WhatsApp;

final readonly class StatusPerangkat
{
    public function __construct(public bool $terhubung, public string $keterangan) {}
}
