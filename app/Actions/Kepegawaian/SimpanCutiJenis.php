<?php

namespace App\Actions\Kepegawaian;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\CutiJenis;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah jenis cuti & kuota tahunan (hari kerja). R1.
 *
 * Input: id?, kode, nama, kuota_tahunan, potong_saldo?, is_aktif?
 */
final class SimpanCutiJenis extends Action
{
    use MengubahModel;

    private const KOLOM = ['kode', 'nama', 'kuota_tahunan', 'potong_saldo', 'is_aktif'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan jenis cuti';
    }

    public function permission(): string
    {
        return 'cuti.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['nullable', 'integer', 'exists:cuti_jenis,id'],
            'kode' => ['required', 'string', 'max:20', Rule::unique('cuti_jenis', 'kode')->ignore(self::id($input, 'id'))],
            'nama' => ['required', 'string', 'max:100'],
            'kuota_tahunan' => ['required', 'integer', 'between:0,365'],
            'potong_saldo' => ['sometimes', 'boolean'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(self::KOLOM));
        $data['potong_saldo'] = (bool) ($input['potong_saldo'] ?? true);
        $data['is_aktif'] = (bool) ($input['is_aktif'] ?? true);
        $id = self::id($input, 'id');

        if ($id === null) {
            $j = CutiJenis::query()->create($data);

            return ActionResult::ok(data: ['id' => $j->id], subject: $j, before: [], after: $this->nilaiModel($j, self::KOLOM), message: "Jenis cuti {$j->nama} ditambahkan.");
        }

        $j = CutiJenis::query()->findOrFail($id);
        [$before, $after] = $this->ubahModel($j, $data);

        return ActionResult::ok(data: ['id' => $j->id], subject: $j, before: $before, after: $after, message: "Jenis cuti {$j->nama} disimpan.");
    }
}
