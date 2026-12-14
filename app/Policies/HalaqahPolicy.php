<?php

namespace App\Policies;

final class HalaqahPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['tahfidz.view', 'tahfidz.halaqah'], 'create' => 'tahfidz.halaqah', 'update' => 'tahfidz.halaqah'];
    }
}
