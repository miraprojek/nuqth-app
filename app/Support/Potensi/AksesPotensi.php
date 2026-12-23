<?php

namespace App\Support\Potensi;

use App\Agent\Actor;
use App\Enums\RespondenPotensi;
use App\Enums\StatusProfilPotensi;
use App\Models\KamarPenghuni;
use App\Models\PotensiHasil;
use App\Models\PotensiLembar;
use App\Models\PotensiProfil;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Models\User;
use App\Support\Akademik\AnggotaRombel;
use App\Support\AksesKelas;
use App\Support\AksesUnit;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cakupan data Analisis Potensi (Tahap 12E-1, D-192). `potensi.view` hanya membuka menu; isi hasil butuh `hasil_semua`
 * (unitnya) atau `hasil_kelas` (kelas perwalian saja, bukan kelas yang diampu). Mengisi angket diatur kepemilikan/penugasan.
 */
final class AksesPotensi
{
    public const PERAN_IQ = ['konselor', 'mudir', 'psikolog'];

    /** @return list<int> */
    public static function kelasWali(Actor $actor): array
    {
        $pegawai = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);

        return $pegawai === null ? [] : DB::table('kelas')->where('wali_kelas_id', $pegawai)->whereNull('deleted_at')
            ->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();
    }

    /**
     * Santri penghuni kamar binaan (musyrif). Pemegang `asrama.kelola` tidak dibatasi kamar, jadi tetap dibatasi unitnya.
     *
     * @return list<int>
     */
    public static function santriKamar(Actor $actor): array
    {
        $kamar = AksesPembinaan::kamar($actor);
        $unit = $kamar === null ? AksesUnit::ids($actor) : null;

        return KamarPenghuni::query()->whereNull('selesai')->when($kamar !== null, fn (Builder $q) => $q->whereIn('kamar_id', (array) $kamar))
            ->when($unit !== null, fn (Builder $q) => $q->whereIn('santri_id', Santri::query()->withoutGlobalScopes()->whereIn('unit_id', (array) $unit)->select('id')))
            ->pluck('santri_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
    }

    /**
     * Hasil yang boleh dibaca Actor dan persetujuan walinya masih berlaku. Skor penalaran hanya untuk BK, psikolog, dan pimpinan (§B8).
     *
     * @return Builder<PotensiHasil>
     */
    public static function hasil(Actor $actor): Builder
    {
        $q = PersetujuanPotensi::saring(PotensiHasil::query()->withoutGlobalScope('unit'));

        if (! self::bolehPenalaran($actor)) {
            $q->where('potensi_hasil.jenis_analisis', '!=', 'PENALARAN');
        }

        if ($actor->isSystem() || $actor->can('potensi.hasil_semua')) {
            $unit = AksesUnit::ids($actor);

            return $unit === null ? $q : $q->whereIn('potensi_hasil.unit_id', $unit);
        }

        return $q->where(fn (Builder $w) => $w->whereRaw('1 = 0')
            ->when($actor->can('potensi.hasil_kelas'), fn (Builder $x) => $x->orWhere(fn (Builder $y) => $y->rombel(self::kelasWali($actor))))
            ->when($actor->can('potensi.hasil_kamar'), fn (Builder $x) => $x->orWhereIn('potensi_hasil.santri_id', self::santriKamar($actor))));
    }

    /**
     * Profil terpadu dengan cakupan yang sama. Draf hanya untuk pemegang `hasil_semua`; wali kelas dan musyrif melihat yang sudah disetujui BK.
     *
     * @return Builder<PotensiProfil>
     */
    public static function profil(Actor $actor): Builder
    {
        $q = PotensiProfil::query()->withoutGlobalScope('unit');

        if ($actor->isSystem() || $actor->can('potensi.hasil_semua')) {
            $unit = AksesUnit::ids($actor);

            return $unit === null ? $q : $q->whereIn('unit_id', $unit);
        }

        return $q->where('status', StatusProfilPotensi::DisetujuiBk->value)->where(fn (Builder $w) => $w->whereRaw('1 = 0')
            ->when($actor->can('potensi.hasil_kelas'), fn (Builder $x) => $x->orWhereIn('santri_id', AnggotaRombel::saring(DB::table('santri'), self::kelasWali($actor))->select('santri.id')))
            ->when($actor->can('potensi.hasil_kamar'), fn (Builder $x) => $x->orWhereIn('santri_id', self::santriKamar($actor))));
    }

    /** Punya salah satu peran ini. Dipakai saat izin saja tidak cukup: Super Admin memegang semua izin, tetapi bukan BK. */
    public static function berperan(Actor $actor, string ...$peran): bool
    {
        return $actor->userId !== null && ! $actor->isAgent() && ! $actor->isApi() && DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $actor->userId)->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->whereIn('roles.name', $peran)->exists();
    }

    /** Angka IQ dan PDF psikolog: BK, psikolog, dan pimpinan saja (§B8, D-196). Super Admin, Admin Unit, agent, dan token API ditolak. */
    public static function bolehIq(Actor $actor, ?int $unitId = null): bool
    {
        return $actor->isSystem() || ($actor->can('potensi_bk.iq_lihat') && self::berperan($actor, ...self::PERAN_IQ) && ($unitId === null || AksesUnit::boleh($actor, $unitId)));
    }

    public static function bolehPenalaran(Actor $actor): bool
    {
        return $actor->isSystem() || ($actor->can('potensi.hasil_semua') && self::berperan($actor, ...self::PERAN_IQ));
    }

    /** Akun wali yang terhubung dengan santri ini. */
    public static function waliDari(Actor $actor, int $santriId): bool
    {
        return $actor->userId !== null && ! $actor->isAgent() && $actor->can('portal.potensi') && DB::table('santri_wali as sw')->join('wali as w', 'w.id', '=', 'sw.wali_id')
            ->whereNull('w.deleted_at')->where('w.user_id', $actor->userId)->where('sw.santri_id', $santriId)->exists();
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
            RespondenPotensi::WaliSantri => self::waliDari($actor, $santriId),
            RespondenPotensi::Guru => $actor->permissions !== [] && Santri::query()->withoutGlobalScopes()->whereKey($santriId)
                ->anggotaRombel(array_values(array_intersect($sesi->kelas_ids, AksesKelas::kelasMilik($actor->userId))))->exists(),
            RespondenPotensi::WaliAsuh => $actor->permissions !== [] && (in_array($santriId, self::santriBinaan($actor), true) || Santri::query()->withoutGlobalScopes()->whereKey($santriId)
                ->anggotaRombel(array_values(array_intersect($sesi->kelas_ids, self::kelasWali($actor))))->exists()),
        };
    }

    /**
     * Santri kamar yang benar-benar dibina Actor. Pengelola asrama (`kamar()` null) bukan wali asuh, jadi tidak ikut mengisi EQ_WALI.
     *
     * @return list<int>
     */
    public static function santriBinaan(Actor $actor): array
    {
        return AksesPembinaan::kamar($actor) === null ? [] : self::santriKamar($actor);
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
