<?php

namespace App\Actions\Spmb;

use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\SpmbJalur;
use Illuminate\Validation\Rule;

/**
 * Menambah/mengubah jalur SPMB beserta berkas wajibnya. R1.
 *
 * Input: spmb_jalur_id?, kode, nama, deskripsi?, dokumen_wajib[] (kunci SpmbJalur::DOKUMEN), is_aktif?.
 */
final class SimpanJalur extends AksiSpmb
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan jalur SPMB';
    }

    public function permission(): string
    {
        return 'spmb.kelola';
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
        return [
            'spmb_jalur_id' => ['nullable', 'integer', Rule::exists('spmb_jalur', 'id')->whereNull('deleted_at')],
            'kode' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9_\-]+$/', Rule::unique('spmb_jalur', 'kode')->ignore(self::id($input, 'spmb_jalur_id'))],
            'nama' => ['required', 'string', 'max:100'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'dokumen_wajib' => ['nullable', 'array'],
            'dokumen_wajib.*' => ['string', 'distinct', Rule::in(array_keys(SpmbJalur::DOKUMEN))],
            'is_aktif' => ['nullable', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jalur = isset($input['spmb_jalur_id']) ? SpmbJalur::query()->findOrFail((int) $input['spmb_jalur_id']) : new SpmbJalur;
        $before = $jalur->exists ? $this->nilaiModel($jalur, ['kode', 'nama', 'dokumen_wajib', 'is_aktif']) : [];

        $jalur->fill([
            'kode' => $input['kode'], 'nama' => $input['nama'], 'deskripsi' => $input['deskripsi'] ?? null,
            'dokumen_wajib' => array_values((array) ($input['dokumen_wajib'] ?? [])),
            'is_aktif' => (bool) ($input['is_aktif'] ?? true),
        ])->save();

        return ActionResult::ok(data: ['id' => $jalur->id], subject: $jalur, before: $before,
            after: $this->nilaiModel($jalur, ['kode', 'nama', 'dokumen_wajib', 'is_aktif']), message: "Jalur {$jalur->nama} disimpan.");
    }
}
