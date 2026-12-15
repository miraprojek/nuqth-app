<?php

namespace App\Policies;

final class KonselingPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['konseling.view', 'konseling.catat'], 'create' => 'konseling.catat', 'update' => []];
    }
}
