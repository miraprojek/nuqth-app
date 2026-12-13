<?php

namespace App\Policies;

final class PegawaiPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'pegawai';
    }
}
