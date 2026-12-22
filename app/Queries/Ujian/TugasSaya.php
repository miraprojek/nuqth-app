<?php

namespace App\Queries\Ujian;

use App\Enums\PeranPenguji;
use App\Enums\StatusEvent;
use App\Models\Santri;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPenguji;
use App\Models\UjianRuangSesi;
use App\Models\UjianSesiPengawas;
use App\Models\User;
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

    /**
     * Majelis lisan tempat pengguna menjadi penguji (pegawai atau santri senior), mulai kemarin.
     *
     * @return list<array{id: int, event: string, tanggal: Carbon, sesi: int, mulai: Carbon, selesai: Carbon, pos: string, mapel: string, kelompok: string, ketua: bool, final: bool}>
     */
    public static function penguji(User $user): array
    {
        $pegawai = $user->pegawai?->id;
        $santri = Santri::query()->withoutGlobalScopes()->where('user_id', $user->id)->value('id');

        if ($pegawai === null && $santri === null) {
            return [];
        }

        $tugas = UjianLisanPenguji::query()->whereDate('tanggal', '>=', Carbon::yesterday())
            ->where(fn ($q) => $q->when($pegawai !== null, fn ($w) => $w->orWhere('pegawai_id', $pegawai))->when($santri !== null, fn ($w) => $w->orWhere('santri_id', $santri)))
            ->get();

        return $tugas->flatMap(fn (UjianLisanPenguji $u) => UjianLisanMajelis::query()->where('ujian_lisan_pos_id', $u->ujian_lisan_pos_id)->whereDate('tanggal', $u->tanggal)
            ->whereHas('event', fn ($q) => $q->whereNotIn('status', [StatusEvent::Selesai->value, StatusEvent::Arsip->value, StatusEvent::Draft->value]))
            ->with(['event:id,nama', 'pos.mapel:id,nama', 'kelompok:id,nama'])->get()
            ->map(fn (UjianLisanMajelis $m): array => ['id' => $m->id, 'event' => $m->event->nama, 'tanggal' => $m->tanggal, 'sesi' => $m->sesi_ke, 'mulai' => $m->mulai,
                'selesai' => $m->selesai, 'pos' => $m->pos->kode, 'mapel' => $m->pos->mapel->nama, 'kelompok' => $m->kelompok->nama,
                'ketua' => $u->peran === PeranPenguji::Ketua, 'final' => $m->final_pada !== null]))
            ->sortBy(fn (array $m): string => $m['mulai']->format('YmdHi'))->values()->all();
    }
}
