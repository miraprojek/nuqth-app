<?php

namespace App\Actions\Portal;

use App\Agent\Actor;
use App\Models\Wali;
use Illuminate\Support\Facades\DB;

/**
 * Kepemilikan data portal (D-118): wali hanya anak yang terhubung di `santri_wali`, santri hanya dirinya.
 * Dipakai setiap Action portal sebagai lapis otorisasi kedua di bawah izin `portal.*`.
 */
trait KepemilikanPortal
{
    protected function milikPortal(Actor $actor, ?int $santriId): bool
    {
        if ($actor->userId === null || $santriId === null) {
            return false;
        }

        return $this->anakWali($actor, $santriId)
            || DB::table('santri')->whereNull('deleted_at')->where('id', $santriId)->where('user_id', $actor->userId)->exists();
    }

    /** Hanya wali yang terhubung dengan santri ini; santri sendiri tidak termasuk. */
    protected function anakWali(Actor $actor, ?int $santriId): bool
    {
        return $actor->userId !== null && $santriId !== null && DB::table('santri_wali as sw')->join('wali as w', 'w.id', '=', 'sw.wali_id')
            ->whereNull('w.deleted_at')->where('w.user_id', $actor->userId)->where('sw.santri_id', $santriId)->exists();
    }

    protected function waliPortal(Actor $actor): ?Wali
    {
        return $actor->userId === null ? null : Wali::query()->withoutGlobalScopes()->where('user_id', $actor->userId)->first();
    }
}
