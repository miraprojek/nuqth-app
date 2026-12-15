<?php

namespace App\Actions\Absensi\Concerns;

use App\Agent\Actor;
use App\Enums\JenisOrang;
use App\Models\Pegawai;
use App\Support\AksesUnit;

/**
 * Otorisasi atas santri/pegawai target berdasarkan unitnya (D-015). Pegawai lintas unit (unit null)
 * boleh diurus siapa pun yang berizin; target tidak ditemukan → biar validasi yang menolak.
 */
trait CakupanOrang
{
    /** @param array<string, mixed> $input */
    protected function bolehOrang(Actor $actor, array $input, string $kunciJenis = 'person_type', string $kunciId = 'person_id'): bool
    {
        $jenis = JenisOrang::tryFrom((string) ($input[$kunciJenis] ?? ''));
        $id = self::id($input, $kunciId);

        if ($jenis === null || $id === null) {
            return true;
        }

        $orang = $jenis->cari($id);

        if ($orang === null || ($orang instanceof Pegawai && $orang->unit_id === null)) {
            return true;
        }

        return AksesUnit::boleh($actor, $orang->unit_id);
    }
}
