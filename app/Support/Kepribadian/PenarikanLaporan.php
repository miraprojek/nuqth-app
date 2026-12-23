<?php

namespace App\Support\Kepribadian;

use App\Enums\StatusLaporanKepribadian;
use App\Models\LaporanKepribadian;
use App\Models\LaporanKepribadianCetak;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Mengembalikan laporan terbit ke draf (D-203): isi beku dibuang, QR dicabut, dan PDF massal yang memuatnya dihapus.
 * Dipakai pembina saat menarik laporan dan `PersetujuanPotensi` saat wali mencabut izin.
 */
final class PenarikanLaporan
{
    /** @param  Collection<int, LaporanKepribadian>  $laporan */
    public static function tarik(Collection $laporan, ?int $userId, string $alasan): void
    {
        $berkas = [];
        PersetujuanPotensi::cabutQr($laporan->pluck('dokumen_verifikasi_id')->filter()->all(), $userId, $alasan);

        foreach ($laporan as $l) {
            $l->update(['status' => StatusLaporanKepribadian::Draf, 'data' => null, 'diterbitkan_at' => null, 'diterbitkan_oleh' => null, 'dokumen_verifikasi_id' => null]);

            foreach (LaporanKepribadianCetak::query()->withoutGlobalScope('unit')->where('kelas_id', $l->kelas_id)->where('semester', $l->semester)->whereNotNull('path')->get() as $c) {
                $berkas[] = $c->path;
                $c->update(['path' => null]);
            }
        }

        DB::afterCommit(fn () => Storage::disk('local')->delete($berkas));
    }

    /**
     * Laporan terbit santri ini yang memuat hasil potensi jenis tersebut.
     *
     * @param  list<string>  $jenis  KM|EQ|SQ
     * @return Collection<int, LaporanKepribadian>
     */
    public static function memuat(int $santriId, array $jenis): Collection
    {
        return LaporanKepribadian::query()->withoutGlobalScope('unit')->where('santri_id', $santriId)->where('status', StatusLaporanKepribadian::Terbit->value)->get()
            ->filter(fn (LaporanKepribadian $l): bool => array_intersect($jenis, $l->data['talenta']['potensi']['sumber'] ?? []) !== [])->values()->toBase();
    }
}
