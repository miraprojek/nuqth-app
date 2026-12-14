<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use App\Models\TesRiasec;
use App\Support\Pembinaan\AksesPembinaan;
use App\Support\Pembinaan\Riasec;

/**
 * Menyimpan hasil tes minat RIASEC untuk bimbingan karier (SPEC §6.7). Skor, kode Holland, dan
 * rekomendasi jurusan/karier dihitung otomatis. R1.
 *
 * Input: santri_id, tanggal, jawaban{r1..c5 => 0|1|2}, catatan_konselor?.
 */
final class SimpanTesRiasec extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan tes minat RIASEC';
    }

    public function permission(): string
    {
        return 'bk.karier';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesPembinaan::santri($actor, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        $rules = [
            'santri_id' => ['required', 'integer', 'exists:santri,id,deleted_at,NULL'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'jawaban' => ['required', 'array'],
            'catatan_konselor' => ['nullable', 'string', 'max:2000'],
        ];

        foreach (array_keys(Riasec::BUTIR) as $kode) {
            $rules["jawaban.{$kode}"] = ['required', 'integer', 'between:0,2'];
        }

        return $rules;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $jawaban = array_map('intval', array_intersect_key((array) $input['jawaban'], Riasec::BUTIR));
        $hasil = Riasec::hitung($jawaban);

        $tes = TesRiasec::query()->create([
            'unit_id' => $santri->unit_id,
            'santri_id' => $santri->id,
            'tanggal' => $input['tanggal'],
            'jawaban' => $jawaban,
            'skor' => $hasil['skor'],
            'kode' => $hasil['kode'],
            'rekomendasi' => $hasil['rekomendasi'],
            'catatan_konselor' => ($input['catatan_konselor'] ?? null) ?: null,
        ]);

        return ActionResult::ok(
            data: ['id' => $tes->id, 'kode' => $hasil['kode'], 'skor' => $hasil['skor']],
            subject: $tes,
            before: [],
            after: ['santri_id' => $santri->id, 'kode' => $hasil['kode'], 'skor' => $hasil['skor']],
            message: "Hasil RIASEC {$santri->nama}: {$hasil['kode']}.",
        );
    }
}
