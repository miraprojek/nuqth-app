<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\RahasiaPerangkat;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPerangkat;
use App\Enums\ModePerangkat;
use App\Models\PerangkatAbsen;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;

/**
 * Tambah perangkat absen (kiosk / pembaca RFID). R3: membuat kredensial, tidak untuk AI agent.
 * Token/tautan aktivasi hanya dikembalikan sekali di `data`, tidak pernah di audit.
 *
 * Input: nama, jenis, mode, unit_id?, keterangan?.
 */
final class BuatPerangkat extends Action
{
    use CakupanUnit, RahasiaPerangkat;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Tambah perangkat absen';
    }

    public function permission(): string
    {
        return 'perangkat.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        // Perangkat tanpa unit melayani semua unit: hanya untuk yang berakses semua unit.
        return ($input['unit_id'] ?? null) === null ? AksesUnit::ids($actor) === null : $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'nama' => ['required', 'string', 'max:100'],
            'jenis' => ['required', Rule::enum(JenisPerangkat::class)],
            'mode' => ['required', Rule::enum(ModePerangkat::class)],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jenis = JenisPerangkat::from((string) $input['jenis']);
        $rahasia = $this->rahasiaBaru($jenis);

        $perangkat = PerangkatAbsen::query()->create([
            'nama' => $input['nama'],
            'jenis' => $jenis,
            'mode' => ModePerangkat::from((string) $input['mode']),
            'unit_id' => $input['unit_id'] ?? null,
            'keterangan' => ($input['keterangan'] ?? null) ?: null,
            'aktif' => true,
            ...$rahasia['nilai'],
        ]);

        return ActionResult::ok(
            data: ['id' => $perangkat->id, ...$rahasia['rahasia']],
            subject: $perangkat,
            before: [],
            after: ['nama' => $perangkat->nama, 'jenis' => $jenis->value, 'mode' => $perangkat->mode->value, 'unit_id' => $perangkat->unit_id],
            message: "Perangkat {$perangkat->nama} ditambahkan.",
        );
    }
}
