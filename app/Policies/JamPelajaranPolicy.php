<?php

namespace App\Policies;

final class JamPelajaranPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'jadwal';
    }
}
