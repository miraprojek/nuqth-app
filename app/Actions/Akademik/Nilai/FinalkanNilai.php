<?php

namespace App\Actions\Akademik\Nilai;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusPenilaian;
use App\Models\MapelKelas;
use App\Models\Nilai;
use App\Models\Penilaian;
use App\Queries\Akademik\LembarNilai;
use App\Support\Akademik\AksesNilai;
use App\Support\Akademik\PenulisNilai;
use App\Support\Notifikasi\Peristiwa;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Memfinalkan & mengunci nilai satu mapel-kelas per semester (SPEC §6.3 "kunci nilai setelah final").
 * Syarat: semua santri sudah lengkap semua komponen berlaku. Bobot & KKM disimpan sebagai snapshot. R1.
 */
final class FinalkanNilai extends Action
{
    public function __construct(
        private readonly LembarNilai $lembar,
        private readonly PenulisNilai $penulis,
    ) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Finalkan nilai';
    }

    public function permission(): string
    {
        return 'nilai.finalkan';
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
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mk = MapelKelas::query()->withoutGlobalScopes()->findOrFail($input['mapel_kelas_id']);
        $semester = Semester::from((int) $input['semester']);

        $this->penulis->pastikanTerbuka($mk, $semester);
        $lembar = $this->lembar->untuk($mk, $semester);

        if ($lembar['komponen'] === []) {
            throw ValidationException::withMessages(['mapel_kelas_id' => 'Belum ada komponen nilai yang berlaku untuk mapel ini.']);
        }

        if ($lembar['baris'] === []) {
            throw ValidationException::withMessages(['mapel_kelas_id' => 'Kelas belum memiliki '.istilah('santri').'.']);
        }

        $belum = array_values(array_filter($lembar['baris'], fn (array $b): bool => ! $b['lengkap']));

        if ($belum !== []) {
            $nama = implode(', ', array_slice(array_column($belum, 'nama'), 0, 3));
            $sisa = count($belum) > 3 ? ' dan '.(count($belum) - 3).' lainnya' : '';

            throw ValidationException::withMessages([
                'mapel_kelas_id' => count($belum)." {$this->santri()} belum lengkap nilainya: {$nama}{$sisa}.",
            ]);
        }

        $bobot = [];

        foreach ($lembar['komponen'] as $k) {
            $bobot[(string) $k['id']] = $k['bobot'];
        }

        $penilaian = Penilaian::query()->firstOrNew(['mapel_kelas_id' => $mk->id, 'semester' => $semester->value]);
        $penilaian->fill([
            'tahun_ajaran_id' => $lembar['tahun_ajaran_id'],
            'status' => StatusPenilaian::Final,
            'kkm' => $lembar['kkm'],
            'bobot' => $bobot,
            // Rombel pondok: bekukan bobot & pemetaan KHS (D-166).
            'khs' => $lembar['khs'] === null ? null : ['bobot' => $lembar['khs']['bobot'], 'pemetaan' => $lembar['khs']['pemetaan']],
            'difinalkan_oleh' => $actor->userId,
            'difinalkan_pada' => now(),
            'alasan_buka' => null,
        ])->save();

        $dikunci = Nilai::query()->where('mapel_kelas_id', $mk->id)->where('semester', $semester->value)->update(['dikunci' => true]);
        Peristiwa::nilaiBaru((string) $lembar['mapel']->nama, array_map(fn (array $b): array => ['santri_id' => (int) $b['santri_id'], 'nilai' => $b['rapor']], $lembar['baris']));
        $tuntas = count(array_filter($lembar['baris'], fn (array $b): bool => $b['tuntas'] === true));

        return ActionResult::ok(
            data: ['penilaian_id' => $penilaian->id, 'santri' => count($lembar['baris']), 'tuntas' => $tuntas, 'sel_dikunci' => $dikunci],
            subject: $penilaian,
            before: ['status' => StatusPenilaian::Draft->value],
            after: ['status' => StatusPenilaian::Final->value, 'kkm' => $lembar['kkm'], 'bobot' => $bobot],
            message: "Nilai {$lembar['mapel']->nama} {$lembar['kelas']->nama} difinalkan dan dikunci.",
        );
    }

    private function santri(): string
    {
        return istilah('santri');
    }
}
