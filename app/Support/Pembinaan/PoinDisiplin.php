<?php

namespace App\Support\Pembinaan;

use App\Models\AmbangPoin;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Perhitungan poin disiplin (SPEC §6.7 BK, D-067). Hanya membaca.
 *
 * Poin bersih = Σ poin pelanggaran − Σ poin prestasi (status `tercatat`, per tahun ajaran), minimal 0.
 * Ambang berlaku: baris ambang milik unit bila unit itu punya ambang aktif; selain itu ambang global (unit null).
 */
final class PoinDisiplin
{
    public static function tahunAjaranAktif(int $unitId): ?int
    {
        $id = DB::table('tahun_ajaran')->where('unit_id', $unitId)->where('is_aktif', true)->whereNull('deleted_at')->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    /** @return array{pelanggaran: int, prestasi: int, bersih: int} */
    public static function santri(int $santriId, int $tahunAjaranId): array
    {
        return self::banyak([$santriId], $tahunAjaranId)[$santriId];
    }

    /**
     * @param  list<int>  $santriIds
     * @return array<int, array{pelanggaran: int, prestasi: int, bersih: int}>
     */
    public static function banyak(array $santriIds, ?int $tahunAjaranId): array
    {
        $hasil = [];

        foreach ($santriIds as $id) {
            $hasil[$id] = ['pelanggaran' => 0, 'prestasi' => 0, 'bersih' => 0];
        }

        if ($santriIds === []) {
            return $hasil;
        }

        foreach (['pelanggaran' => 'pelanggaran', 'prestasi_santri' => 'prestasi'] as $tabel => $kunci) {
            $baris = DB::table($tabel)
                ->whereIn('santri_id', $santriIds)
                ->when($tahunAjaranId !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahunAjaranId))
                ->where('status', 'tercatat')
                ->whereNull('deleted_at')
                ->groupBy('santri_id')
                ->selectRaw('santri_id, SUM(poin) AS total')
                ->get();

            foreach ($baris as $b) {
                $hasil[(int) $b->santri_id][$kunci] = (int) $b->total;
            }
        }

        foreach ($hasil as $id => $r) {
            $hasil[$id]['bersih'] = max(0, $r['pelanggaran'] - $r['prestasi']);
        }

        return $hasil;
    }

    /** @return Collection<int, AmbangPoin> urut poin minimal naik */
    public static function ambangUntuk(int $unitId): Collection
    {
        $dasar = AmbangPoin::query()->withoutGlobalScopes(['unit', 'kelas'])->whereNull('deleted_at')->where('is_aktif', true)->orderBy('poin_minimal');
        $milikUnit = (clone $dasar)->where('unit_id', $unitId)->get();

        return $milikUnit->isNotEmpty() ? $milikUnit : $dasar->whereNull('unit_id')->get();
    }

    /** Ambang berikutnya yang belum terlampaui (untuk tampilan "sisa poin"). */
    public static function ambangBerikutnya(int $unitId, int $bersih): ?AmbangPoin
    {
        return self::ambangUntuk($unitId)->first(fn (AmbangPoin $a): bool => $a->poin_minimal > $bersih);
    }

    /** Status lampu lalu lintas poin bersih: ok (< ambang pertama), warn, danger (≥ ambang surat panggilan). */
    public static function lampu(int $unitId, int $bersih): string
    {
        $ambang = self::ambangUntuk($unitId);
        $surat = $ambang->first(fn (AmbangPoin $a): bool => $a->tindakan->butuhSurat());

        return match (true) {
            $surat !== null && $bersih >= $surat->poin_minimal => 'danger',
            $ambang->isNotEmpty() && $bersih >= $ambang->first()->poin_minimal => 'warn',
            default => 'ok',
        };
    }
}
