<?php

namespace App\Support\Potensi;

use App\Agent\Actor;
use App\Enums\RespondenPotensi;
use App\Models\PotensiHasil;
use App\Models\PotensiLembar;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Support\Akademik\AnggotaRombel;
use App\Support\AksesKelas;
use App\Support\AksesUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cakupan data Analisis Potensi (Tahap 12E-1, D-192). `potensi.view` hanya membuka menu; isi hasil butuh `hasil_semua`
 * (unitnya) atau `hasil_kelas` (kelas perwalian saja, bukan kelas yang diampu). Mengisi angket diatur kepemilikan/penugasan.
 */
final class AksesPotensi
{
    /** @return list<int> */
    public static function kelasWali(Actor $actor): array
    {
        $pegawai = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);

        return $pegawai === null ? [] : DB::table('kelas')->where('wali_kelas_id', $pegawai)->whereNull('deleted_at')
            ->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();
    }

    /** @return Builder<PotensiHasil> */
    public static function hasil(Actor $actor): Builder
    {
        $q = PotensiHasil::query()->withoutGlobalScope('unit');

        if ($actor->isSystem() || $actor->can('potensi.hasil_semua')) {
            $unit = AksesUnit::ids($actor);

            return $unit === null ? $q : $q->whereIn('potensi_hasil.unit_id', $unit);
        }

        return $actor->can('potensi.hasil_kelas') ? $q->rombel(self::kelasWali($actor)) : $q->whereRaw('1 = 0');
    }

    public static function bolehHasil(Actor $actor, int $hasilId): bool
    {
        return self::hasil($actor)->whereKey($hasilId)->exists();
    }

    /** @return Builder<PotensiSesi> */
    public static function sesi(Actor $actor): Builder
    {
        $q = PotensiSesi::query()->withoutGlobalScope('unit');

        if ($actor->isSystem() || $actor->can('potensi.hasil_semua') || $actor->can('potensi.sesi')) {
            $unit = AksesUnit::ids($actor);

            return $unit === null ? $q : $q->whereIn('potensi_sesi.unit_id', $unit);
        }

        $kelas = $actor->can('potensi.hasil_kelas') ? self::kelasWali($actor) : [];

        return $kelas === [] ? $q->whereRaw('1 = 0') : $q->where(function (Builder $w) use ($kelas): void {
            foreach ($kelas as $id) {
                $w->orWhereJsonContains('kelas_ids', $id);
            }
        });
    }

    /**
     * Rombel sesi ini yang boleh dilihat Actor.
     *
     * @return list<int>
     */
    public static function kelasSesi(Actor $actor, PotensiSesi $sesi): array
    {
        if ($actor->isSystem() || $actor->can('potensi.hasil_semua')) {
            return AksesUnit::boleh($actor, $sesi->unit_id) ? $sesi->kelas_ids : [];
        }

        return $actor->can('potensi.hasil_kelas') ? array_values(array_intersect($sesi->kelas_ids, self::kelasWali($actor))) : [];
    }

    public static function bolehKelas(Actor $actor, ?int $sesiId, ?int $kelasId): bool
    {
        $sesi = $sesiId === null ? null : PotensiSesi::query()->withoutGlobalScope('unit')->find($sesiId);

        return $sesi !== null && $kelasId !== null && in_array($kelasId, self::kelasSesi($actor, $sesi), true);
    }

    /** Berhak mengisi angket sesi ini untuk santri tersebut: dirinya, anaknya, atau santri di kelas yang diampu/diwalikan. */
    public static function bolehMengisi(Actor $actor, PotensiSesi $sesi, int $santriId): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        if ($actor->userId === null || $actor->isAgent() || ! $sesi->punyaPeserta($santriId)) {
            return false;
        }

        return match ($sesi->responden) {
            RespondenPotensi::Santri => $actor->can('portal.potensi') && Santri::query()->withoutGlobalScopes()->whereKey($santriId)->where('user_id', $actor->userId)->exists(),
            RespondenPotensi::WaliSantri => $actor->can('portal.potensi') && DB::table('santri_wali as sw')->join('wali as w', 'w.id', '=', 'sw.wali_id')
                ->whereNull('w.deleted_at')->where('w.user_id', $actor->userId)->where('sw.santri_id', $santriId)->exists(),
            RespondenPotensi::Guru => $actor->permissions !== [] && Santri::query()->withoutGlobalScopes()->whereKey($santriId)
                ->anggotaRombel(array_values(array_intersect($sesi->kelas_ids, AksesKelas::kelasMilik($actor->userId))))->exists(),
        };
    }

    /** Lembar milik pengisi ini sendiri (dipakai autosave & selesai). */
    public static function bolehLembar(Actor $actor, ?PotensiLembar $lembar): bool
    {
        return $lembar !== null
            && ($actor->isSystem() || $lembar->responden === RespondenPotensi::Santri || $lembar->penilai_user_id === $actor->userId)
            && self::bolehMengisi($actor, $lembar->sesi, $lembar->santri_id);
    }

    /** Rombel yang dibekukan di lembar: rombel pertama santri (utama lebih dulu) yang ikut sesi ini. */
    public static function kelasBeku(PotensiSesi $sesi, Santri $santri): ?int
    {
        return array_values(array_intersect(AnggotaRombel::kelasIds($santri), $sesi->kelas_ids))[0] ?? null;
    }
}
