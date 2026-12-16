<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Checker yang jumlahnya cukup dihitung dari satu kueri Eloquent. Kueri dijalankan di dalam
 * ActorContext Actor (lihat PenandaKerja), sehingga global scope unit/kelas sudah membatasinya.
 */
abstract class CheckerKueri extends CheckerDasar
{
    /** @return Builder<covariant Model> */
    abstract protected function kueri(Actor $actor): Builder;

    public function count(Actor $actor): int
    {
        return $this->kueri($actor)->count();
    }
}
