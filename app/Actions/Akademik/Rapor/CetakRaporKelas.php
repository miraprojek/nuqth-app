<?php

namespace App\Actions\Akademik\Rapor;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusCetak;
use App\Jobs\CetakRaporKelasJob;
use App\Models\Kelas;
use App\Models\RaporCetak;
use App\Queries\Akademik\LembarNilai;
use App\Support\Akademik\AksesNilai;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Meminta PDF rapor satu kelas. Pembuatan PDF berjalan di antrean (CetakRaporKelasJob) agar layar
 * tidak menunggu; target < 60 detik untuk 30 santri (SPEC §17 Fase 4). R1.
 */
final class CetakRaporKelas extends Action
{
    public function __construct(private readonly LembarNilai $lembar) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Cetak rapor kelas';
    }

    public function permission(): string
    {
        return 'rapor.cetak';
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
        $jumlah = count($this->lembar->santri($kelas->id));

        if ($jumlah === 0) {
            throw ValidationException::withMessages(['kelas_id' => 'Kelas belum memiliki '.istilah('santri').'.']);
        }

        $berjalan = RaporCetak::query()
            ->where('kelas_id', $kelas->id)
            ->where('semester', $semester->value)
            ->whereIn('status', [StatusCetak::Antre->value, StatusCetak::Proses->value])
            ->where('created_at', '>=', now()->subMinutes(10))
            ->first();

        if ($berjalan !== null) {
            return ActionResult::ok(data: ['rapor_cetak_id' => $berjalan->id, 'status' => $berjalan->status->value], before: [], after: [], warnings: ['Cetak rapor kelas ini sedang berjalan.']);
        }

        $cetak = RaporCetak::query()->create([
            'kelas_id' => $kelas->id,
            'tahun_ajaran_id' => $kelas->tahun_ajaran_id,
            'semester' => $semester,
            'status' => StatusCetak::Antre,
            'jumlah' => $jumlah,
        ]);

        DB::afterCommit(fn () => CetakRaporKelasJob::dispatch($cetak->id));

        return ActionResult::ok(
            data: ['rapor_cetak_id' => $cetak->id, 'status' => StatusCetak::Antre->value],
            subject: $cetak,
            before: [],
            after: ['kelas_id' => $kelas->id, 'semester' => $semester->value, 'jumlah' => $jumlah],
            message: "Rapor {$kelas->nama} ({$jumlah} ".istilah('santri').') masuk antrean cetak.',
        );
    }
}
