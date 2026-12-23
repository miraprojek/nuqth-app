<?php

namespace App\Policies;

final class RewardPegawaiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['reward.view']];
    }
}
