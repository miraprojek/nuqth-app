<?php

namespace App\Actions\Akademik\Nilai;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusPenilaian;
use App\Enums\StatusRapor;
use App\Models\MapelKelas;
use App\Models\Nilai;
use App\Models\Penilaian;
use App\Models\Rapor;
use App\Support\Akademik\AksesNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Membuka kunci nilai final agar bisa dikoreksi (wajib alasan). Rapor kelas yang sudah final
 * dikembalikan ke draf; rapor yang sudah terbit menolak pembukaan. R2 (agent → persetujuan).
 */
final class BukaKunciNilai extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Buka kunci nilai';
    }

    public function permission(): string
    {
        return 'nilai.buka_kunci';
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
            'alasan' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mk = MapelKelas::query()->withoutGlobalScopes()->findOrFail($input['mapel_kelas_id']);
        $semester = Semester::from((int) $input['semester']);
        $penilaian = Penilaian::query()->where('mapel_kelas_id', $mk->id)->where('semester', $semester->value)->first();

        if ($penilaian === null || ! $penilaian->isFinal()) {
            throw ValidationException::withMessages(['mapel_kelas_id' => 'Nilai mapel ini belum final.']);
        }

        $rapor = Rapor::query()->withoutGlobalScopes()->where('kelas_id', $mk->kelas_id)->where('semester', $semester->value);

        if ((clone $rapor)->where('status', StatusRapor::Terbit->value)->exists()) {
            throw ValidationException::withMessages(['mapel_kelas_id' => 'Rapor kelas ini sudah terbit; nilai tidak bisa dibuka lagi.']);
        }

        $raporDraf = (clone $rapor)->where('status', StatusRapor::Final->value)->update([
            'status' => StatusRapor::Draft->value,
            'difinalkan_oleh' => null,
            'difinalkan_pada' => null,
        ]);

        $penilaian->fill(['status' => StatusPenilaian::Draft, 'alasan_buka' => $input['alasan']])->save();
        Nilai::query()->where('mapel_kelas_id', $mk->id)->where('semester', $semester->value)->update(['dikunci' => false]);

        return ActionResult::ok(
            data: ['penilaian_id' => $penilaian->id, 'rapor_kembali_draf' => $raporDraf],
            subject: $penilaian,
            before: ['status' => StatusPenilaian::Final->value],
            after: ['status' => StatusPenilaian::Draft->value, 'alasan' => $input['alasan'], 'rapor_kembali_draf' => $raporDraf],
            warnings: $raporDraf > 0 ? ["{$raporDraf} rapor dikembalikan ke draf."] : [],
            message: 'Kunci nilai dibuka.',
        );
    }
}
