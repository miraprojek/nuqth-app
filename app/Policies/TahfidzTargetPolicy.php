<?php

namespace App\Policies;

final class TahfidzTargetPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['tahfidz.view', 'tahfidz.target'], 'create' => 'tahfidz.target', 'update' => 'tahfidz.target'];
    }
}
