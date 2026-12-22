<?php

namespace App\Queries\Ujian;

use App\Enums\StatusEvent;
use App\Models\UjianRuangSesi;
use App\Models\UjianSesiPengawas;
use Illuminate\Support\Carbon;

/**
 * Penugasan ujian milik seorang pegawai mulai kemarin (Tahap 12C-2, D-151), untuk halaman Tugas Ujian di HP.
 */
final class TugasSaya
{
    /**
     * @return list<array{id: int, event: string, tanggal: Carbon, sesi: int, mulai: Carbon|null, selesai: Carbon|null,
     *     ruang: string|null, ruang_sesi_id: int|null, hadir: bool, cadangan: bool}>
     */
    public static function pengawas(int $pegawaiId): array
    {
        $tugas = UjianSesiPengawas::query()->where('pegawai_id', $pegawaiId)->where('status', 'bertugas')
            ->whereDate('tanggal', '>=', Carbon::yesterday())
            ->whereHas('event', fn ($q) => $q->whereNotIn('status', [StatusEvent::Selesai->value, StatusEvent::Arsip->value, StatusEvent::Draft->value]))
            ->with(['event:id,nama', 'ruangSesi.ruang'])->orderBy('tanggal')->orderBy('sesi_ke')->get();
        $cadanganSesi = UjianRuangSesi::query()->whereIn('ujian_event_id', $tugas->pluck('ujian_event_id')->unique())->get()
            ->groupBy(fn (UjianRuangSesi $r): string => $r->ujian_event_id.'|'.$r->tanggal->toDateString().'|'.$r->sesi_ke);

        return $tugas->map(function (UjianSesiPengawas $t) use ($cadanganSesi): array {
            $sesi = $t->ruangSesi ? collect([$t->ruangSesi]) : ($cadanganSesi[$t->ujian_event_id.'|'.$t->tanggal->toDateString().'|'.$t->sesi_ke] ?? collect());

            return [
                'id' => $t->id, 'event' => $t->event->nama, 'tanggal' => $t->tanggal, 'sesi' => $t->sesi_ke,
                'mulai' => $sesi->min('mulai'), 'selesai' => $sesi->max('selesai'), 'ruang' => $t->ruangSesi?->ruang->nama,
                'ruang_sesi_id' => $t->ujian_ruang_sesi_id, 'hadir' => $t->hadir_pada !== null, 'cadangan' => $t->ujian_ruang_sesi_id === null,
            ];
        })->values()->all();
    }
}
