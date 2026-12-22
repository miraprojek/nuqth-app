<?php

namespace App\Actions\Komunikasi\Alumni;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisKelamin;
use App\Enums\KegiatanAlumni;
use App\Models\Alumni;
use App\Models\Santri;
use App\Support\Telepon;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah data alumni (manual atau dari santri lulus). Tampil di direktori hanya bila alumni menyetujui
 * (opt-in). R1. Input: alumni_id?, santri_id?, nama, angkatan, phone?, email?, kota?, kegiatan?, instansi?, tampil_direktori?
 */
final class SimpanAlumni extends Action
{
    use MengubahModel;

    public const KOLOM = ['santri_id', 'user_id', 'unit_id', 'nama', 'angkatan', 'phone', 'email', 'kota', 'kegiatan', 'instansi', 'tampil_direktori',
        'no_induk', 'jenis_kelamin', 'angkatan_ke', 'nama_angkatan', 'tahun_masuk', 'alamat'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan data alumni';
    }

    public function permission(): string
    {
        return 'alumni.kelola';
    }

    public function feature(): string
    {
        return 'alumni';
    }

    public function prepare(array $input): array
    {
        if (array_key_exists('phone', $input)) {
            $input['phone'] = Telepon::untukValidasi($input['phone']);
        }

        return $input;
    }

    public function rules(array $input): array
    {
        $id = self::id($input, 'alumni_id');

        return [
            'alumni_id' => ['nullable', 'integer', 'exists:alumni,id'],
            'santri_id' => ['nullable', 'integer', 'exists:santri,id', Rule::unique('alumni', 'santri_id')->ignore($id)],
            'user_id' => ['nullable', 'integer', 'exists:users,id', Rule::unique('alumni', 'user_id')->ignore($id)],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'nama' => ['required', 'string', 'max:150'],
            'angkatan' => ['required', 'integer', 'between:1950,'.((int) date('Y') + 1)],
            'phone' => ['nullable', 'string', 'regex:'.Telepon::POLA],
            'email' => ['nullable', 'email', 'max:191'],
            'kota' => ['nullable', 'string', 'max:100'],
            'kegiatan' => ['nullable', Rule::enum(KegiatanAlumni::class)],
            'instansi' => ['nullable', 'string', 'max:191'],
            'tampil_direktori' => ['sometimes', 'boolean'],
            'no_induk' => ['nullable', 'string', 'max:30', Rule::unique('alumni', 'no_induk')->where('unit_id', self::id($input, 'unit_id'))->ignore($id)->whereNull('deleted_at')],
            'jenis_kelamin' => ['nullable', Rule::enum(JenisKelamin::class)],
            'angkatan_ke' => ['nullable', 'integer', 'between:1,200'],
            'nama_angkatan' => ['nullable', 'string', 'max:100'],
            'tahun_masuk' => ['nullable', 'integer', 'between:1950,'.((int) date('Y') + 1), 'lte:angkatan'],
            'alamat' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(self::KOLOM));

        if (isset($data['santri_id']) && ! isset($data['unit_id'])) {
            $data['unit_id'] = Santri::query()->withoutGlobalScopes()->whereKey($data['santri_id'])->value('unit_id');
        }

        if (isset($input['alumni_id'])) {
            $a = Alumni::query()->findOrFail((int) $input['alumni_id']);
            [$before, $after] = $this->ubahModel($a, $data);

            return ActionResult::ok(data: ['id' => $a->id], subject: $a, before: $before, after: $after, message: 'Data alumni diperbarui.');
        }

        $a = Alumni::query()->create($data);

        return ActionResult::ok(data: ['id' => $a->id], subject: $a, before: [], after: ['nama' => $a->nama, 'angkatan' => $a->angkatan], message: 'Alumni ditambahkan.');
    }
}
