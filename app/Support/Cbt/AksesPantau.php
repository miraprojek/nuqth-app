<?php

namespace App\Support\Cbt;

use App\Agent\Actor;
use App\Models\Ujian;
use App\Support\Akademik\AksesNilai;
use App\Support\AksesKelas;
use App\Support\AksesUnit;
use Illuminate\Support\Facades\DB;

/** Lingkup pemantauan CBT: admin/kurikulum dan pembuat jadwal melihat semua ruang; pengawas hanya ruang tugasnya. */
final class AksesPantau
{
    /** @return list<int>|null null = semua ruang; [] = tidak boleh memantau */
    public static function ruang(Actor $actor, Ujian $ujian): ?array
    {
        if ($actor->isSystem()) {
            return null;
        }

        if (! self::berizin($actor) || ! AksesUnit::boleh($actor, $ujian->unit_id)) {
            return [];
        }

        $pegawaiId = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);

        if (AksesNilai::kurikulum($actor) || ($pegawaiId !== null && $ujian->pegawai_id === $pegawaiId)) {
            return null;
        }

        $tugas = DB::table('ujian_pengawas')->where('ujian_id', $ujian->id)->where('pegawai_id', $pegawaiId ?? 0)->pluck('ruang_id');

        return $tugas->contains(null) ? null : array_values(array_map(intval(...), $tugas->all()));
    }

    public static function boleh(Actor $actor, Ujian $ujian, ?int $ruangId = null): bool
    {
        $ruang = self::ruang($actor, $ujian);

        return $ruang === null || ($ruangId === null ? $ruang !== [] : in_array($ruangId, $ruang, true));
    }

    /** Pemegang `cbt.hapus_sesi` (Super Admin, Admin Unit) juga boleh memantau. */
    public static function berizin(Actor $actor): bool
    {
        return $actor->can('ujian.awasi') || $actor->can('cbt.hapus_sesi');
    }
}
