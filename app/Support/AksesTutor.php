<?php

namespace App\Support;

use App\Agent\Actor;
use App\Models\Santri;
use App\Models\User;
use App\Support\Akademik\AnggotaRombel;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cakupan pengawasan riwayat AI Tutor (Fase 12, D-131, keputusan "pengawasan penuh"):
 * - pimpinan (super admin, mudir, admin unit) → seluruh santri di unit yang terjangkau;
 * - wali kelas → santri di kelas PERWALIANNYA (bukan sekadar kelas yang diampu);
 * - musyrif → santri penghuni aktif kamar binaannya.
 * Selain itu tidak ada. Semua tetap dibatasi AksesUnit.
 */
final class AksesTutor
{
    public const PERAN_PIMPINAN = [Peran::SUPER_ADMIN, 'mudir', 'admin_unit'];

    /** @return list<int>|null null = seluruh unit terjangkau; [] = tidak ada */
    public static function santriIds(Actor $actor): ?array
    {
        if (! $actor->can('ai_tutor.lihat_riwayat') || $actor->isAgent() || $actor->userId === null) {
            return [];
        }

        $user = User::query()->find($actor->userId);

        if ($user instanceof User && $user->hasAnyRole(self::PERAN_PIMPINAN)) {
            return null;
        }

        $pegawai = AksesKelas::pegawaiId($actor->userId);
        $ids = collect();

        if ($pegawai !== null) {
            $kelas = DB::table('kelas')->where('wali_kelas_id', $pegawai)->whereNull('deleted_at')->pluck('id');
            $ids = $ids->merge(AnggotaRombel::saring(DB::table('santri'), $kelas->map(fn (mixed $id): int => (int) $id)->all())->whereNull('deleted_at')->pluck('id'));
        }

        $kamar = AksesPembinaan::kamar($actor);
        if ($kamar !== null && $kamar !== []) {
            $ids = $ids->merge(DB::table('kamar_penghuni')->whereIn('kamar_id', $kamar)->whereNull('selesai')->pluck('santri_id'));
        }

        return $ids->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
    }

    public static function boleh(Actor $actor, int $santriId): bool
    {
        $santri = Santri::query()->withoutGlobalScopes()->find($santriId);

        if (! $santri instanceof Santri || ! AksesUnit::boleh($actor, $santri->unit_id)) {
            return false;
        }

        $ids = self::santriIds($actor);

        return $ids === null || in_array($santriId, $ids, true);
    }

    /**
     * Batasi kueri berkolom santri_id ke cakupan Actor.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function batasi(Builder $query, Actor $actor, string $kolom = 'santri_id'): Builder
    {
        $ids = self::santriIds($actor);
        $unit = AksesUnit::ids($actor);

        if ($unit !== null) {
            $query->whereIn($kolom, Santri::query()->withoutGlobalScopes()->whereIn('unit_id', $unit)->select('id'));
        }

        return $ids === null ? $query : $query->whereIn($kolom, $ids === [] ? [0] : $ids);
    }
}
