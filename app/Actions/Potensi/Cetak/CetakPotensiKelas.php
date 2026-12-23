<?php

namespace App\Actions\Potensi\Cetak;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusCetak;
use App\Jobs\CetakPotensiKelasJob;
use App\Models\Kelas;
use App\Models\PotensiCetak;
use App\Models\PotensiHasil;
use App\Models\PotensiSesi;
use App\Support\Potensi\AksesPotensi;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Laporan individu KM seluruh santri satu rombel dalam satu PDF. Lebih dari 10 santri dibuat lewat antrean. R1. */
final class CetakPotensiKelas extends Action
{
    public const BATAS_LANGSUNG = 10;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Cetak laporan potensi satu kelas';
    }

    public function permission(): string
    {
        return 'potensi.cetak';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesPotensi::bolehKelas($actor, self::id($input, 'sesi_id'), self::id($input, 'kelas_id'));
    }

    public function rules(array $input): array
    {
        return [
            'sesi_id' => ['required', 'integer', Rule::exists('potensi_sesi', 'id')->whereNull('deleted_at')],
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $sesi = PotensiSesi::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['sesi_id']);
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($input['kelas_id']);
        $jumlah = PotensiHasil::query()->withoutGlobalScope('unit')->diri()->where('sesi_id', $sesi->id)->rombel([$kelas->id])->whereNotNull('dokumen_verifikasi_id')->count();

        if ($jumlah === 0) {
            throw ValidationException::withMessages(['kelas_id' => 'Belum ada hasil Kecerdasan Majemuk di kelas ini.']);
        }

        $berjalan = PotensiCetak::query()->withoutGlobalScope('unit')->where('sesi_id', $sesi->id)->where('kelas_id', $kelas->id)
            ->whereIn('status', [StatusCetak::Antre->value, StatusCetak::Proses->value])->where('created_at', '>=', now()->subMinutes(10))->first();

        if ($berjalan !== null) {
            return ActionResult::ok(data: ['potensi_cetak_id' => $berjalan->id], before: [], after: [], warnings: ['Cetak kelas ini sedang berjalan.']);
        }

        $cetak = PotensiCetak::query()->create(['unit_id' => $sesi->unit_id, 'sesi_id' => $sesi->id, 'kelas_id' => $kelas->id, 'status' => StatusCetak::Antre, 'jumlah' => $jumlah]);
        $langsung = $jumlah <= self::BATAS_LANGSUNG;
        DB::afterCommit(fn () => $langsung ? CetakPotensiKelasJob::dispatchSync($cetak->id) : CetakPotensiKelasJob::dispatch($cetak->id));

        return ActionResult::ok(
            data: ['potensi_cetak_id' => $cetak->id], subject: $cetak, before: [], after: ['sesi_id' => $sesi->id, 'kelas_id' => $kelas->id, 'jumlah' => $jumlah],
            message: $langsung ? "Laporan {$kelas->nama} ({$jumlah} ".mb_strtolower(istilah('santri')).') selesai dibuat.' : "Laporan {$kelas->nama} ({$jumlah} ".mb_strtolower(istilah('santri')).') masuk antrean cetak.',
        );
    }
}
