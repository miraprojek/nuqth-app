<?php

namespace App\Actions\Alumni;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AlumniBerkas;
use App\Models\Ijazah;
use Illuminate\Validation\ValidationException;

/** Mengarsipkan berkas alumni; scan aslinya tetap disimpan (Tahap 12D-2). R1. Berkas yang dipakai arsip ijazah tidak bisa diarsipkan. */
final class ArsipkanBerkasAlumni extends Action
{
    use MilikAlumni;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Arsipkan berkas alumni';
    }

    public function permission(): string
    {
        return 'alumni.berkas';
    }

    public function feature(): string
    {
        return 'alumni';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->alumniUnit($actor, AlumniBerkas::query()->whereKey(self::id($input, 'berkas_id'))->value('alumni_id'));
    }

    public function rules(array $input): array
    {
        return ['berkas_id' => ['required', 'integer', 'exists:alumni_berkas,id,deleted_at,NULL']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $b = AlumniBerkas::query()->findOrFail((int) $input['berkas_id']);

        if (Ijazah::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('alumni_berkas_id', $b->id)->exists()) {
            throw ValidationException::withMessages(['berkas_id' => 'Berkas ini dipakai Arsip Ijazah.']);
        }

        $b->delete();

        return ActionResult::ok(data: ['id' => $b->id], subject: $b, before: ['judul' => $b->judul], after: ['diarsipkan' => true], message: 'Berkas diarsipkan.');
    }
}
