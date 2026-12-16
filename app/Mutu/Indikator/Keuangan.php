<?php

namespace App\Mutu\Indikator;

use App\Filament\Resources\Tagihan\TagihanResource;
use App\Mutu\HasilIndikator;
use App\Mutu\KonteksRapor;
use Illuminate\Support\Facades\DB;

/**
 * Keuangan: rasio tertagih — jumlah terbayar dibanding nilai bersih (jumlah − diskon) tagihan yang jatuh tempo
 * dalam 12 bulan terakhir (selain yang dibatalkan). Syarat: ≥ 10 tagihan jatuh tempo.
 */
final class Keuangan extends Indicator
{
    public const MIN_TAGIHAN = 10;

    public function key(): string
    {
        return 'keuangan';
    }

    public function label(): string
    {
        return 'Keuangan';
    }

    public function rumus(): string
    {
        return 'Persentase rupiah tagihan jatuh tempo 12 bulan terakhir yang sudah terbayar.';
    }

    public function syaratMinimum(): string
    {
        return 'Minimal 10 tagihan sudah jatuh tempo dalam 12 bulan terakhir.';
    }

    public function menu(): string
    {
        return 'Tagihan';
    }

    public function tautan(): string
    {
        return TagihanResource::getUrl();
    }

    public function kumpulkan(KonteksRapor $konteks): array
    {
        $q = DB::table('tagihan')->whereNull('deleted_at')->where('status', '!=', 'batal')
            ->whereBetween('jatuh_tempo', [$konteks->tanggal->subYear()->toDateString(), $konteks->tanggal->toDateString()]);
        $konteks->batasiUnit($q, 'unit_id');
        $r = $q->selectRaw('count(*) as n, coalesce(sum(jumlah - diskon), 0) as bersih, coalesce(sum(terbayar), 0) as terbayar')->first();

        return ['tagihan' => (int) ($r->n ?? 0), 'bersih' => (int) ($r->bersih ?? 0), 'terbayar' => (int) ($r->terbayar ?? 0)];
    }

    public function nilai(array $data): HasilIndikator
    {
        $n = (int) self::angka($data, 'tagihan');
        $bersih = self::angka($data, 'bersih');
        $skor = $bersih > 0 ? min(100, self::angka($data, 'terbayar') / $bersih * 100) : ($n > 0 ? 100.0 : null);

        return $this->hasil(
            $skor,
            $n >= self::MIN_TAGIHAN,
            $skor === null ? 'Belum ada tagihan jatuh tempo.' : self::persen($skor).' nilai tagihan jatuh tempo sudah terbayar.',
            'Baru '.$n.' tagihan jatuh tempo (perlu ≥ '.self::MIN_TAGIHAN.').',
            $data,
        );
    }
}
