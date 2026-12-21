<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BankSoal;
use App\Models\Mapel;
use App\Support\Akademik\AksesNilai;
use App\Support\AksesKelas;
use App\Support\Cbt\AksesBank;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Membuat atau mengubah bank soal. Guru hanya untuk mapel yang diampunya. R1. */
final class SimpanBank extends Action
{
    use CakupanUnit, KelolaBank, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan bank soal';
    }

    public function permission(): string
    {
        return 'bank_soal.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehBank($actor, $input)
            && $this->bolehUnitTarget($actor, Mapel::class, self::id($input, 'mapel_id'));
    }

    public function rules(array $input): array
    {
        return [
            'bank_soal_id' => ['sometimes', 'nullable', 'integer', self::bankAda()],
            'mapel_id' => ['required', 'integer', Rule::exists('mapel', 'id')->whereNull('deleted_at')],
            'nama' => ['required', 'string', 'max:150'],
            'tingkat' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:12'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mapel = Mapel::query()->withoutGlobalScopes()->findOrFail($input['mapel_id']);

        if (! AksesNilai::kurikulum($actor) && ! AksesBank::mengampu($actor, $mapel->id)) {
            throw ValidationException::withMessages(['mapel_id' => 'Anda hanya bisa membuat bank untuk mapel yang Anda ampu.']);
        }

        $bank = self::bank($input['bank_soal_id'] ?? null) ?? new BankSoal(['pegawai_id' => $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId)]);

        if ($bank->exists && $bank->mapel_id !== $mapel->id && ($bank->terkunci() || $bank->jadwal()->exists())) {
            throw ValidationException::withMessages(['mapel_id' => 'Bank sudah dipakai jadwal, jadi mapelnya tidak dapat diganti.']);
        }

        unset($input['bank_soal_id']);
        [$before, $after] = $this->ubahModel($bank, ['unit_id' => $mapel->unit_id, ...$input]);

        return ActionResult::ok(data: ['id' => $bank->id], subject: $bank, before: $before, after: $after, message: "Bank soal {$bank->nama} tersimpan.");
    }
}
