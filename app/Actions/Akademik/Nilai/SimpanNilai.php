<?php

namespace App\Actions\Akademik\Nilai;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Models\MapelKelas;
use App\Models\TahunAjaran;
use App\Support\Akademik\AksesNilai;
use App\Support\Akademik\PenulisNilai;
use Illuminate\Validation\Rule;

/**
 * Menyimpan satu atau banyak sel nilai satu mapel-kelas (grid input, simpan otomatis, impor Excel).
 * Ditolak bila nilai sudah final, rapor sudah final, atau TA ditutup (SPEC §6.3). R1.
 *
 * Audit: satu baris per panggilan berisi sel yang benar-benar berubah (lama → baru).
 */
final class SimpanNilai extends Action
{
    public const MAKS_ENTRI = 3000;

    public function __construct(private readonly PenulisNilai $penulis) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan nilai';
    }

    public function permission(): string
    {
        return 'nilai.input';
    }

    public function prepare(array $input): array
    {
        if (! isset($input['semester']) && ($mk = $this->mk($input)) !== null) {
            $input['semester'] = TahunAjaran::query()->withoutGlobalScopes()
                ->whereKey($mk->kelas()->withoutGlobalScopes()->value('tahun_ajaran_id'))
                ->first()?->semester_aktif?->value;
        }

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesNilai::bolehMapelKelas($actor, $this->mk($input));
    }

    public function rules(array $input): array
    {
        return [
            'mapel_kelas_id' => ['required', 'integer', Rule::exists('mapel_kelas', 'id')],
            'semester' => ['required', Rule::enum(Semester::class)],
            'entri' => ['required', 'array', 'min:1', 'max:'.self::MAKS_ENTRI],
            'entri.*.santri_id' => ['required', 'integer'],
            'entri.*.komponen_nilai_id' => ['required', 'integer'],
            'entri.*.angka' => ['present', 'nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'entri.*.deskripsi' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mk = MapelKelas::query()->withoutGlobalScopes()->findOrFail($input['mapel_kelas_id']);
        $semester = Semester::from((int) $input['semester']);

        $this->penulis->pastikanTerbuka($mk, $semester);
        $perubahan = $this->penulis->tulis($mk, $semester, array_values($input['entri']));

        if ($perubahan === []) {
            return ActionResult::ok(data: ['disimpan' => count($input['entri']), 'berubah' => 0], before: [], after: []);
        }

        $before = [];
        $after = [];

        foreach ($perubahan as $sel => [$lama, $baru]) {
            $before[$sel] = $lama;
            $after[$sel] = $baru;
        }

        return ActionResult::ok(
            data: ['disimpan' => count($input['entri']), 'berubah' => count($perubahan)],
            subject: $mk,
            before: ['semester' => $semester->value, 'sel' => $before],
            after: ['semester' => $semester->value, 'sel' => $after],
            message: count($perubahan).' nilai tersimpan.',
        );
    }

    /** @param array<string, mixed> $input */
    private function mk(array $input): ?MapelKelas
    {
        $id = self::id($input, 'mapel_kelas_id');

        return $id === null ? null : MapelKelas::query()->withoutGlobalScopes()->find($id);
    }
}
