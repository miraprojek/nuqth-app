<?php

namespace App\Actions\Akademik\Nilai;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusRapor;
use App\Models\MapelKelas;
use App\Models\Rapor;
use App\Models\Remedial;
use App\Queries\Akademik\LembarNilai;
use App\Support\Akademik\AksesNilai;
use App\Support\Akademik\HitungNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat remedial santri yang belum tuntas KKM/KKTP. Nilai rapor = max(awal, min(remedial, KKM)) (D-056). R1.
 */
final class CatatRemedial extends Action
{
    public function __construct(private readonly LembarNilai $lembar) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat remedial';
    }

    public function permission(): string
    {
        return 'nilai.remedial';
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
            'santri_id' => ['required', 'integer'],
            'nilai_remedial' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'tanggal' => ['required', 'date'],
            'catatan' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mk = MapelKelas::query()->withoutGlobalScopes()->findOrFail($input['mapel_kelas_id']);
        $semester = Semester::from((int) $input['semester']);
        $lembar = $this->lembar->untuk($mk, $semester);
        $baris = collect($lembar['baris'])->firstWhere('santri_id', (int) $input['santri_id']);

        if ($baris === null) {
            throw ValidationException::withMessages(['santri_id' => istilah('santri').' bukan anggota kelas ini.']);
        }

        if (Rapor::query()->withoutGlobalScopes()->where('kelas_id', $mk->kelas_id)->where('semester', $semester->value)
            ->where('santri_id', $baris['santri_id'])->whereIn('status', [StatusRapor::Final->value, StatusRapor::Terbit->value])->exists()) {
            throw ValidationException::withMessages(['santri_id' => 'Rapor '.istilah('santri').' ini sudah final.']);
        }

        if ($baris['akhir'] === null) {
            throw ValidationException::withMessages(['santri_id' => 'Nilai akhir belum ada; isi nilai lebih dulu.']);
        }

        if ($baris['akhir'] >= $lembar['kkm']) {
            throw ValidationException::withMessages(['santri_id' => 'Nilai sudah tuntas (KKM '.$lembar['kkm'].'); remedial tidak diperlukan.']);
        }

        $akhir = HitungNilai::setelahRemedial($baris['akhir'], (float) $input['nilai_remedial'], $lembar['kkm']);
        $remedial = Remedial::query()->firstOrNew([
            'santri_id' => $baris['santri_id'],
            'mapel_kelas_id' => $mk->id,
            'semester' => $semester->value,
        ]);
        $before = $remedial->exists ? ['nilai_remedial' => (float) $remedial->nilai_remedial, 'nilai_akhir' => (float) $remedial->nilai_akhir] : [];

        $remedial->fill([
            'tahun_ajaran_id' => $lembar['tahun_ajaran_id'],
            'nilai_awal' => $baris['akhir'],
            'nilai_remedial' => round((float) $input['nilai_remedial'], 2),
            'nilai_akhir' => $akhir,
            'tanggal' => $input['tanggal'],
            'catatan' => $input['catatan'] ?? null,
        ])->save();

        return ActionResult::ok(
            data: ['remedial_id' => $remedial->id, 'nilai_awal' => $baris['akhir'], 'nilai_akhir' => $akhir, 'tuntas' => $akhir >= $lembar['kkm']],
            subject: $remedial,
            before: $before,
            after: ['santri_id' => $baris['santri_id'], 'nilai_awal' => $baris['akhir'], 'nilai_remedial' => (float) $input['nilai_remedial'], 'nilai_akhir' => $akhir],
            message: "Remedial {$baris['nama']} dicatat: nilai rapor {$akhir}.",
        );
    }
}
