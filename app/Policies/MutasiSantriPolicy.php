<?php

namespace App\Policies;

final class MutasiSantriPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'mutasi';
    }
}
