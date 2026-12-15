<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Halaqah;
use Illuminate\Validation\ValidationException;

/**
 * Mengubah halaqah (nama, pembimbing, jadwal, kapasitas, status). R1.
 *
 * Input: id, nama?, pembimbing_id?, jadwal?, tempat?, kapasitas?, is_aktif?.
 */
final class UbahHalaqah extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah halaqah';
    }

    public function permission(): string
    {
        return 'tahfidz.halaqah';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Halaqah::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:halaqah,id,deleted_at,NULL'],
            'nama' => ['sometimes', 'string', 'max:100'],
            'pembimbing_id' => ['sometimes', 'nullable', 'integer', 'exists:pegawai,id,deleted_at,NULL'],
            'jadwal' => ['sometimes', 'nullable', 'string', 'max:150'],
            'tempat' => ['sometimes', 'nullable', 'string', 'max:100'],
            'kapasitas' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $halaqah = Halaqah::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);
        $anggota = $halaqah->anggotaAktif()->count();

        if (isset($input['kapasitas']) && (int) $input['kapasitas'] < $anggota) {
            throw ValidationException::withMessages(['kapasitas' => "Kapasitas tidak boleh di bawah jumlah anggota aktif ({$anggota})."]);
        }

        [$before, $after] = $this->ubahModel($halaqah, collect($input)->only(['nama', 'pembimbing_id', 'jadwal', 'tempat', 'kapasitas', 'is_aktif'])->all());

        return ActionResult::ok(data: ['id' => $halaqah->id], subject: $halaqah, before: $before, after: $after, message: "Halaqah {$halaqah->nama} diperbarui.");
    }
}
