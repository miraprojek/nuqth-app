<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menghapus (soft delete) jam pelajaran yang tidak dipakai jadwal. R3. */
final class HapusJamPelajaran extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Hapus jam pelajaran';
    }

    public function permission(): string
    {
        return 'jadwal.delete';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, JamPelajaran::class, self::id($input, 'jam_pelajaran_id'));
    }

    public function rules(array $input): array
    {
        return ['jam_pelajaran_id' => ['required', 'integer', Rule::exists('jam_pelajaran', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jam = JamPelajaran::query()->findOrFail($input['jam_pelajaran_id']);

        if (Jadwal::withoutGlobalScopes()->where('jam_pelajaran_id', $jam->id)->exists()) {
            throw ValidationException::withMessages(['jam_pelajaran_id' => 'Jam pelajaran masih dipakai jadwal.']);
        }

        $before = $this->nilaiModel($jam, JamPelajaran::KOLOM);
        $jam->delete();

        return ActionResult::ok(
            data: ['id' => $jam->id],
            subject: $jam,
            before: $before,
            after: ['deleted_at' => now()->toDateTimeString()],
            message: "{$jam->label()} dihapus.",
        );
    }
}
