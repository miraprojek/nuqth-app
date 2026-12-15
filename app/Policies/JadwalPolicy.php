<?php

namespace App\Policies;

final class JadwalPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'jadwal';
    }
}
