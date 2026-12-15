<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\TindakanDisiplin;
use App\Models\AmbangPoin;
use Illuminate\Validation\Rule;

/**
 * Menambah/mengubah ambang poin → tindakan otomatis. Mengubah ambang memengaruhi penerbitan surat
 * panggilan otomatis berikutnya, sehingga R2 (agent butuh persetujuan). Tindakan yang sudah terbit tidak berubah.
 *
 * Input: id? (ubah), unit_id?, poin_minimal, tindakan, label, is_aktif?.
 */
final class SimpanAmbangPoin extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Atur ambang poin disiplin';
    }

    public function permission(): string
    {
        return 'bk.kategori';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehUnitTarget($actor, AmbangPoin::class, self::id($input, 'id'))
            && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['nullable', 'integer', 'exists:ambang_poin,id,deleted_at,NULL'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'poin_minimal' => ['required', 'integer', 'min:1', 'max:1000'],
            'tindakan' => ['required', Rule::enum(TindakanDisiplin::class)],
            'label' => ['required', 'string', 'max:150'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = [
            'unit_id' => $input['unit_id'] ?? null,
            'poin_minimal' => (int) $input['poin_minimal'],
            'tindakan' => $input['tindakan'],
            'label' => trim((string) $input['label']),
            'is_aktif' => (bool) ($input['is_aktif'] ?? true),
        ];

        if (isset($input['id'])) {
            $ambang = AmbangPoin::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);
            [$before, $after] = $this->ubahModel($ambang, $data);
        } else {
            $ambang = AmbangPoin::query()->create($data);
            [$before, $after] = [[], $this->nilaiModel($ambang, array_keys($data))];
        }

        return ActionResult::ok(
            data: ['id' => $ambang->id],
            subject: $ambang,
            before: $before,
            after: $after,
            message: "Ambang {$ambang->poin_minimal} poin → {$ambang->tindakan->getLabel()} disimpan.",
        );
    }
}
