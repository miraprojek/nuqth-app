<?php

namespace App\Policies;

final class KelasPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'kelas';
    }
}
