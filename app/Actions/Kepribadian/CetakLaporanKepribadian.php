<?php

namespace App\Actions\Kepribadian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusCetak;
use App\Enums\StatusLaporanKepribadian;
use App\Jobs\CetakLaporanKepribadianJob;
use App\Models\Kelas;
use App\Models\LaporanKepribadian;
use App\Models\LaporanKepribadianCetak;
use App\Support\Kepribadian\AksesKepribadian;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Semua laporan terbit satu kelas dalam satu PDF. Lebih dari 10 santri dibuat lewat antrean. R1. */
final class CetakLaporanKepribadian extends Action
{
    public const BATAS_LANGSUNG = 10;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Cetak laporan kepribadian satu kelas';
    }

    public function permission(): string
    {
        return 'kepribadian.cetak';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->find(self::id($input, 'kelas_id'));

        return parent::authorize($actor, $input) && ($kelas === null || AksesKepribadian::seluruhKelas($actor, $kelas));
    }

    public function rules(array $input): array
    {
        return ['kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')], 'semester' => ['required', Rule::enum(Semester::class)]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($input['kelas_id']);
        $jumlah = LaporanKepribadian::query()->withoutGlobalScope('unit')->where('kelas_id', $kelas->id)->where('semester', $input['semester'])->where('status', StatusLaporanKepribadian::Terbit->value)->count();

        if ($jumlah === 0) {
            throw ValidationException::withMessages(['kelas_id' => 'Belum ada laporan terbit di kelas ini.']);
        }

        $berjalan = LaporanKepribadianCetak::query()->withoutGlobalScope('unit')->where('kelas_id', $kelas->id)->where('semester', $input['semester'])
            ->whereIn('status', [StatusCetak::Antre->value, StatusCetak::Proses->value])->where('created_at', '>=', now()->subMinutes(10))->first();

        if ($berjalan !== null) {
            return ActionResult::ok(data: ['cetak_id' => $berjalan->id], before: [], after: [], warnings: ['Cetak kelas ini sedang berjalan.']);
        }

        $cetak = LaporanKepribadianCetak::query()->create(['unit_id' => $kelas->unit_id, 'kelas_id' => $kelas->id, 'semester' => $input['semester'], 'status' => StatusCetak::Antre, 'jumlah' => $jumlah]);
        $langsung = $jumlah <= self::BATAS_LANGSUNG;
        DB::afterCommit(fn () => $langsung ? CetakLaporanKepribadianJob::dispatchSync($cetak->id) : CetakLaporanKepribadianJob::dispatch($cetak->id));

        return ActionResult::ok(
            data: ['cetak_id' => $cetak->id], subject: $cetak, before: [], after: ['kelas_id' => $kelas->id, 'semester' => (int) $cetak->semester->value, 'jumlah' => $jumlah],
            message: "{$jumlah} laporan {$kelas->nama} ".($langsung ? 'selesai dibuat.' : 'masuk antrean cetak.'),
        );
    }
}
