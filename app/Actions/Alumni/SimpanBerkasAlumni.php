<?php

namespace App\Actions\Alumni;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisBerkasAlumni;
use App\Models\Alumni;
use App\Models\AlumniBerkas;
use App\Support\Dokumen\BerkasPrivat;
use Illuminate\Validation\Rule;

/** Menyimpan scan berkas alumni di disk privat (Tahap 12D-2). R1. Tidak membutuhkan data santri atau rapor. */
final class SimpanBerkasAlumni extends Action
{
    use MilikAlumni;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan berkas alumni';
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
        return parent::authorize($actor, $input) && $this->alumniUnit($actor, self::id($input, 'alumni_id'));
    }

    public function rules(array $input): array
    {
        return [
            'alumni_id' => ['required', 'integer', 'exists:alumni,id,deleted_at,NULL'],
            'jenis' => ['required', Rule::enum(JenisBerkasAlumni::class)],
            'judul' => ['required', 'string', 'max:150'],
            'berkas_path' => ['required', 'string', 'max:255'],
            'nama_asli' => ['nullable', 'string', 'max:191'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $a = Alumni::query()->findOrFail((int) $input['alumni_id']);
        $b = AlumniBerkas::query()->create([
            ...BerkasPrivat::periksa($input['berkas_path']), 'alumni_id' => $a->id, 'santri_id' => $a->santri_id, 'jenis' => $input['jenis'], 'judul' => $input['judul'],
            'nama_asli' => $input['nama_asli'] ?? basename($input['berkas_path']),
        ]);

        return ActionResult::ok(data: ['id' => $b->id], subject: $b, before: [], after: ['alumni_id' => $a->id, 'judul' => $b->judul, 'sha256' => $b->sha256], message: 'Berkas tersimpan di brankas.');
    }
}
