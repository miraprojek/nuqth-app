<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSoal;
use App\Models\Jawaban;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Guru memberi skor satu jawaban esai (0 – bobot) dan umpan balik; nilai akhir muncul setelah semua esai dinilai. R1. */
final class KoreksiEsai extends Action
{
    use PeriksaEsai;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Koreksi esai CBT';
    }

    public function permission(): string
    {
        return 'ujian.koreksi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehKoreksi($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'jawaban_id' => ['required', 'integer', Rule::exists('jawaban', 'id')->whereNotNull('skor_maks')],
            'skor' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'umpan_balik' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $j = Jawaban::query()->with(['peserta', 'soal'])->lockForUpdate()->findOrFail((int) $input['jawaban_id']);
        self::pastikanBisaDikoreksi($j->peserta);

        if ($j->soal->jenis !== JenisSoal::Esai) {
            throw ValidationException::withMessages(['jawaban_id' => 'Hanya jawaban uraian yang dikoreksi manual.']);
        }

        if ((float) $input['skor'] > (float) $j->skor_maks) {
            throw ValidationException::withMessages(['skor' => 'Skor maksimal soal ini '.(float) $j->skor_maks.'.']);
        }

        $lama = $j->skor;

        if (array_key_exists('umpan_balik', $input)) {
            $j->umpan_balik = $input['umpan_balik'];
        }

        self::tulisSkor($actor, [$j], fn (): float => (float) $input['skor']);
        $p = $j->peserta->refresh();

        return ActionResult::ok(
            data: ['nilai' => $p->nilai, 'perlu_koreksi' => $p->perlu_koreksi],
            subject: $j,
            before: ['skor' => $lama],
            after: ['skor' => $j->skor, 'nilai_peserta' => $p->nilai],
            message: 'Koreksi disimpan.',
        );
    }
}
