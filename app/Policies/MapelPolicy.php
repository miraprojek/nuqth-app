<?php

namespace App\Policies;

final class MapelPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'mapel';
    }
}
