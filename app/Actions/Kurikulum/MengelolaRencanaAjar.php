<?php

namespace App\Actions\Kurikulum;

use App\Agent\Actor;
use App\Models\MapelKelas;
use App\Models\RencanaAjar;
use App\Support\AksesKelas;
use App\Support\AksesUnit;
use Illuminate\Support\Facades\DB;

/** Kepemilikan RPP/I'dad (D-141): guru pengampu, atau pengelola kurikulum di unitnya. */
trait MengelolaRencanaAjar
{
    protected function bolehSusun(Actor $actor, ?MapelKelas $mk): bool
    {
        if ($mk === null || $actor->isSystem()) {
            return true; // baris yang tidak ada ditolak oleh validasi
        }

        $pegawaiId = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);

        return ($pegawaiId !== null && $mk->pegawai_id === $pegawaiId)
            || ($actor->can('silabus.kelola') && AksesUnit::boleh($actor, self::unitKelas($mk->kelas_id)));
    }

    protected static function rencana(?int $id): ?RencanaAjar
    {
        return $id === null ? null : RencanaAjar::query()->withoutGlobalScopes()->whereNull('deleted_at')->find($id);
    }

    protected static function mapelKelas(?int $id): ?MapelKelas
    {
        return $id === null ? null : MapelKelas::query()->withoutGlobalScopes()->find($id);
    }

    protected static function unitKelas(int $kelasId): ?int
    {
        $unit = DB::table('kelas')->where('id', $kelasId)->value('unit_id');

        return is_numeric($unit) ? (int) $unit : null;
    }
}
