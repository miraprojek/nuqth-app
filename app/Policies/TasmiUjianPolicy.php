<?php

namespace App\Policies;

final class TasmiUjianPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['tahfidz.view', 'tahfidz.tasmi'], 'create' => 'tahfidz.tasmi', 'update' => []];
    }
}
