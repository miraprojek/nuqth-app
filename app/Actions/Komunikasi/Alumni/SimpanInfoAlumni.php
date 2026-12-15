<?php

namespace App\Actions\Komunikasi\Alumni;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AlumniInfo;
use Illuminate\Validation\Rule;

/** Info lowongan kerja/beasiswa/kegiatan untuk alumni. R1. */
final class SimpanInfoAlumni extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan info alumni';
    }

    public function permission(): string
    {
        return 'alumni.kelola';
    }

    public function feature(): string
    {
        return 'alumni';
    }

    public function rules(array $input): array
    {
        return [
            'alumni_info_id' => ['nullable', 'integer', 'exists:alumni_info,id'],
            'jenis' => ['required', Rule::in(['lowongan', 'beasiswa', 'kegiatan'])],
            'judul' => ['required', 'string', 'max:191'],
            'isi' => ['required', 'string', 'max:5000'],
            'tautan' => ['nullable', 'url:https,http', 'max:255'],
            'batas_waktu' => ['nullable', 'date_format:Y-m-d'],
            'terbit' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['jenis', 'judul', 'isi', 'tautan', 'batas_waktu', 'terbit']));

        if (isset($input['alumni_info_id'])) {
            $i = AlumniInfo::query()->findOrFail((int) $input['alumni_info_id']);
            [$before, $after] = $this->ubahModel($i, $data);

            return ActionResult::ok(data: ['id' => $i->id], subject: $i, before: $before, after: $after, message: 'Info diperbarui.');
        }

        $i = AlumniInfo::query()->create([...$data, 'terbit' => (bool) ($input['terbit'] ?? true)]);

        return ActionResult::ok(data: ['id' => $i->id], subject: $i, before: [], after: ['jenis' => $i->jenis, 'judul' => $i->judul], message: 'Info alumni diterbitkan.');
    }
}
