<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Soal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menghapus (soft delete) soal yang belum dipakai ujian mana pun. R2. */
final class HapusSoal extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hapus soal';
    }

    public function permission(): string
    {
        return 'bank_soal.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehUnitTarget($actor, Soal::class, self::id($input, 'soal_id'))
            && UbahSoal::milik($actor, self::id($input, 'soal_id'));
    }

    public function rules(array $input): array
    {
        return ['soal_id' => ['required', 'integer', Rule::exists('soal', 'id')->whereNull('bank_soal_id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $soal = Soal::query()->withoutGlobalScopes()->findOrFail($input['soal_id']);

        if (DB::table('ujian_soal')->where('soal_id', $soal->id)->exists()) {
            throw ValidationException::withMessages(['soal_id' => 'Soal sudah dipakai ujian. Nonaktifkan saja agar hasil ujian lama tetap utuh.']);
        }

        $soal->delete();

        return ActionResult::ok(
            data: ['id' => $soal->id],
            subject: $soal,
            before: ['mapel_id' => $soal->mapel_id, 'jenis' => $soal->jenis->value],
            after: ['deleted_at' => now()->toDateTimeString()],
            message: 'Soal dihapus.',
        );
    }
}
