<?php

namespace App\Support\Ujian;

use App\Agent\Actor;
use App\Models\MapelKelas;
use App\Models\UjianTulisJadwal;
use App\Support\Akademik\AksesNilai;

/**
 * Siapa boleh mengisi nilai ujian tulis satu jadwal (Tahap 12C-2, D-156): pemegang `ujian.koreksi` yang menjadi
 * korektor jadwal itu atau berhak atas salah satu mapel-kelas rombelnya (AksesNilai), serta kurikulum/panitia.
 */
final class AksesKoreksi
{
    public static function boleh(Actor $actor, UjianTulisJadwal $jadwal): bool
    {
        if ($actor->isSystem() || $actor->can('ujian_event.kelola') || AksesNilai::kurikulum($actor)) {
            return true;
        }

        if (! $actor->can('ujian.koreksi')) {
            return false;
        }

        if ($jadwal->korektor_id !== null && $jadwal->korektor_id === AksesNaskah::pegawaiId($actor)) {
            return true;
        }

        $ids = $jadwal->kelas()->pluck('mapel_kelas_id');

        return MapelKelas::query()->withoutGlobalScopes()->whereIn('id', $ids)->get()
            ->contains(fn (MapelKelas $mk): bool => AksesNilai::bolehMapelKelas($actor, $mk));
    }
}
