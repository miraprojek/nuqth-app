<?php

namespace App\Actions\Akademik\Tugas;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusTugas;
use App\Models\Kelas;
use App\Models\KomponenNilai;
use App\Models\MapelKelas;
use App\Models\TahunAjaran;
use App\Models\Tugas;
use App\Support\Akademik\AksesNilai;
use App\Support\AksesKelas;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Memberi tugas ke satu kelas-mapel (instruksi boleh Arab/rumus) dengan tenggat (SPEC §6.3 LMS). R1. */
final class BuatTugas extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Buat tugas';
    }

    public function permission(): string
    {
        return 'tugas.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'mapel_kelas_id');

        return parent::authorize($actor, $input)
            && AksesNilai::bolehMapelKelas($actor, $id === null ? null : MapelKelas::query()->withoutGlobalScopes()->find($id));
    }

    public function rules(array $input): array
    {
        return [
            'mapel_kelas_id' => ['required', 'integer', Rule::exists('mapel_kelas', 'id')],
            'judul' => ['required', 'string', 'max:150'],
            'instruksi' => ['nullable', 'string', 'max:5000'],
            'tenggat' => ['required', 'date'],
            'komponen_nilai_id' => ['nullable', 'integer', Rule::exists('komponen_nilai', 'id')->whereNull('deleted_at')],
            'semester' => ['sometimes', Rule::enum(Semester::class)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mk = MapelKelas::query()->withoutGlobalScopes()->findOrFail($input['mapel_kelas_id']);
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($mk->kelas_id);

        if (isset($input['komponen_nilai_id']) && KomponenNilai::query()->withoutGlobalScopes()->whereKey($input['komponen_nilai_id'])->value('unit_id') !== $kelas->unit_id) {
            throw ValidationException::withMessages(['komponen_nilai_id' => 'Komponen nilai milik unit lain.']);
        }

        $tugas = Tugas::query()->create([
            'unit_id' => $kelas->unit_id,
            'mapel_kelas_id' => $mk->id,
            'pegawai_id' => $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId),
            'semester' => $input['semester'] ?? TahunAjaran::query()->withoutGlobalScopes()->find($kelas->tahun_ajaran_id)->semester_aktif ?? Semester::Ganjil,
            'judul' => $input['judul'],
            'instruksi' => (string) ($input['instruksi'] ?? ''),
            'tenggat' => $input['tenggat'],
            'komponen_nilai_id' => $input['komponen_nilai_id'] ?? null,
            'status' => StatusTugas::Terbit,
        ]);

        return ActionResult::ok(
            data: ['id' => $tugas->id],
            subject: $tugas,
            before: [],
            after: ['judul' => $tugas->judul, 'mapel_kelas_id' => $mk->id, 'tenggat' => $tugas->tenggat->toDateTimeString()],
            message: "Tugas {$tugas->judul} diberikan ke kelas {$kelas->nama}.",
        );
    }
}
