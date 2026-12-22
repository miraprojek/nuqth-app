<?php

namespace App\Queries\Ujian;

use App\Enums\StatusGiliran;
use App\Models\UjianEvent;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use Illuminate\Support\Carbon;

/**
 * Data Layar Ruang Tunggu publik (Tahap 12C-2, D-158): per pos hanya kode, mata uji, nama kelompok, dan nomor giliran.
 * Sengaja tanpa nama, NIS, nomor peserta, atau kelas.
 */
final class LayarLisan
{
    /** @return list<array{pos: string, mapel: string, kelompok: string, sekarang: int|null, dipanggil: list<int>, berikut: int|null, sisa: int, final: bool}> */
    public static function untuk(UjianEvent $event, ?Carbon $kini = null): array
    {
        $kini ??= Carbon::now();
        $majelis = UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->whereDate('tanggal', $kini)
            ->with(['pos.mapel:id,nama', 'kelompok:id,nama'])->orderBy('mulai')->get()
            // Per pos: majelis yang sedang berjalan, kalau tidak ada yang berikutnya hari ini.
            ->groupBy('ujian_lisan_pos_id')
            ->map(fn ($d) => $d->first(fn (UjianLisanMajelis $m): bool => $m->selesai->greaterThanOrEqualTo($kini)) ?? $d->last());
        $giliran = UjianLisanGiliran::query()->whereIn('ujian_lisan_majelis_id', $majelis->pluck('id'))->orderBy('posisi')
            ->get(['id', 'ujian_lisan_majelis_id', 'nomor', 'posisi', 'status'])->groupBy('ujian_lisan_majelis_id');

        return $majelis->sortBy(fn (UjianLisanMajelis $m): string => $m->pos->kode)->map(function (UjianLisanMajelis $m) use ($giliran): array {
            $g = $giliran[$m->id] ?? collect();
            $menunggu = $g->where('status', StatusGiliran::Menunggu);

            return [
                'pos' => $m->pos->kode, 'mapel' => $m->pos->mapel->nama, 'kelompok' => $m->kelompok->nama,
                'sekarang' => $g->firstWhere('status', StatusGiliran::Berlangsung)?->nomor,
                'dipanggil' => $g->where('status', StatusGiliran::Dipanggil)->pluck('nomor')->unique()->values()->all(),
                'berikut' => $menunggu->first()?->nomor, 'sisa' => $menunggu->pluck('nomor')->unique()->count(), 'final' => $m->final_pada !== null,
            ];
        })->values()->all();
    }
}
