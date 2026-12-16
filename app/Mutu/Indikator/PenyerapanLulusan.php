<?php

namespace App\Mutu\Indikator;

use App\Filament\Resources\Alumni\AlumniResource;
use App\Mutu\HasilIndikator;
use App\Mutu\KonteksRapor;
use Illuminate\Support\Facades\DB;

/**
 * Penyerapan lulusan: dari respons tracer study terbaru tiap alumni, persentase yang kuliah, bekerja,
 * berwirausaha, atau mengabdi. Syarat: ≥ 10 alumni mengisi tracer.
 */
final class PenyerapanLulusan extends Indicator
{
    public const MIN_RESPONDEN = 10;

    public const TERSERAP = ['kuliah', 'bekerja', 'wirausaha', 'mengabdi'];

    public function key(): string
    {
        return 'penyerapan_lulusan';
    }

    public function label(): string
    {
        return 'Penyerapan lulusan';
    }

    public function rumus(): string
    {
        return 'Persentase alumni (tracer study terbaru) yang kuliah, bekerja, berwirausaha, atau mengabdi.';
    }

    public function syaratMinimum(): string
    {
        return 'Minimal 10 alumni mengisi tracer study.';
    }

    public function menu(): string
    {
        return 'Alumni & Tracer Study';
    }

    public function tautan(): string
    {
        return AlumniResource::getUrl();
    }

    public function kumpulkan(KonteksRapor $konteks): array
    {
        $terbaru = DB::table('tracer_respon')->selectRaw('alumni_id, max(id) as id')->groupBy('alumni_id');

        $q = DB::table('tracer_respon as t')->joinSub($terbaru, 'b', 'b.id', '=', 't.id')
            ->join('alumni as a', 'a.id', '=', 't.alumni_id')->whereNull('a.deleted_at');
        $konteks->batasiUnit($q, 'a.unit_id', true);

        $daftar = "'".implode("','", self::TERSERAP)."'";
        $r = $q->selectRaw("count(*) as n, coalesce(sum(case when t.kegiatan in ({$daftar}) then 1 else 0 end), 0) as terserap")->first();

        return ['responden' => (int) ($r->n ?? 0), 'terserap' => (int) ($r->terserap ?? 0)];
    }

    public function nilai(array $data): HasilIndikator
    {
        $n = (int) self::angka($data, 'responden');
        $skor = $n > 0 ? self::angka($data, 'terserap') / $n * 100 : null;

        return $this->hasil(
            $skor,
            $n >= self::MIN_RESPONDEN,
            $skor === null ? 'Belum ada tracer study.' : self::persen($skor).' dari '.$n.' alumni terserap.',
            'Baru '.$n.' alumni mengisi tracer study (perlu ≥ '.self::MIN_RESPONDEN.').',
            $data,
        );
    }
}
