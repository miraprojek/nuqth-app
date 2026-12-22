<?php

namespace App\Queries\Ujian;

use App\Enums\StatusEvent;
use App\Models\Santri;
use App\Models\UjianEventPeserta;
use App\Models\UjianLisanGiliran;
use App\Models\UjianTulisJadwal;
use Illuminate\Support\Carbon;

/**
 * Jadwal ujian tulis & giliran lisan milik satu santri untuk portal (Tahap 12C-2, D-158): hanya event yang sudah
 * diumumkan (bukan draf/arsip) dan mulai hari ini.
 */
final class UjianSantri
{
    /** @return array{tulis: list<array{tanggal: Carbon, mulai: Carbon, selesai: Carbon, mapel: string, ruang: string|null, kursi: int|null}>, lisan: list<array{tanggal: Carbon, jam: Carbon|null, pos: string, mapel: string, ruang: string|null, nomor: int}>} */
    public static function untuk(Santri $santri): array
    {
        $peserta = UjianEventPeserta::query()->where('santri_id', $santri->id)
            ->whereHas('event', fn ($q) => $q->whereIn('status', [StatusEvent::Persiapan->value, StatusEvent::Berlangsung->value]))
            ->with('ruang:id,nama')->get();

        $tulis = $peserta->flatMap(fn (UjianEventPeserta $p) => UjianTulisJadwal::query()->where('ujian_event_id', $p->ujian_event_id)
            ->whereDate('tanggal', '>=', Carbon::today())->whereHas('kelas', fn ($q) => $q->where('kelas_id', $p->kelas_id))
            ->with('mapel:id,nama')->orderBy('mulai')->get()
            ->map(fn (UjianTulisJadwal $j): array => ['tanggal' => $j->tanggal, 'mulai' => $j->mulai, 'selesai' => $j->selesai, 'mapel' => $j->mapel->nama,
                'ruang' => $p->ruang?->nama, 'kursi' => $p->kursi]));

        $lisan = UjianLisanGiliran::query()->whereIn('ujian_event_peserta_id', $peserta->modelKeys())
            ->whereHas('majelis', fn ($q) => $q->whereDate('tanggal', '>=', Carbon::today()))
            ->with(['majelis.pos.mapel:id,nama', 'majelis.pos.ruang:id,nama'])->get()
            ->map(fn (UjianLisanGiliran $g): array => ['tanggal' => $g->majelis->tanggal, 'jam' => $g->jam_rencana ?? $g->majelis->mulai, 'pos' => $g->majelis->pos->kode,
                'mapel' => $g->majelis->pos->mapel->nama, 'ruang' => $g->majelis->pos->ruang?->nama, 'nomor' => $g->nomor]);

        return [
            'tulis' => $tulis->sortBy(fn (array $t): int => $t['mulai']->getTimestamp())->values()->all(),
            'lisan' => $lisan->sortBy(fn (array $l): int => $l['jam']->getTimestamp())->values()->all(),
        ];
    }
}
