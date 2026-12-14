<?php

namespace App\Policies;

final class KamarPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => 'asrama.view', 'create' => 'asrama.kelola', 'update' => 'asrama.kelola'];
    }
}
