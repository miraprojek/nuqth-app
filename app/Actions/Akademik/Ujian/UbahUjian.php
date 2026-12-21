<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusUjian;
use App\Models\Ujian;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Mengubah ujian yang masih draf (rincian kelas & soal diganti utuh). R1. */
final class UbahUjian extends Action
{
    use AksesUjian, AturanUjian, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah ujian';
    }

    public function permission(): string
    {
        return 'ujian.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehKelolaUjian($actor, $this->ujian($input['ujian_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', Rule::exists('ujian', 'id')->whereNull('bank_soal_id')->whereNull('deleted_at')], ...$this->aturanUjian()];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = Ujian::query()->withoutGlobalScopes()->findOrFail($input['ujian_id']);

        if ($ujian->status !== StatusUjian::Draft) {
            throw ValidationException::withMessages(['ujian_id' => 'Hanya ujian berstatus draf yang bisa diubah.']);
        }

        [, $daftar, $kolom] = $this->siapkanUjian($actor, $input);
        [$before, $after] = $this->ubahModel($ujian, $kolom);
        $this->simpanRincian($ujian, $daftar, (array) ($input['soal'] ?? []));
        $after['soal'] = count((array) ($input['soal'] ?? []));
        $after['kelas'] = count($daftar);

        return ActionResult::ok(data: ['id' => $ujian->id], subject: $ujian, before: $before, after: $after, message: 'Ujian diperbarui.');
    }
}
