<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Hari;
use App\Models\JadwalPiket;
use App\Models\Pegawai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menambah petugas piket pada satu hari di satu unit (SPEC §6.4 jadwal ustadz piket). R1. */
final class BuatJadwalPiket extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tambah jadwal piket';
    }

    public function permission(): string
    {
        return 'piket.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'hari' => ['required', Rule::enum(Hari::class)],
            'pegawai_id' => ['required', 'integer', 'exists:pegawai,id'],
            'tugas' => ['nullable', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pegawai = Pegawai::query()->withoutGlobalScopes()->with('user')->findOrFail((int) $input['pegawai_id']);

        if (! $pegawai->is_aktif) {
            throw ValidationException::withMessages(['pegawai_id' => 'Pegawai tidak aktif.']);
        }

        $data = [
            'unit_id' => (int) $input['unit_id'],
            'hari' => (int) $input['hari'],
            'pegawai_id' => $pegawai->id,
            'tugas' => ($input['tugas'] ?? null) ?: 'Piket harian',
            'keterangan' => ($input['keterangan'] ?? null) ?: null,
        ];

        $ada = JadwalPiket::query()->withoutGlobalScopes()->withTrashed()
            ->where('unit_id', $data['unit_id'])->where('hari', $data['hari'])->where('pegawai_id', $pegawai->id)->first();

        if ($ada !== null && ! $ada->trashed()) {
            throw ValidationException::withMessages(['pegawai_id' => "{$pegawai->nama()} sudah terjadwal piket hari ".Hari::from($data['hari'])->getLabel().'.']);
        }

        if ($ada !== null) {
            $ada->restore();
            $ada->fill($data)->save();
            $piket = $ada;
        } else {
            $piket = JadwalPiket::query()->create($data);
        }

        return ActionResult::ok(
            data: ['id' => $piket->id],
            subject: $piket,
            before: [],
            after: $this->nilaiModel($piket, JadwalPiket::KOLOM),
            message: "{$pegawai->nama()} dijadwalkan piket hari ".Hari::from($data['hari'])->getLabel().'.',
        );
    }
}
