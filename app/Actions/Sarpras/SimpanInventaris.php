<?php

namespace App\Actions\Sarpras;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KondisiBarang;
use App\Models\Inventaris;
use Illuminate\Validation\Rule;

/** Tambah/ubah barang inventaris per ruang (opsional tertaut ke aset tetap keuangan). R1. */
final class SimpanInventaris extends Action
{
    use CakupanUnit, MengubahModel;

    public const KOLOM = ['unit_id', 'ruang_id', 'kode', 'nama', 'kategori', 'merek', 'jumlah', 'kondisi', 'tanggal_perolehan', 'nilai_perolehan', 'aset_tetap_id', 'bisa_dipinjam', 'catatan'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan inventaris';
    }

    public function permission(): string
    {
        return 'sarpras.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function prepare(array $input): array
    {
        if (isset($input['kode']) && is_string($input['kode'])) {
            $input['kode'] = strtoupper(trim($input['kode']));
        }

        return $input;
    }

    public function rules(array $input): array
    {
        $id = self::id($input, 'inventaris_id');

        return [
            'inventaris_id' => ['nullable', 'integer', 'exists:inventaris,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'ruang_id' => ['nullable', 'integer', 'exists:ruang,id'],
            'kode' => ['required', 'string', 'max:30', Rule::unique('inventaris', 'kode')->ignore($id)],
            'nama' => ['required', 'string', 'max:150'],
            'kategori' => ['nullable', 'string', 'max:40'],
            'merek' => ['nullable', 'string', 'max:80'],
            'jumlah' => ['required', 'integer', 'between:1,100000'],
            'kondisi' => ['required', Rule::enum(KondisiBarang::class)],
            'tanggal_perolehan' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'nilai_perolehan' => ['nullable', 'integer', 'min:0'],
            'aset_tetap_id' => ['nullable', 'integer', 'exists:aset_tetap,id'],
            'bisa_dipinjam' => ['sometimes', 'boolean'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(self::KOLOM));

        if (isset($input['inventaris_id'])) {
            $i = Inventaris::query()->withoutGlobalScopes(['unit'])->findOrFail((int) $input['inventaris_id']);
            [$before, $after] = $this->ubahModel($i, $data);

            return ActionResult::ok(data: ['id' => $i->id], subject: $i, before: $before, after: $after, message: 'Inventaris diperbarui.');
        }

        $i = Inventaris::query()->create($data);

        return ActionResult::ok(data: ['id' => $i->id], subject: $i, before: [], after: ['kode' => $i->kode, 'nama' => $i->nama, 'jumlah' => $i->jumlah], message: 'Inventaris ditambahkan.');
    }
}
