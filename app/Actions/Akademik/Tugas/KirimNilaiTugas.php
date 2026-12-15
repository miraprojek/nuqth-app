<?php

namespace App\Actions\Akademik\Tugas;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Models\KomponenNilai;
use App\Models\MapelKelas;
use App\Models\Tugas;
use App\Models\TugasKumpul;
use App\Queries\Akademik\LembarNilai;
use App\Support\Akademik\AksesNilai;
use App\Support\Akademik\HitungNilai;
use App\Support\Akademik\PenulisNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mengirim rata-rata nilai tugas (yang terhubung ke komponen yang sama) ke lembar nilai satu
 * mapel-kelas per semester. Tugas tidak dikumpulkan dihitung 0 bila `kosong_nol`. R1.
 */
final class KirimNilaiTugas extends Action
{
    public function __construct(private readonly PenulisNilai $penulis) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim nilai tugas ke lembar nilai';
    }

    public function permission(): string
    {
        return 'nilai.input';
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
            'semester' => ['required', Rule::enum(Semester::class)],
            'komponen_nilai_id' => ['required', 'integer', Rule::exists('komponen_nilai', 'id')->whereNull('deleted_at')],
            'kosong_nol' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mk = MapelKelas::query()->withoutGlobalScopes()->findOrFail($input['mapel_kelas_id']);
        $semester = Semester::from((int) $input['semester']);
        $komponen = KomponenNilai::query()->withoutGlobalScopes()->findOrFail($input['komponen_nilai_id']);
        $tugas = Tugas::query()->withoutGlobalScopes()
            ->where('mapel_kelas_id', $mk->id)->where('semester', $semester->value)->where('komponen_nilai_id', $komponen->id)
            ->pluck('id');

        if ($tugas->isEmpty()) {
            throw ValidationException::withMessages(['komponen_nilai_id' => 'Belum ada tugas yang terhubung ke komponen ini.']);
        }

        $nilai = [];

        foreach (TugasKumpul::query()->whereIn('tugas_id', $tugas)->get() as $k) {
            $nilai[$k->santri_id][$k->tugas_id] = $k->nilai === null ? null : (float) $k->nilai;
        }

        $this->penulis->pastikanTerbuka($mk, $semester);
        $entri = [];
        $nol = (bool) ($input['kosong_nol'] ?? false);

        foreach (array_column(app(LembarNilai::class)->santri($mk->kelas_id), 'id') as $santriId) {
            $daftar = [];

            foreach ($tugas as $tid) {
                $n = $nilai[$santriId][$tid] ?? null;

                if ($n !== null || $nol) {
                    $daftar[] = $n ?? 0.0;
                }
            }

            if ($daftar !== []) {
                $entri[] = ['santri_id' => $santriId, 'komponen_nilai_id' => $komponen->id, 'angka' => HitungNilai::bulat(array_sum($daftar) / count($daftar))];
            }
        }

        if ($entri === []) {
            throw ValidationException::withMessages(['komponen_nilai_id' => 'Belum ada nilai tugas untuk dikirim.']);
        }

        $perubahan = $this->penulis->tulis($mk, $semester, $entri);

        return ActionResult::ok(
            data: ['terkirim' => count($entri), 'berubah' => count($perubahan)],
            subject: $mk,
            before: [],
            after: ['komponen' => $komponen->kode, 'semester' => $semester->value, 'berubah' => count($perubahan)],
            message: count($entri).' nilai tugas dikirim ke komponen '.$komponen->nama.'.',
        );
    }
}
