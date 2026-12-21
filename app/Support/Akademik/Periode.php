<?php

namespace App\Support\Akademik;

use App\Models\TahunAjaran;
use Illuminate\Support\Facades\DB;

/**
 * Tahun ajaran setara lintas unit (D-135). Tiap unit punya baris `tahun_ajaran` sendiri, jadi rombel pondok
 * dan formal dicocokkan lewat NAMA periode ("2026/2027", formatnya dijamin validasi), bukan lewat id.
 */
final class Periode
{
    /**
     * Id semua tahun ajaran yang setara dengan tahun ajaran ini (termasuk dirinya).
     *
     * @return list<int>
     */
    public static function setara(int $tahunAjaranId): array
    {
        $ids = DB::table('tahun_ajaran')->whereNull('deleted_at')
            ->where('nama', DB::table('tahun_ajaran')->where('id', $tahunAjaranId)->value('nama'))
            ->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        return $ids === [] ? [$tahunAjaranId] : array_values($ids);
    }

    /** Baris tahun ajaran milik unit lain yang setara. */
    public static function diUnit(TahunAjaran $ta, int $unitId): ?TahunAjaran
    {
        return $ta->unit_id === $unitId
            ? $ta
            : TahunAjaran::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('unit_id', $unitId)->where('nama', $ta->nama)->first();
    }
}
