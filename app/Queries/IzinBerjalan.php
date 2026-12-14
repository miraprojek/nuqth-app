<?php

namespace App\Queries;

use App\Enums\JenisIzinSantri;
use App\Enums\StatusIzinSantri;
use App\Models\IzinSantri;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * Izin santri yang berlaku pada suatu rentang waktu (untuk mengisi otomatis status izin/sakit
 * di layar absen). Izin keluar (singkat) hanya berlaku untuk absen per sesi yang beririsan jam;
 * izin pulang/sakit juga berlaku untuk absen harian (D-035).
 */
final class IzinBerjalan
{
    /**
     * @param  list<int>  $santriIds
     * @return Collection<int, IzinSantri> per santri_id
     */
    public function untukRentang(array $santriIds, DateTimeInterface $mulai, DateTimeInterface $selesai, bool $harian): Collection
    {
        if ($santriIds === []) {
            return collect();
        }

        $mulai = CarbonImmutable::instance($mulai);
        $selesai = CarbonImmutable::instance($selesai);

        return IzinSantri::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->whereIn('santri_id', $santriIds)
            ->whereIn('status', [StatusIzinSantri::Disetujui->value, StatusIzinSantri::Keluar->value, StatusIzinSantri::Kembali->value])
            ->when($harian, fn ($q) => $q->where('jenis', '!=', JenisIzinSantri::Keluar->value))
            ->where('mulai', '<', $selesai)
            ->whereRaw('coalesce(aktual_kembali, rencana_kembali) > ?', [$mulai->toDateTimeString()])
            ->orderBy('mulai')
            ->get()
            ->keyBy('santri_id');
    }
}
