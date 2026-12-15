<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BtqLevel;
use Illuminate\Validation\Rule;

/**
 * Menambah/mengubah jilid/level BTQ (baca tulis Al-Qur'an). unit_id kosong = berlaku semua unit. R1.
 *
 * Input: id?, unit_id?, kode, nama, urutan, keterangan?, is_aktif?.
 */
final class SimpanLevelBtq extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan level BTQ';
    }

    public function permission(): string
    {
        return 'tahfidz.btq';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehUnitTarget($actor, BtqLevel::class, self::id($input, 'id'))
            && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['nullable', 'integer', 'exists:btq_level,id,deleted_at,NULL'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'kode' => ['required', 'string', 'max:10', Rule::unique('btq_level', 'kode')->where('unit_id', $input['unit_id'] ?? null)->ignore(self::id($input, 'id'))],
            'nama' => ['required', 'string', 'max:60'],
            'urutan' => ['required', 'integer', 'min:1', 'max:99'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = [
            'unit_id' => $input['unit_id'] ?? null,
            'kode' => mb_strtoupper(trim((string) $input['kode'])),
            'nama' => trim((string) $input['nama']),
            'urutan' => (int) $input['urutan'],
            'keterangan' => ($input['keterangan'] ?? null) ?: null,
            'is_aktif' => (bool) ($input['is_aktif'] ?? true),
        ];

        if (isset($input['id'])) {
            $level = BtqLevel::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);
            [$before, $after] = $this->ubahModel($level, $data);
        } else {
            $level = BtqLevel::query()->create($data);
            [$before, $after] = [[], $data];
        }

        return ActionResult::ok(data: ['id' => $level->id], subject: $level, before: $before, after: $after, message: "Level BTQ {$level->nama} disimpan.");
    }
}
