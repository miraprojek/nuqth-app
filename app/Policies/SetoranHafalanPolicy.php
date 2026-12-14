<?php

namespace App\Policies;

final class SetoranHafalanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['tahfidz.view', 'tahfidz.setoran'], 'create' => 'tahfidz.setoran', 'update' => []];
    }
}
