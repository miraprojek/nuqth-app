<?php

namespace App\Actions\Akademik\Rapor;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\PredikatSikap;
use App\Enums\Semester;
use App\Enums\StatusRapor;
use App\Models\Kelas;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Queries\Akademik\LembarNilai;
use App\Support\Akademik\AksesNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Wali kelas mengisi sikap & catatan rapor satu santri (membuat draf rapor bila belum ada). R1. */
final class SimpanCatatanRapor extends Action
{
    use MengubahModel;

    public function __construct(private readonly LembarNilai $lembar) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Isi catatan rapor';
    }

    public function permission(): string
    {
        return 'rapor.wali_kelas';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'kelas_id');

        return parent::authorize($actor, $input)
            && AksesNilai::bolehKelas($actor, $id === null ? null : Kelas::query()->withoutGlobalScopes()->find($id));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'semester' => ['required', Rule::enum(Semester::class)],
            'santri_id' => ['required', 'integer'],
            'predikat_sikap' => ['nullable', Rule::enum(PredikatSikap::class)],
            'sikap' => ['nullable', 'string', 'max:500'],
            'catatan_wali_kelas' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($input['kelas_id']);
        $semester = Semester::from((int) $input['semester']);

        if (! in_array((int) $input['santri_id'], array_column($this->lembar->santri($kelas->id), 'id'), true)) {
            throw ValidationException::withMessages(['santri_id' => istilah('santri').' bukan anggota kelas ini.']);
        }

        $rapor = Rapor::query()->withoutGlobalScopes()->firstOrNew([
            'santri_id' => (int) $input['santri_id'],
            'tahun_ajaran_id' => $kelas->tahun_ajaran_id,
            'semester' => $semester->value,
        ]);

        if ($rapor->exists && $rapor->terkunci()) {
            throw ValidationException::withMessages(['santri_id' => 'Rapor sudah final; catatan tidak bisa diubah.']);
        }

        if (! $rapor->exists) {
            $rapor->fill([
                'kelas_id' => $kelas->id,
                'unit_id' => $kelas->unit_id,
                'template' => PengaturanRapor::untukUnit($kelas->unit_id)->template,
                'status' => StatusRapor::Draft,
            ]);
        }

        $baru = ! $rapor->exists;
        [$before, $after] = $this->ubahModel($rapor, [
            'predikat_sikap' => $input['predikat_sikap'] ?? null,
            'sikap' => $input['sikap'] ?? null,
            'catatan_wali_kelas' => $input['catatan_wali_kelas'] ?? null,
        ]);

        if ($after === [] && ! $baru) {
            return ActionResult::ok(data: ['rapor_id' => $rapor->id], before: [], after: []);
        }

        return ActionResult::ok(
            data: ['rapor_id' => $rapor->id],
            subject: $rapor,
            before: $baru ? [] : $before,
            after: $after,
            message: 'Catatan rapor disimpan.',
        );
    }
}
