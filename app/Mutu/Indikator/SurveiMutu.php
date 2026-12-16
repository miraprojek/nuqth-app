<?php

namespace App\Mutu\Indikator;

use App\Enums\KategoriSurveiMutu;
use App\Mutu\KonteksRapor;
use Illuminate\Support\Facades\DB;

/** Pembaca jawaban skala (1–5) survei yang ditandai sebagai sumber Rapor Pondok, 12 bulan terakhir. */
final class SurveiMutu
{
    /** @return array{responden: int, rata: float} */
    public static function skala(KategoriSurveiMutu $kategori, KonteksRapor $konteks): array
    {
        $dari = $konteks->tanggal->subYear()->toDateString();

        $q = DB::table('survei_jawaban as j')
            ->join('survei_respon as r', 'r.id', '=', 'j.survei_respon_id')
            ->join('survei_pertanyaan as p', 'p.id', '=', 'j.survei_pertanyaan_id')
            ->join('survei as s', 's.id', '=', 'r.survei_id')
            ->whereNull('s.deleted_at')->where('s.kategori_mutu', $kategori->value)->where('p.jenis', 'skala')
            ->whereBetween('r.tanggal', [$dari, $konteks->tanggal->toDateString()]);
        $konteks->batasiUnit($q, 's.unit_id', true);

        $r = $q->selectRaw('count(distinct r.id) as responden, avg(cast(j.nilai as decimal(5,2))) as rata')->first();

        return ['responden' => (int) ($r->responden ?? 0), 'rata' => round((float) ($r->rata ?? 0), 2)];
    }
}
