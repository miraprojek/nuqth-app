<?php

namespace App\Policies;

final class AmbangPoinPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['bk.view', 'bk.kategori'], 'create' => 'bk.kategori', 'update' => 'bk.kategori'];
    }
}
