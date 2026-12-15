<?php

namespace App\Policies;

final class SurveiAmanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => 'bsan.view', 'create' => 'bsan.kelola', 'update' => 'bsan.kelola'];
    }
}
