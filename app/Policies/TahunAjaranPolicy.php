<?php

namespace App\Policies;

final class TahunAjaranPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'tahun_ajaran';
    }
}
