<?php

namespace App\Policies;

final class TopupRequestPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['koperasi.topup_verifikasi', 'koperasi.kelola']];
    }
}
