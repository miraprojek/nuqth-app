<?php

namespace App\Policies;

final class LaporanPerundunganPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => 'bsan.view', 'create' => [], 'update' => 'bsan.kelola'];
    }
}
