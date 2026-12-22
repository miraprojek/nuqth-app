<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianLisanGiliran;
use App\Support\Lisan\NilaiLisan;
use Illuminate\Validation\ValidationException;

/**
 * Koreksi ketua atas nilai giliran lisan (Tahap 12C-2, D-158): menggantikan hasil hitung dan wajib beralasan; kosong
 * mengembalikan ke hasil hitung. Hanya ketua penguji pos itu atau panitia. R2.
 *
 * Input: ujian_lisan_giliran_id, koreksi (skala, null = hapus koreksi), alasan.
 */
final class KoreksiNilaiLisan extends AksiMajelis
{
    protected bool $khususKetua = true;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Koreksi nilai ujian lisan';
    }

    public function rules(array $input): array
    {
        return [
            'ujian_lisan_giliran_id' => ['required', 'integer', 'exists:ujian_lisan_giliran,id'],
            'koreksi' => ['nullable', 'numeric', 'decimal:0,1'],
            'alasan' => ['required', 'string', 'min:5', 'max:200'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $g = UjianLisanGiliran::query()->with(['majelis.event', 'majelis.pos'])->lockForUpdate()->findOrFail($input['ujian_lisan_giliran_id']);
        self::pastikanTerbuka($g->majelis);
        $t = $g->majelis->pos->template_json;
        $k = $input['koreksi'] ?? null;

        if ($k !== null && ((float) $k < (int) $t['skala_min'] || (float) $k > (int) $t['skala_maks'])) {
            throw ValidationException::withMessages(['koreksi' => "Koreksi harus {$t['skala_min']}–{$t['skala_maks']}."]);
        }

        $before = ['koreksi_ketua' => $g->koreksi_ketua, 'nilai' => $g->nilai];
        $g->forceFill(['koreksi_ketua' => $k === null ? null : round((float) $k, 1), 'alasan_koreksi' => $k === null ? null : $input['alasan']]);
        NilaiLisan::hitung($g);

        return ActionResult::ok(data: ['nilai' => $g->nilai === null ? null : (float) $g->nilai], subject: $g, before: $before,
            after: ['koreksi_ketua' => $g->koreksi_ketua, 'nilai' => $g->nilai, 'alasan' => $input['alasan']], message: 'Koreksi ketua tersimpan.');
    }
}
