<?php

namespace App\Policies;

final class UksKunjunganPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => 'uks.view', 'create' => 'uks.catat', 'update' => 'uks.catat'];
    }
}
