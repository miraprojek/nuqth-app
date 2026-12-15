<?php

namespace App\Policies;

final class TagihanJenisPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['tagihan.view', 'tagihan.kelola'], 'create' => 'tagihan.kelola', 'update' => 'tagihan.kelola'];
    }
}
