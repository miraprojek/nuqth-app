<?php

namespace App\Policies;

final class RuangPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'ruang';
    }
}
