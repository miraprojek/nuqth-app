<?php

namespace App\Policies;

/** Akses baca arsip ijazah (Tahap 12D-2); penulisan selalu lewat Action. */
final class IjazahPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => 'ijazah.view'];
    }
}
