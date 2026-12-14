<?php

namespace App\Policies;

final class BtqLevelPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['tahfidz.view', 'tahfidz.btq'], 'create' => 'tahfidz.btq', 'update' => 'tahfidz.btq'];
    }
}
