<?php

namespace App\Policies;

final class WaliPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'wali';
    }
}
