<?php

namespace App\Support\Koperasi;

use App\Models\KoperasiShift;
use App\Models\Outlet;
use Illuminate\Validation\ValidationException;

/** Pencarian shift terbuka. Baris outlet selalu dikunci lebih dulu, jadi jual, batal, buka, dan tutup antre bergantian. */
final class ShiftKasir
{
    public static function kunciOutlet(int $outletId): Outlet
    {
        return Outlet::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($outletId);
    }

    /**
     * Belanja stok dari kas outlet saat shift terbuka akan mengurangi uang laci tanpa tercatat di shift, jadi ditolak.
     *
     * @throws ValidationException
     */
    public static function pastikanBukanLaci(Outlet $outlet, int $akunId, string $kolom): void
    {
        $shift = $akunId === $outlet->akun_kas_id ? self::terbuka($outlet->id) : null;

        if ($shift !== null) {
            throw ValidationException::withMessages([$kolom => "Kas outlet sedang dipakai shift {$shift->nomor}. Pilih kas/bank lain, atau tutup shift dulu."]);
        }
    }

    public static function terbuka(int $outletId): ?KoperasiShift
    {
        return KoperasiShift::query()->withoutGlobalScopes(['unit'])->where('kunci_buka', $outletId)->first();
    }
}
