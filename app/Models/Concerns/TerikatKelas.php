<?php

namespace App\Models\Concerns;

use App\Support\AksesKelas;
use App\Support\AksesUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cakupan data per kelas (D-030) untuk tabel kehadiran: ustadz/wali kelas hanya melihat kelas yang
 * diampu/diwalikan (atau yang hari ini ia gantikan). Model tanpa kolom unit dibatasi unit lewat kelasnya.
 *
 * @mixin Model
 */
trait TerikatKelas
{
    protected static function bootTerikatKelas(): void
    {
        static::addGlobalScope('kelas', function (Builder $query): void {
            $ids = AksesKelas::idsTerbatasSaatIni();

            if ($ids !== null) {
                $query->whereIn($query->getModel()->qualifyColumn('kelas_id'), $ids);
            }
        });

        if (! in_array(TerikatUnit::class, class_uses_recursive(static::class), true)) {
            static::addGlobalScope('unit', function (Builder $query): void {
                if (AksesUnit::idsTerbatasSaatIni() !== null) {
                    $query->whereHas('kelas');
                }
            });
        }
    }
}
