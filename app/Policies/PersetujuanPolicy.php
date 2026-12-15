<?php

namespace App\Policies;

final class PersetujuanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['keuangan.persetujuan', 'pembatalan.setujui', 'keuangan.tutup_buku_setujui', 'pembatalan.ajukan', 'keuangan.view']];
    }
}
