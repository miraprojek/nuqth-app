<?php

namespace App\Queries;

use App\Enums\JenisPersetujuanData;
use App\Enums\StatusPersetujuanData;
use App\Models\PersetujuanData;
use Illuminate\Support\Facades\DB;

/**
 * Persetujuan wali yang berlaku = baris terbaru per santri + jenis (SPEC §14 UU PDP, D-043).
 * Tanpa baris sama sekali = belum ada persetujuan (dianggap TIDAK boleh).
 */
final class PersetujuanBerlaku
{
    public function terbaru(int $santriId, JenisPersetujuanData $jenis): ?PersetujuanData
    {
        return PersetujuanData::query()->where('santri_id', $santriId)->where('jenis', $jenis->value)->latest('id')->first();
    }

    public function boleh(int $santriId, JenisPersetujuanData $jenis): bool
    {
        return $this->terbaru($santriId, $jenis)?->status === StatusPersetujuanData::Diberikan;
    }

    /**
     * Santri (dari daftar, atau semua bila null) yang persetujuannya berlaku "diberikan".
     *
     * @param  list<int>|null  $santriIds
     * @return list<int>
     */
    public function idsBoleh(JenisPersetujuanData $jenis, ?array $santriIds = null): array
    {
        $terbaru = DB::table('persetujuan_data')
            ->selectRaw('MAX(id) as id')
            ->where('jenis', $jenis->value)
            ->whereNull('deleted_at')
            ->when($santriIds !== null, fn ($q) => $q->whereIn('santri_id', $santriIds === [] ? [0] : $santriIds))
            ->groupBy('santri_id');

        return DB::table('persetujuan_data')
            ->whereIn('id', $terbaru)
            ->where('status', StatusPersetujuanData::Diberikan->value)
            ->pluck('santri_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }
}
