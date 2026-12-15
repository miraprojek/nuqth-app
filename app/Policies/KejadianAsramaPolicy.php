<?php

namespace App\Policies;

final class KejadianAsramaPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['asrama.view', 'asrama.kejadian'], 'create' => 'asrama.kejadian', 'update' => 'asrama.kejadian'];
    }
}
