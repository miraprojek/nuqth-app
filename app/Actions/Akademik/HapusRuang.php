<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Ruang;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menghapus (soft delete) ruang yang tidak dipakai kelas/jadwal. R3. */
final class HapusRuang extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Hapus ruang';
    }

    public function permission(): string
    {
        return 'ruang.delete';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Ruang::class, self::id($input, 'ruang_id'));
    }

    public function rules(array $input): array
    {
        return ['ruang_id' => ['required', 'integer', Rule::exists('ruang', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ruang = Ruang::query()->findOrFail($input['ruang_id']);

        if (Kelas::withoutGlobalScopes()->whereNull('deleted_at')->where('ruang_id', $ruang->id)->exists()
            || Jadwal::withoutGlobalScopes()->where('ruang_id', $ruang->id)->exists()) {
            throw ValidationException::withMessages(['ruang_id' => 'Ruang masih dipakai kelas atau jadwal.']);
        }

        $before = $this->nilaiModel($ruang, Ruang::KOLOM);
        $ruang->delete();

        return ActionResult::ok(
            data: ['id' => $ruang->id],
            subject: $ruang,
            before: $before,
            after: ['deleted_at' => now()->toDateTimeString()],
            message: "Ruang {$ruang->nama} dihapus.",
        );
    }
}
