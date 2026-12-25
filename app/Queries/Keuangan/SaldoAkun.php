<?php

namespace App\Queries\Keuangan;

use App\Enums\SumberJurnal;
use App\Models\Akun;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Saldo akun dihitung langsung dari `jurnal_baris` (SPEC §9: laporan = hasil jurnal, bukan angka tersimpan).
 * Jurnal void tetap dihitung bersama pembaliknya (bersih nol), sehingga riwayat tetap utuh.
 */
final class SaldoAkun
{
    /**
     * Basis kueri baris jurnal dengan filter tanggal/unit/dana.
     */
    public static function baris(?string $dari = null, ?string $sampai = null, ?int $unitId = null, ?string $dana = null, bool $tanpaPenutupan = false): Builder
    {
        return DB::table('jurnal_baris as jb')
            ->join('jurnal as j', 'j.id', '=', 'jb.jurnal_id')
            ->when($dari !== null, fn (Builder $q) => $q->where('j.tanggal', '>=', $dari))
            ->when($sampai !== null, fn (Builder $q) => $q->where('j.tanggal', '<=', $sampai))
            ->when($unitId !== null, fn (Builder $q) => $q->where('jb.unit_id', $unitId))
            ->when($dana !== null, fn (Builder $q) => $q->where('jb.dana', $dana))
            ->when($tanpaPenutupan, fn (Builder $q) => $q->where('j.sumber', '<>', SumberJurnal::Penutupan->value));
    }

    /** Σ debit − Σ kredit sebuah akun (positif = saldo debit). */
    public static function bersih(int $akunId, ?string $sampai = null, ?int $unitId = null, ?string $dana = null, ?string $dari = null): int
    {
        // Tanpa batas tanggal tidak ada kolom `jurnal` yang dipakai, jadi join-nya dilewati (D-246).
        $baris = $dari === null && $sampai === null
            ? DB::table('jurnal_baris as jb')
                ->when($unitId !== null, fn (Builder $q) => $q->where('jb.unit_id', $unitId))
                ->when($dana !== null, fn (Builder $q) => $q->where('jb.dana', $dana))
            : self::baris($dari, $sampai, $unitId, $dana);
        $r = $baris
            ->where('jb.akun_id', $akunId)
            ->selectRaw('COALESCE(SUM(jb.debit), 0) AS d, COALESCE(SUM(jb.kredit), 0) AS k')
            ->first();

        return (int) ($r->d ?? 0) - (int) ($r->k ?? 0);
    }

    /** Saldo menurut saldo normal akun (positif = wajar). */
    public static function saldo(Akun $akun, ?string $sampai = null, ?int $unitId = null, ?string $dana = null): int
    {
        $bersih = self::bersih($akun->id, $sampai, $unitId, $dana);

        return $akun->normalDebit() ? $bersih : -$bersih;
    }

    /**
     * Mutasi per akun: [akun_id => ['debit' => int, 'kredit' => int]].
     *
     * @return array<int, array{debit: int, kredit: int}>
     */
    public static function perAkun(?string $dari = null, ?string $sampai = null, ?int $unitId = null, ?string $dana = null, bool $tanpaPenutupan = false): array
    {
        $hasil = [];

        foreach (self::baris($dari, $sampai, $unitId, $dana, $tanpaPenutupan)
            ->groupBy('jb.akun_id')
            ->selectRaw('jb.akun_id, SUM(jb.debit) AS d, SUM(jb.kredit) AS k')
            ->get() as $r) {
            $hasil[(int) $r->akun_id] = ['debit' => (int) $r->d, 'kredit' => (int) $r->k];
        }

        return $hasil;
    }

    /**
     * Mutasi per akun × dana × unit (untuk penutupan tahun).
     *
     * @return list<array{akun_id: int, dana: string, unit_id: int|null, bersih: int}>
     */
    public static function perAkunDanaUnit(string $dari, string $sampai, bool $tanpaPenutupan = true): array
    {
        return self::baris($dari, $sampai, tanpaPenutupan: $tanpaPenutupan)
            ->groupBy('jb.akun_id', 'jb.dana', 'jb.unit_id')
            ->selectRaw('jb.akun_id, jb.dana, jb.unit_id, SUM(jb.debit) - SUM(jb.kredit) AS bersih')
            ->get()
            ->map(fn ($r): array => [
                'akun_id' => (int) $r->akun_id,
                'dana' => (string) $r->dana,
                'unit_id' => $r->unit_id !== null ? (int) $r->unit_id : null,
                'bersih' => (int) $r->bersih,
            ])->values()->all();
    }
}
