<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPersetujuanAbsen;
use App\Models\AbsensiWajah;
use App\Support\Wajah\FotoBukti;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Hapus berkas foto bukti absen lokasi yang sudah diputuskan dan melewati masa retensi
 * (`absensi.retensi_foto_bukti_hari`, minimisasi data UU PDP). Baris absen tetap ada. R1, dijalankan terjadwal.
 */
final class HapusFotoBuktiKedaluwarsa extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Hapus foto bukti absen kedaluwarsa';
    }

    public function permission(): string
    {
        return 'absensi_wajah.putuskan';
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $hari = (int) pengaturan('absensi.retensi_foto_bukti_hari', 90);
        $baris = AbsensiWajah::query()->withoutGlobalScopes()
            ->whereNotNull('foto_bukti')
            ->where('status_persetujuan', '<>', StatusPersetujuanAbsen::Menunggu->value)
            ->where('waktu', '<', now()->subDays($hari))
            ->get(['id', 'foto_bukti']);

        if ($baris->isEmpty()) {
            return ActionResult::ok(data: ['dihapus' => 0], before: [], after: [], message: 'Tidak ada foto bukti yang kedaluwarsa.');
        }

        $path = $baris->pluck('foto_bukti')->filter()->values()->all();
        AbsensiWajah::query()->withoutGlobalScopes()->whereIn('id', $baris->modelKeys())->update(['foto_bukti' => null]);
        DB::afterCommit(fn () => Storage::disk(FotoBukti::DISK)->delete($path));

        return ActionResult::ok(
            data: ['dihapus' => count($path)],
            before: ['foto_bukti' => count($path)],
            after: ['foto_bukti' => 0, 'retensi_hari' => $hari],
            message: count($path).' foto bukti dihapus.',
        );
    }
}
