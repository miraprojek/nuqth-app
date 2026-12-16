<?php

namespace App\Kinerja;

use App\Models\Pegawai;
use App\Models\TahunAjaran;

/** Tahun ajaran aktif yang berlaku untuk seorang pegawai: TA aktif unit utamanya, atau TA aktif pertama bila lintas unit. */
final class TahunAjaranPegawai
{
    public static function aktif(Pegawai $pegawai): ?TahunAjaran
    {
        $q = TahunAjaran::query()->withoutGlobalScopes()->where('is_aktif', true)->orderBy('id');

        return ($pegawai->unit_id !== null ? (clone $q)->where('unit_id', $pegawai->unit_id)->first() : null) ?? $q->first();
    }
}
