<?php

namespace App\Mcp\Tools\Santri;

use App\Mcp\AgentKonteks;
use App\Models\SpmbPendaftar;
use App\Support\AksesUnit;
use Illuminate\Database\Eloquent\Builder;

/** Pendaftar SPMB di unit yang dijangkau token. Model `SpmbPendaftar` tidak punya global scope unit, jadi semua tool SPMB wajib lewat sini. */
final class PendaftarTerjangkau
{
    /** @return Builder<SpmbPendaftar> */
    public static function kueri(AgentKonteks $konteks): Builder
    {
        $unit = AksesUnit::ids($konteks->actor);

        return SpmbPendaftar::query()->when($unit !== null, fn (Builder $q) => $q->whereIn('unit_id', (array) $unit));
    }
}
