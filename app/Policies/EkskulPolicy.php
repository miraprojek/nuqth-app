<?php

namespace App\Policies;

final class EkskulPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['ekskul.view', 'ekskul.presensi'], 'create' => 'ekskul.kelola', 'update' => 'ekskul.kelola'];
    }
}
