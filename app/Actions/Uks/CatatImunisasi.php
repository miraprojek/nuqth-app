<?php

namespace App\Actions\Uks;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Imunisasi;
use App\Models\Santri;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Validation\Rule;

/**
 * Mencatat riwayat imunisasi santri (satu jenis untuk banyak santri sekaligus, mis. program BIAS). R1.
 *
 * Input: santri_ids[] (≤ 300), jenis, dosis?, tanggal, pelaksana?, catatan?.
 */
final class CatatImunisasi extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat imunisasi';
    }

    public function permission(): string
    {
        return 'uks.catat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        foreach ((array) ($input['santri_ids'] ?? []) as $id) {
            if (is_numeric($id) && ! AksesPembinaan::santri($actor, (int) $id)) {
                return false;
            }
        }

        return true;
    }

    public function rules(array $input): array
    {
        return [
            'santri_ids' => ['required', 'array', 'min:1', 'max:300'],
            'santri_ids.*' => ['integer', 'distinct', 'exists:santri,id,deleted_at,NULL'],
            'jenis' => ['required', 'string', Rule::in(Imunisasi::JENIS)],
            'dosis' => ['nullable', 'integer', 'between:1,5'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'pelaksana' => ['nullable', 'string', 'max:150'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey(array_map('intval', (array) $input['santri_ids']))->get(['id', 'unit_id']);

        foreach ($santri as $s) {
            Imunisasi::query()->create([
                'unit_id' => $s->unit_id,
                'santri_id' => $s->id,
                'jenis' => $input['jenis'],
                'dosis' => (int) ($input['dosis'] ?? 1),
                'tanggal' => $input['tanggal'],
                'pelaksana' => ($input['pelaksana'] ?? null) ?: null,
                'catatan' => ($input['catatan'] ?? null) ?: null,
                'petugas_id' => $actor->userId,
            ]);
        }

        return ActionResult::ok(
            data: ['jumlah' => $santri->count()],
            before: [],
            after: ['jenis' => $input['jenis'], 'dosis' => (int) ($input['dosis'] ?? 1), 'tanggal' => $input['tanggal'], 'santri_ids' => $santri->pluck('id')->all()],
            message: "Imunisasi {$input['jenis']} tercatat untuk {$santri->count()} ".mb_strtolower(istilah('santri')).'.',
        );
    }
}
