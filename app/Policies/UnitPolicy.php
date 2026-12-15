<?php

namespace App\Policies;

final class UnitPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'unit';
    }
}
