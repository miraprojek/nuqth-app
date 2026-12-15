<?php

namespace App\Policies;

final class KategoriPoinPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['bk.view', 'bk.kategori'], 'create' => 'bk.kategori', 'update' => 'bk.kategori'];
    }
}
