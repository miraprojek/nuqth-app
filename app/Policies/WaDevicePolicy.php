<?php

namespace App\Policies;

/** Akses baca WaDevice (Fase 8); penulisan selalu lewat Action. */
final class WaDevicePolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['notifikasi.kelola']];
    }
}
