<?php

namespace App\Kinerja;

use App\Agent\Actor;
use App\Models\Pegawai;

/** Pegawai milik akun aktor (null untuk sistem/perangkat/akun tanpa data pegawai). */
final class PegawaiAktor
{
    public static function id(Actor $actor): ?int
    {
        if ($actor->userId === null) {
            return null;
        }

        $id = Pegawai::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('user_id', $actor->userId)->value('id');

        return is_numeric($id) ? (int) $id : null;
    }
}
