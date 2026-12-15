<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\SuratTemplate;
use Illuminate\Validation\Rule;

/** Tambah/ubah templat surat keluar. Kode (huruf/angka/titik/strip) menjadi bagian nomor surat. R1. */
final class SimpanTemplatSurat extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan templat surat';
    }

    public function permission(): string
    {
        return 'surat.template';
    }

    public function rules(array $input): array
    {
        $id = self::id($input, 'surat_template_id');

        return [
            'surat_template_id' => ['nullable', 'integer', 'exists:surat_template,id'],
            'kode' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9.\-]*$/', Rule::unique('surat_template', 'kode')->ignore($id)],
            'nama' => ['required', 'string', 'max:150'],
            'jenis' => ['required', Rule::in(['keterangan_santri', 'undangan', 'umum'])],
            'perihal' => ['nullable', 'string', 'max:255'],
            'isi' => ['required', 'string', 'max:10000'],
            'aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function prepare(array $input): array
    {
        if (isset($input['kode']) && is_string($input['kode'])) {
            $input['kode'] = strtoupper(trim($input['kode']));
        }

        return $input;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['kode', 'nama', 'jenis', 'perihal', 'isi', 'aktif']));

        if (isset($input['surat_template_id'])) {
            $t = SuratTemplate::query()->findOrFail((int) $input['surat_template_id']);
            [$before, $after] = $this->ubahModel($t, $data);

            return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: $before, after: $after, message: 'Templat diperbarui.');
        }

        $t = SuratTemplate::query()->create([...$data, 'aktif' => (bool) ($input['aktif'] ?? true)]);

        return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: [], after: ['kode' => $t->kode, 'nama' => $t->nama], message: 'Templat ditambahkan.');
    }
}
