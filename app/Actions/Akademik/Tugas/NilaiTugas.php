<?php

namespace App\Actions\Akademik\Tugas;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\MapelKelas;
use App\Models\Tugas;
use App\Models\TugasKumpul;
use App\Queries\Akademik\LembarNilai;
use App\Support\Akademik\AksesNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat pengumpulan & nilai tugas per santri (santri belum punya akun sampai Fase 10, jadi ustadz
 * yang mencatat). Terlambat dihitung dari tenggat. R1.
 */
final class NilaiTugas extends Action
{
    public function __construct(private readonly LembarNilai $lembar) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Nilai tugas';
    }

    public function permission(): string
    {
        return 'tugas.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $tugas = is_numeric($input['tugas_id'] ?? null) ? Tugas::query()->withoutGlobalScopes()->find((int) $input['tugas_id']) : null;

        return parent::authorize($actor, $input)
            && AksesNilai::bolehMapelKelas($actor, $tugas === null ? null : MapelKelas::query()->withoutGlobalScopes()->find($tugas->mapel_kelas_id));
    }

    public function rules(array $input): array
    {
        return [
            'tugas_id' => ['required', 'integer', Rule::exists('tugas', 'id')->whereNull('deleted_at')],
            'entri' => ['required', 'array', 'min:1', 'max:200'],
            'entri.*.santri_id' => ['required', 'integer'],
            'entri.*.dikumpulkan_pada' => ['nullable', 'date'],
            'entri.*.nilai' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'entri.*.umpan_balik' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tugas = Tugas::query()->withoutGlobalScopes()->findOrFail($input['tugas_id']);
        $mk = MapelKelas::query()->withoutGlobalScopes()->findOrFail($tugas->mapel_kelas_id);
        $anggota = array_column($this->lembar->santri($mk->kelas_id), 'id');
        $berubah = 0;

        foreach ($input['entri'] as $i => $e) {
            if (! in_array((int) $e['santri_id'], $anggota, true)) {
                throw ValidationException::withMessages(["entri.{$i}.santri_id" => istilah('santri').' bukan anggota kelas ini.']);
            }

            $kumpul = TugasKumpul::query()->firstOrNew(['tugas_id' => $tugas->id, 'santri_id' => (int) $e['santri_id']]);
            $pada = isset($e['dikumpulkan_pada']) ? now()->parse($e['dikumpulkan_pada']) : ($kumpul->dikumpulkan_pada ?? (isset($e['nilai']) ? now() : null));
            $kumpul->fill([
                'dikumpulkan_pada' => $pada,
                'terlambat' => $pada !== null && $pada->gt($tugas->tenggat),
                'nilai' => isset($e['nilai']) ? round((float) $e['nilai'], 2) : null,
                'umpan_balik' => $e['umpan_balik'] ?? null,
                'dinilai_oleh' => isset($e['nilai']) ? $actor->userId : null,
                'dinilai_pada' => isset($e['nilai']) ? now() : null,
            ]);

            if ($kumpul->isDirty()) {
                $kumpul->save();
                $berubah++;
            }
        }

        if ($berubah === 0) {
            return ActionResult::ok(data: ['berubah' => 0], before: [], after: []);
        }

        return ActionResult::ok(
            data: ['berubah' => $berubah],
            subject: $tugas,
            before: [],
            after: ['dinilai' => $berubah],
            message: "{$berubah} pengumpulan tugas dicatat.",
        );
    }
}
