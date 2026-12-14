<?php

namespace App\Support\Akademik;

use App\Agent\Actor;
use App\Models\Kelas;
use App\Models\MapelKelas;
use App\Support\AksesKelas;
use App\Support\AksesUnit;
use Illuminate\Support\Facades\DB;

/**
 * Cakupan nilai & rapor (D-054).
 *
 * - Staf kurikulum = pemegang `nilai.view`: semua mapel-kelas di unit yang boleh ia akses.
 * - Ustadz pengampu: hanya mapel-kelas yang ia ampu (`mapel_kelas.pegawai_id`).
 * - Wali kelas: rapor kelas perwaliannya (`kelas.wali_kelas_id`).
 */
final class AksesNilai
{
    public const IZIN_KURIKULUM = 'nilai.view';

    public static function kurikulum(Actor $actor): bool
    {
        return $actor->isSystem() || $actor->can(self::IZIN_KURIKULUM);
    }

    /** Boleh membaca/mengisi lembar nilai mapel-kelas ini (izin aksi tetap dicek Action). */
    public static function bolehMapelKelas(Actor $actor, ?MapelKelas $mk): bool
    {
        if ($mk === null) {
            return true; // biar validasi `exists` yang menolak
        }

        if ($actor->isSystem()) {
            return true;
        }

        $unitId = DB::table('kelas')->where('id', $mk->kelas_id)->value('unit_id');

        if (! AksesUnit::boleh($actor, is_numeric($unitId) ? (int) $unitId : null)) {
            return false;
        }

        if (self::kurikulum($actor)) {
            return true;
        }

        $pegawaiId = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);

        return $pegawaiId !== null && $mk->pegawai_id === $pegawaiId;
    }

    /** Boleh mengelola rapor kelas ini (wali kelas atau staf kurikulum/penerbit rapor). */
    public static function bolehKelas(Actor $actor, ?Kelas $kelas): bool
    {
        if ($kelas === null || $actor->isSystem()) {
            return true;
        }

        if (! AksesUnit::boleh($actor, $kelas->unit_id)) {
            return false;
        }

        if (self::kurikulum($actor) || $actor->can('rapor.terbitkan')) {
            return true;
        }

        $pegawaiId = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);

        return $pegawaiId !== null && $kelas->wali_kelas_id === $pegawaiId;
    }

    /**
     * Id mapel-kelas yang boleh dibuka di layar nilai. null = tidak dibatasi pengampu (cukup cakupan unit).
     *
     * @return list<int>|null
     */
    public static function mapelKelasIds(Actor $actor): ?array
    {
        if (self::kurikulum($actor)) {
            return null;
        }

        $pegawaiId = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);

        if ($pegawaiId === null) {
            return [];
        }

        return DB::table('mapel_kelas')->where('pegawai_id', $pegawaiId)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Id kelas yang raport-nya boleh dikelola. null = semua kelas di unit yang boleh.
     *
     * @return list<int>|null
     */
    public static function kelasRaporIds(Actor $actor): ?array
    {
        if (self::kurikulum($actor) || $actor->can('rapor.terbitkan')) {
            return null;
        }

        $pegawaiId = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);

        if ($pegawaiId === null) {
            return [];
        }

        return DB::table('kelas')->where('wali_kelas_id', $pegawaiId)->whereNull('deleted_at')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }
}
