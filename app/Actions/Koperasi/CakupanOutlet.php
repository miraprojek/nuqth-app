<?php

namespace App\Actions\Koperasi;

use App\Agent\Actor;
use App\Support\AksesUnit;
use Illuminate\Support\Facades\DB;

/** Pemeriksaan unit lewat outlet di authorize(). Outlet tanpa unit melayani semua unit; target tidak ada → validasi yang menolak. */
trait CakupanOutlet
{
    protected function bolehOutlet(Actor $actor, ?int $outletId): bool
    {
        $unitId = $outletId === null ? null : DB::table('outlet')->where('id', $outletId)->value('unit_id');

        return $unitId === null || AksesUnit::boleh($actor, (int) $unitId);
    }

    /** Outlet pemilik sebuah baris, mis. `produk` atau `koperasi_po`. */
    protected function bolehOutletDari(Actor $actor, string $tabel, ?int $id): bool
    {
        return $id === null || $this->bolehOutlet($actor, DB::table($tabel)->where('id', $id)->value('outlet_id'));
    }
}
