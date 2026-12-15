<?php

namespace App\Policies;

/** Akses baca NotifikasiOutbox (Fase 8); penulisan selalu lewat Action. */
final class NotifikasiOutboxPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['notifikasi.view', 'notifikasi.kelola']];
    }
}
