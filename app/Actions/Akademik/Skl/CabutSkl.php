<?php

namespace App\Actions\Akademik\Skl;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSkl;
use App\Models\Skl;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Mencabut SKL (mis. salah data). Halaman verifikasi publik lalu menampilkan "dicabut". R3 (terlarang untuk agent). */
final class CabutSkl extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Cabut SKL';
    }

    public function permission(): string
    {
        return 'skl.cabut';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Skl::class, self::id($input, 'skl_id'));
    }

    public function rules(array $input): array
    {
        return [
            'skl_id' => ['required', 'integer', Rule::exists('skl', 'id')->whereNull('deleted_at')],
            'alasan' => ['required', 'string', 'min:10', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $skl = Skl::query()->withoutGlobalScopes()->findOrFail($input['skl_id']);

        if ($skl->status === StatusSkl::Dicabut) {
            throw ValidationException::withMessages(['skl_id' => 'SKL ini sudah dicabut.']);
        }

        $skl->fill(['status' => StatusSkl::Dicabut, 'alasan_cabut' => $input['alasan'], 'dicabut_pada' => now()])->save();

        return ActionResult::ok(
            data: ['skl_id' => $skl->id],
            subject: $skl,
            before: ['status' => StatusSkl::Terbit->value],
            after: ['status' => StatusSkl::Dicabut->value, 'alasan' => $input['alasan']],
            message: "SKL {$skl->nomor} dicabut.",
        );
    }
}
