<?php

namespace App\Mcp\Tools\Santri;

use App\Mcp\AgentKonteks;
use App\Models\Santri;
use App\Support\AksesKelas;
use Illuminate\Database\Eloquent\Builder;

/** Santri yang boleh dilihat token: global scope unit + kelas yang diampu bila PJ hanya `santri.view_kelas` (sama dengan REST API). */
final class SantriTerjangkau
{
    /** @return Builder<Santri> */
    public static function kueri(AgentKonteks $konteks): Builder
    {
        $kelas = AksesKelas::ids($konteks->actor);

        return Santri::query()->when($kelas !== null, fn (Builder $q) => $q->whereIn('kelas_id', $kelas));
    }

    public static function temukan(AgentKonteks $konteks, int $id): Santri
    {
        return self::kueri($konteks)->with(['unit', 'kelas', 'wali'])->findOrFail($id);
    }
}
