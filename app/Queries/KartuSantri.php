<?php

namespace App\Queries;

use App\Models\Santri;
use Illuminate\Support\Str;

/**
 * Membaca isi QR kartu santri (`NUQTH:S:<uuid>`, D-024) untuk absensi pindai.
 */
final class KartuSantri
{
    /** Uuid dari isi QR; null bila bukan kartu santri NUQTH. */
    public static function uuid(string $kode): ?string
    {
        $kode = trim($kode);

        if (str_starts_with(strtoupper($kode), 'NUQTH:S:')) {
            $kode = substr($kode, 8);
        }

        return Str::isUuid($kode) ? strtolower($kode) : null;
    }

    /** Santri aktif pemilik kartu di kelas tertentu (tanpa cakupan; hak diperiksa pemanggil). */
    public function diKelas(string $kode, int $kelasId): ?Santri
    {
        $uuid = self::uuid($kode);

        if ($uuid === null) {
            return null;
        }

        return Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('uuid', $uuid)
            ->where('kelas_id', $kelasId)
            ->where('status', 'aktif')
            ->first();
    }

    public function cari(string $kode): ?Santri
    {
        $uuid = self::uuid($kode);

        return $uuid === null ? null : Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('uuid', $uuid)->first();
    }
}
