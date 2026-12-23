<?php

namespace App\Models\Concerns;

use App\Support\AksesUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Cakupan unit lewat outlet (Tahap 12F-1): produk dan penjualan tidak punya `unit_id`, jadi mengikuti unit outletnya.
 * Outlet tanpa unit melayani semua unit.
 *
 * @mixin Model
 */
trait TerikatOutlet
{
    protected static function bootTerikatOutlet(): void
    {
        static::addGlobalScope('unit', function (Builder $query): void {
            $ids = AksesUnit::idsTerbatasSaatIni();

            if ($ids !== null) {
                $query->whereIn($query->getModel()->qualifyColumn('outlet_id'),
                    DB::table('outlet')->select('id')->where(fn ($q) => $q->whereNull('unit_id')->orWhereIn('unit_id', $ids)));
            }
        });
    }
}
