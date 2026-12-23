<?php

namespace App\Actions\Potensi\Hasil;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PotensiHasil;
use App\Models\PotensiInstrumen;
use App\Models\PotensiNorma;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PengolahHasil;
use App\Support\Potensi\PersetujuanPotensi;
use App\Support\Potensi\StatistikPotensi;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Norma lokal tes penalaran: persentil skor mentah per unit + tingkat, dari hasil terbaru tiap santri (§B2, D-199).
 * Kelompok di bawah 30 santri tetap disimpan, tetapi mesin skor menandainya `NORMA_BELUM_ADA`. Tidak ada konversi ke angka IQ.
 */
final class HitungUlangNormaPenalaran extends Action
{
    use CakupanUnit;

    public function __construct(private readonly PengolahHasil $pengolah) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Hitung ulang norma penalaran';
    }

    public function permission(): string
    {
        return 'potensi_bk.profil_susun';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesPotensi::bolehPenalaran($actor) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'instrumen_id' => ['required', 'integer', Rule::exists('potensi_instrumen', 'id')->where('metode_skor', 'JUMLAH_BENAR')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unit = (int) $input['unit_id'];
        $instrumen = PotensiInstrumen::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['instrumen_id']);
        $semua = PersetujuanPotensi::saring(PotensiHasil::query()->withoutGlobalScope('unit'))->with('lembar.sesi.instrumen')->where('unit_id', $unit)->where('instrumen_id', $instrumen->id)->orderBy('dihitung_at')->orderBy('id')->get()->toBase();

        if ($semua->isEmpty()) {
            throw ValidationException::withMessages(['instrumen_id' => 'Belum ada hasil tes penalaran di unit ini.']);
        }

        $kode = [];
        $kelompok = $semua->keyBy('santri_id')->groupBy(function (PotensiHasil $h) use (&$kode, $unit): string {
            return $kode[(int) $h->kelas_id] ??= PengolahHasil::kelompokNorma($unit, $h->kelas_id);
        });
        PotensiNorma::query()->withoutGlobalScope('unit')->where('unit_id', $unit)->where('instrumen_id', $instrumen->id)->whereNotIn('kelompok', $kelompok->keys())->delete();
        $maks = $instrumen->butirPakai()->count();

        foreach ($kelompok as $nama => $hasil) {
            /** @var Collection<int, PotensiHasil> $hasil */
            $skor = array_values($hasil->map(fn (PotensiHasil $h): float => (float) $h->skor_total)->all());

            foreach (range(0, $maks) as $s) {
                $n = PotensiNorma::query()->withoutGlobalScope('unit')->withTrashed()->firstOrNew(['unit_id' => $unit, 'instrumen_id' => $instrumen->id, 'kelompok' => $nama, 'skor_mentah' => $s]);
                $n->fill(['persentil' => StatistikPotensi::persentil($skor, $s) ?? 0, 'n_sampel' => count($skor), 'dibuat_at' => now()]);
                $n->setAttribute($n->getDeletedAtColumn(), null);
                $n->save();
            }
        }

        foreach ($semua as $h) {
            $this->pengolah->simpan($h->lembar, $actor->userId);
        }

        $ringkas = $kelompok->map(fn (Collection $x): int => $x->count())->all();

        return ActionResult::ok(data: ['kelompok' => $ringkas], subject: $instrumen, before: [], after: ['unit_id' => $unit, 'kelompok' => $ringkas],
            message: 'Norma diperbarui: '.implode(', ', array_map(fn (string $k, int $n): string => "{$k} ({$n})", array_keys($ringkas), $ringkas)).'.');
    }
}
