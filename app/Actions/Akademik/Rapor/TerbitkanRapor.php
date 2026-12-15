<?php

namespace App\Actions\Akademik\Rapor;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusRapor;
use App\Models\Kelas;
use App\Models\Rapor;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Support\Akademik\AksesNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menerbitkan rapor final satu kelas (diberi nomor; terlihat oleh wali di portal Fase 5). Rapor terbit
 * tidak bisa diubah lagi. R2 (berdampak ke orang tua; agent → persetujuan).
 */
final class TerbitkanRapor extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terbitkan rapor kelas';
    }

    public function permission(): string
    {
        return 'rapor.terbitkan';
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
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($input['kelas_id']);
        $semester = Semester::from((int) $input['semester']);
        $rapor = Rapor::query()->withoutGlobalScopes()
            ->where('kelas_id', $kelas->id)
            ->where('semester', $semester->value)
            ->where('status', StatusRapor::Final->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($rapor->isEmpty()) {
            throw ValidationException::withMessages(['kelas_id' => 'Belum ada rapor final di kelas ini.']);
        }

        $unit = Unit::query()->withoutGlobalScopes()->findOrFail($kelas->unit_id);
        $ta = TahunAjaran::query()->withoutGlobalScopes()->findOrFail($kelas->tahun_ajaran_id);
        $awalan = sprintf('RPT/%s/%s/%d/', $unit->kode, str_replace('/', '-', $ta->nama), $semester->value);
        $urut = Rapor::query()->withoutGlobalScopes()->withTrashed()->where('nomor', 'like', $awalan.'%')->count();

        foreach ($rapor as $r) {
            $r->fill([
                'status' => StatusRapor::Terbit,
                'nomor' => $awalan.str_pad((string) ++$urut, 4, '0', STR_PAD_LEFT),
                'diterbitkan_oleh' => $actor->userId,
                'diterbitkan_pada' => now(),
            ])->save();
        }

        return ActionResult::ok(
            data: ['diterbitkan' => $rapor->count()],
            subject: $kelas,
            before: ['status' => StatusRapor::Final->value],
            after: ['status' => StatusRapor::Terbit->value, 'semester' => $semester->value, 'jumlah' => $rapor->count()],
            message: "{$rapor->count()} rapor kelas {$kelas->nama} diterbitkan.",
        );
    }
}
