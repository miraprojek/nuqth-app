<?php

namespace App\Actions\Rapor;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusRapor;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Queries\Akademik\LembarNilai;
use App\Support\Akademik\AksesNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Terbitkan Laporan ASTS satu rombel pondok ke portal Wali/Santri (Tahap 12D-1). Menandai `asts_diterbitkan_pada`
 * di rapor tiap santri (draf dibuat bila belum ada); nilai ASTS tetap hidup dari komponen yang dipetakan. R2.
 */
final class TerbitkanAsts extends Action
{
    public function __construct(private readonly LembarNilai $lembar) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terbitkan laporan ASTS';
    }

    public function permission(): string
    {
        return 'rapor.asts_terbitkan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesNilai::bolehKelas($actor, Kelas::query()->withoutGlobalScopes()->find(self::id($input, 'kelas_id')));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'semester' => ['required', Rule::enum(Semester::class)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($input['kelas_id']);
        $semester = Semester::from((int) $input['semester']);

        if ($kelas->tipe_rombel !== TipeRombel::PondokTmi) {
            throw ValidationException::withMessages(['kelas_id' => 'Laporan ASTS hanya untuk rombel Pondok TMI.']);
        }

        $ids = array_column($this->lembar->santri($kelas->id), 'id');

        if ($ids === []) {
            throw ValidationException::withMessages(['kelas_id' => 'Rombel ini belum punya anggota.']);
        }

        $template = PengaturanRapor::untukUnit($kelas->unit_id)->template;
        $baru = 0;

        foreach ($ids as $id) {
            $rapor = Rapor::query()->withoutGlobalScopes()->lockForUpdate()->firstOrNew([
                'santri_id' => $id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id, 'semester' => $semester->value,
            ]);

            if ($rapor->asts_diterbitkan_pada !== null) {
                continue;
            }

            if (! $rapor->exists) {
                $rapor->fill(['kelas_id' => $kelas->id, 'unit_id' => $kelas->unit_id, 'template' => $template, 'status' => StatusRapor::Draft]);
            }

            $rapor->forceFill(['asts_diterbitkan_pada' => now()])->save();
            $baru++;
        }

        return ActionResult::ok(
            data: ['diterbitkan' => $baru],
            subject: $kelas,
            before: [],
            after: ['asts_diterbitkan' => $baru, 'semester' => $semester->value],
            message: "Laporan ASTS {$baru} santri kelas {$kelas->nama} diterbitkan ke portal.",
        );
    }
}
