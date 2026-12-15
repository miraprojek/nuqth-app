<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KomponenNilai;
use App\Models\Nilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menghapus (soft delete) komponen yang belum pernah diisi nilai. Yang sudah dipakai cukup dinonaktifkan. R3. */
final class HapusKomponenNilai extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Hapus komponen nilai';
    }

    public function permission(): string
    {
        return 'komponen_nilai.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, KomponenNilai::class, self::id($input, 'komponen_nilai_id'));
    }

    public function rules(array $input): array
    {
        return ['komponen_nilai_id' => ['required', 'integer', Rule::exists('komponen_nilai', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $komponen = KomponenNilai::query()->withoutGlobalScopes()->findOrFail($input['komponen_nilai_id']);

        if (Nilai::query()->where('komponen_nilai_id', $komponen->id)->exists()) {
            throw ValidationException::withMessages(['komponen_nilai_id' => 'Komponen sudah berisi nilai. Nonaktifkan saja agar riwayat nilai tetap utuh.']);
        }

        $before = $this->nilaiModel($komponen, KomponenNilai::KOLOM);
        $komponen->delete();

        return ActionResult::ok(
            data: ['id' => $komponen->id],
            subject: $komponen,
            before: $before,
            after: ['deleted_at' => now()->toDateTimeString()],
            message: "Komponen {$komponen->nama} dihapus.",
        );
    }
}
