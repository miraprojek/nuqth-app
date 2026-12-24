<?php

namespace App\Actions\Organisasi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Divisi;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;

/** Tambah atau ubah divisi pengurus pondok (unit kosong) atau unit; unit tidak berubah setelah dibuat (D-219). R1. */
final class SimpanDivisi extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan divisi';
    }

    public function permission(): string
    {
        return 'organisasi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'divisi_id');

        return parent::authorize($actor, $input)
            && ($id === null ? AksesUnit::boleh($actor, self::id($input, 'unit_id')) : $this->bolehUnitTarget($actor, Divisi::class, $id));
    }

    public function rules(array $input): array
    {
        return [
            'divisi_id' => ['nullable', 'integer', Rule::exists('divisi', 'id')->whereNull('deleted_at')],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'nama' => ['required', 'string', 'max:150'],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $id = self::id($input, 'divisi_id');
        $d = $id === null ? new Divisi(['unit_id' => self::id($input, 'unit_id')]) : Divisi::query()->findOrFail($id);

        if (Divisi::query()->where('unit_id', $d->unit_id)->where('nama', $input['nama'])->whereKeyNot($id ?? 0)->exists()) {
            return ActionResult::rejected("Divisi {$input['nama']} sudah ada.");
        }

        [$before, $after] = $this->ubahModel($d, ['nama' => $input['nama'], 'urutan' => (int) ($input['urutan'] ?? 0)]);

        return ActionResult::ok(data: ['id' => $d->id], subject: $d, before: $id === null ? [] : $before, after: $after, message: "Divisi {$d->nama} disimpan.");
    }
}
