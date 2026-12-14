<?php

namespace App\Actions\Akademik\Ujian;

use App\Agent\Actor;
use App\Models\Ujian;
use App\Support\Akademik\AksesNilai;
use App\Support\AksesKelas;
use App\Support\AksesUnit;
use Illuminate\Support\Facades\DB;

/**
 * Cakupan ujian: pembuat, pengampu salah satu kelas peserta, atau staf kurikulum di unitnya.
 * Pengawasan (`ujian.awasi`) cukup cakupan unit karena pengawas belum tentu pengampu.
 */
trait AksesUjian
{
    protected function ujian(int|string|null $id): ?Ujian
    {
        return is_numeric($id) ? Ujian::query()->withoutGlobalScopes()->find((int) $id) : null;
    }

    protected function bolehKelolaUjian(Actor $actor, ?Ujian $ujian): bool
    {
        if ($ujian === null || $actor->isSystem()) {
            return true;
        }

        if (! AksesUnit::boleh($actor, $ujian->unit_id)) {
            return false;
        }

        if (AksesNilai::kurikulum($actor)) {
            return true;
        }

        $pegawaiId = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);

        if ($pegawaiId === null) {
            return false;
        }

        return $ujian->pegawai_id === $pegawaiId || DB::table('ujian_kelas')
            ->join('mapel_kelas', 'mapel_kelas.id', '=', 'ujian_kelas.mapel_kelas_id')
            ->where('ujian_kelas.ujian_id', $ujian->id)
            ->where('mapel_kelas.pegawai_id', $pegawaiId)
            ->exists();
    }

    protected function bolehAwasiUjian(Actor $actor, ?Ujian $ujian): bool
    {
        return $ujian === null || $actor->isSystem() || AksesUnit::boleh($actor, $ujian->unit_id);
    }
}
