<?php

namespace App\Models\Concerns;

use App\Support\AksesUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Global scope cakupan unit (SPEC §4.2, docs/DECISIONS.md D-015): user tanpa izin
 * `unit.akses_semua` hanya melihat data unit yang ditugaskan kepadanya.
 *
 * Sistem, console, dan user berakses semua unit tidak dibatasi.
 *
 * @mixin Model
 */
trait TerikatUnit
{
    protected static function bootTerikatUnit(): void
    {
        static::addGlobalScope('unit', function (Builder $query): void {
            $ids = AksesUnit::idsTerbatasSaatIni();

            if ($ids === null) {
                return;
            }

            /** @var Model $model */
            $model = $query->getModel();
            $column = $model->qualifyColumn(static::kolomUnit());

            $query->where(function (Builder $q) use ($column, $ids): void {
                $q->whereIn($column, $ids);

                if (static::termasukSemuaUnit()) {
                    $q->orWhereNull($column);
                }
            });
        });
    }

    /** Kolom yang menyimpan id unit. */
    public static function kolomUnit(): string
    {
        return 'unit_id';
    }

    /** Apakah baris dengan unit null (berlaku untuk semua unit) ikut terlihat. */
    public static function termasukSemuaUnit(): bool
    {
        return false;
    }
}
