<?php

namespace App\Support\Kepribadian;

use App\Agent\Actor;
use App\Enums\StatusSantri;
use App\Models\Kelas;
use App\Models\LaporanKepribadian;
use App\Models\Santri;
use App\Support\Akademik\AnggotaRombel;
use App\Support\AksesUnit;
use App\Support\Potensi\AksesPotensi;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cakupan Laporan Kepribadian (D-202): pemegang `kepribadian.semua` seluruh unitnya, wali kelas hanya kelas perwaliannya,
 * musyrif hanya penghuni kamar binaannya. AI agent dan token API ditolak.
 */
final class AksesKepribadian
{
    /** @return Builder<Kelas> */
    public static function kelas(Actor $actor): Builder
    {
        $unit = AksesUnit::ids($actor);

        return Kelas::query()->withoutGlobalScopes()->whereNull('kelas.deleted_at')
            ->when(! self::staf($actor), fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->when($unit !== null, fn (Builder $q) => $q->whereIn('kelas.unit_id', (array) $unit))
            ->when(! self::semua($actor), function (Builder $q) use ($actor): void {
                $binaan = Santri::query()->withoutGlobalScopes()->whereIn('id', AksesPotensi::santriBinaan($actor))->get();
                $q->whereIn('kelas.id', [...AksesPotensi::kelasWali($actor), ...$binaan->flatMap(fn (Santri $s): array => AnggotaRombel::kelasIds($s))->all()]);
            });
    }

    /** @return Builder<Santri> anggota aktif rombel ini, ditambah yang sudah punya laporan di sini walau kini pindah kelas; dibatasi cakupan Actor */
    public static function santri(Actor $actor, Kelas $kelas): Builder
    {
        return Santri::query()->withoutGlobalScopes(['unit', 'kelas'])
            ->where(fn (Builder $w) => $w->where(fn (Builder $a) => $a->where('santri.status', StatusSantri::Aktif->value)->anggotaRombel([$kelas->id]))
                ->orWhereIn('santri.id', LaporanKepribadian::query()->withoutGlobalScope('unit')->where('kelas_id', $kelas->id)->select('santri_id')))
            ->when(! self::seluruhKelas($actor, $kelas), fn (Builder $q) => $q->whereIn('santri.id', self::staf($actor) && AksesUnit::boleh($actor, $kelas->unit_id) ? AksesPotensi::santriBinaan($actor) : []));
    }

    /** Pemegang cakupan unit, atau wali kelas rombel ini. */
    public static function seluruhKelas(Actor $actor, ?Kelas $kelas): bool
    {
        return $kelas !== null && self::staf($actor) && AksesUnit::boleh($actor, $kelas->unit_id)
            && (self::semua($actor) || in_array($kelas->id, AksesPotensi::kelasWali($actor), true));
    }

    public static function laporan(Actor $actor, ?LaporanKepribadian $l): bool
    {
        return $l !== null && (self::seluruhKelas($actor, $l->kelas)
            || (self::staf($actor) && AksesUnit::boleh($actor, $l->unit_id) && (self::semua($actor) || in_array($l->santri_id, AksesPotensi::santriBinaan($actor), true))));
    }

    /**
     * Isian yang boleh ditulis Actor untuk santri ini.
     *
     * @return list<string>
     */
    public static function isian(Actor $actor, Kelas $kelas, int $santriId): array
    {
        if (! self::staf($actor) || ! AksesUnit::boleh($actor, $kelas->unit_id) || (! $actor->isSystem() && ! $actor->can('kepribadian.kelola'))) {
            return [];
        }

        if (self::semua($actor)) {
            return LaporanKepribadian::ISIAN;
        }

        return [
            ...(in_array($santriId, AksesPotensi::santriBinaan($actor), true) ? ['catatan_musyrif'] : []),
            ...(self::seluruhKelas($actor, $kelas) ? array_values(array_diff(LaporanKepribadian::ISIAN, ['catatan_musyrif'])) : []),
        ];
    }

    private static function semua(Actor $actor): bool
    {
        return $actor->isSystem() || $actor->can('kepribadian.semua');
    }

    private static function staf(Actor $actor): bool
    {
        return ! $actor->isAgent() && ! $actor->isApi();
    }
}
