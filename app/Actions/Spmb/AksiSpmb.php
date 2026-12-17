<?php

namespace App\Actions\Spmb;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\Actor;
use App\Models\SpmbGelombang;
use App\Models\SpmbPendaftar;

/** Dasar Action SPMB (SPEC §6.2): modul `spmb` harus aktif; cakupan unit mengikuti gelombang/pendaftar. */
abstract class AksiSpmb extends Action
{
    use CakupanUnit;

    public function feature(): string
    {
        return 'spmb';
    }

    protected function bolehPendaftar(Actor $actor, ?int $pendaftarId): bool
    {
        return $this->bolehUnitTarget($actor, SpmbPendaftar::class, $pendaftarId);
    }

    protected function bolehGelombang(Actor $actor, ?int $gelombangId): bool
    {
        return $this->bolehUnitTarget($actor, SpmbGelombang::class, $gelombangId);
    }
}
