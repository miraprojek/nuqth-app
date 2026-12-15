<?php

namespace App\Policies;

final class KalenderEventPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'kalender';
    }
}
