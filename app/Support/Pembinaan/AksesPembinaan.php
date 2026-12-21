<?php

namespace App\Support\Pembinaan;

use App\Agent\Actor;
use App\Models\KamarPenghuni;
use App\Models\Santri;
use App\Models\User;
use App\Support\Akademik\AnggotaRombel;
use App\Support\AksesKelas;
use App\Support\AksesUnit;
use Illuminate\Support\Facades\DB;

/**
 * Cakupan tambahan Fase 5 (D-066), di atas cakupan unit (D-015) dan kelas (AksesKelas):
 * - pembimbing halaqah hanya mencatat setoran anggota halaqahnya (kecuali pemegang `tahfidz.halaqah`);
 * - musyrif hanya presensi kamar yang ia bina (kecuali pemegang `asrama.kelola`);
 * - pembina ekskul hanya presensi & nilai ekskul binaannya (kecuali pemegang `ekskul.kelola`);
 * - isi catatan konseling hanya untuk peran konselor & mudir (bukan sekadar wildcard Super Admin, D-068).
 */
final class AksesPembinaan
{
    /** Peran yang boleh membuka isi catatan konseling. */
    public const PERAN_KONSELING = ['konselor', 'mudir'];

    /** Santri boleh disentuh Actor: unitnya terjangkau dan (bila dibatasi kelas) ada di kelasnya. */
    public static function santri(Actor $actor, Santri|int|null $santri): bool
    {
        if ($santri === null) {
            return true;
        }

        $santri = $santri instanceof Santri ? $santri : Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->find($santri);

        if ($santri === null) {
            return true;
        }

        if (! AksesUnit::boleh($actor, $santri->unit_id)) {
            return false;
        }

        $kelas = AksesKelas::ids($actor);

        if ($kelas === null || array_intersect(AnggotaRombel::kelasIds($santri), $kelas) !== []) {
            return true;
        }

        // Musyrif: santri penghuni kamar yang dibinanya.
        $kamar = self::kamar($actor);

        return $kamar !== null && $kamar !== [] && KamarPenghuni::query()->where('santri_id', $santri->id)->whereNull('selesai')->whereIn('kamar_id', $kamar)->exists();
    }

    /**
     * Halaqah yang dibimbing Actor; null = tidak dibatasi.
     *
     * @return list<int>|null
     */
    public static function halaqah(Actor $actor): ?array
    {
        return self::milik($actor, 'tahfidz.halaqah', 'halaqah', 'pembimbing_id');
    }

    /**
     * Kamar yang dibina Actor (musyrif); null = tidak dibatasi.
     *
     * @return list<int>|null
     */
    public static function kamar(Actor $actor): ?array
    {
        return self::milik($actor, 'asrama.kelola', 'kamar', 'musyrif_id');
    }

    /**
     * Ekskul yang dibina Actor; null = tidak dibatasi.
     *
     * @return list<int>|null
     */
    public static function ekskul(Actor $actor): ?array
    {
        return self::milik($actor, 'ekskul.kelola', 'ekskul', 'pembina_id');
    }

    /**
     * Santri anggota aktif halaqah yang dibimbing Actor (null = semua).
     *
     * @return list<int>|null
     */
    public static function santriHalaqah(Actor $actor): ?array
    {
        $ids = self::halaqah($actor);

        return $ids === null ? null : DB::table('halaqah_anggota')->whereIn('halaqah_id', $ids)->whereNull('selesai')
            ->pluck('santri_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
    }

    public static function bukaKonseling(Actor $actor): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        if ($actor->userId === null || $actor->agentTokenId !== null || ! $actor->can('konseling.catat')) {
            return false;
        }

        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $actor->userId)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->whereIn('roles.name', self::PERAN_KONSELING)
            ->exists();
    }

    /** @return list<int>|null */
    private static function milik(Actor $actor, string $izinKelola, string $tabel, string $kolom): ?array
    {
        if ($actor->isSystem() || $actor->can($izinKelola)) {
            return null;
        }

        $pegawai = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);

        if ($pegawai === null) {
            return [];
        }

        return DB::table($tabel)->where($kolom, $pegawai)->whereNull('deleted_at')
            ->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }
}
