<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusUjian;
use App\Models\Ujian;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Pengawas mengganti token ujian (mis. tiap sesi/ruang). Peserta yang sudah masuk tidak terpengaruh. R1. */
final class PerbaruiTokenUjian extends Action
{
    use AksesUjian;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Perbarui token ujian';
    }

    public function permission(): string
    {
        return 'ujian.awasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehAwasiUjian($actor, $this->ujian($input['ujian_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', Rule::exists('ujian', 'id')->whereNull('bank_soal_id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = Ujian::query()->withoutGlobalScopes()->findOrFail($input['ujian_id']);

        if ($ujian->status !== StatusUjian::Terbit) {
            throw ValidationException::withMessages(['ujian_id' => 'Token hanya untuk ujian yang sedang terbit.']);
        }

        $ujian->fill(['token' => TerbitkanUjian::acak(6)])->save();

        return ActionResult::ok(data: ['token' => $ujian->token], subject: $ujian, before: ['token' => '(lama)'], after: ['token' => '(baru)'], message: 'Token ujian diperbarui.');
    }
}
