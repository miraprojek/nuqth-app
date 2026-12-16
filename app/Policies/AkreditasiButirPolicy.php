<?php

namespace App\Policies;

/** Akses baca AkreditasiButir (Fase 9); penulisan selalu lewat Action. */
final class AkreditasiButirPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['mutu.akreditasi', 'mutu.view']];
    }
}
