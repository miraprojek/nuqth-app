<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisUjian;
use App\Enums\ModaUjian;
use App\Models\UjianJenis;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah jenis event ujian: kode, moda bawaan, dan kebutuhan kartu/ruang/naskah/berita acara (D-144). R1.
 *
 * Input: ujian_jenis_id?, kode, nama, moda, setara, perlu_*?, urutan?, is_aktif?.
 */
final class SimpanJenisUjian extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan jenis ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'ujian_jenis_id' => ['nullable', 'integer', 'exists:ujian_jenis,id'],
            'kode' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('ujian_jenis', 'kode')->ignore(self::id($input, 'ujian_jenis_id'))],
            'nama' => ['required', 'string', 'max:100'],
            'moda' => ['required', Rule::enum(ModaUjian::class)],
            'setara' => ['required', Rule::enum(JenisUjian::class)],
            'perlu_kartu' => ['sometimes', 'boolean'],
            'perlu_ruang' => ['sometimes', 'boolean'],
            'perlu_naskah' => ['sometimes', 'boolean'],
            'perlu_berita_acara' => ['sometimes', 'boolean'],
            'urutan' => ['sometimes', 'integer', 'between:0,999'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jenis = UjianJenis::query()->find($input['ujian_jenis_id'] ?? null) ?? new UjianJenis;
        $baru = ! $jenis->exists;
        unset($input['ujian_jenis_id']);
        [$before, $after] = $this->ubahModel($jenis, $input);

        return ActionResult::ok(data: ['id' => $jenis->id], subject: $jenis, before: $baru ? [] : $before, after: $after, message: "Jenis ujian {$jenis->kode} tersimpan.");
    }
}
