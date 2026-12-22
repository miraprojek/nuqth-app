<?php

namespace App\Support\Ujian;

use App\Enums\Kesukaran;
use App\Models\UjianEvent;
use App\Models\UjianRuangSesi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data dasar ujian tulis satu event (Tahap 12C-2): slot sesi, hari ujian, butir (mapel × tingkat), dan rombel yang
 * berbagi santri. Dipakai penyusun jadwal, radar, kesiapan, dan halaman jadwal agar aturannya satu.
 *
 * @phpstan-type ButirTulis array{kunci: string, mapel_id: int, tingkat: int, nama: string, bobot: int, rombel: array<int, int>}
 */
final class TataTulis
{
    /** Sesi bawaan bila pengaturan belum diisi. */
    public const SLOT_BAWAAN = [['mulai' => '07:30', 'selesai' => '09:00'], ['mulai' => '09:30', 'selesai' => '11:00']];

    /** @return array{slot: list<array{mulai: string, selesai: string}>, maks_sesi_hari: int, pengawas_per_ruang: int, cadangan_per_sesi: int, mapel_nonaktif: list<int>, pola_kursi: string} */
    public static function atur(UjianEvent $event): array
    {
        $a = $event->atur('tulis', ['slot' => self::SLOT_BAWAAN, 'pengawas_per_ruang' => 1, 'cadangan_per_sesi' => 1, 'mapel_nonaktif' => [], 'pola_kursi' => 'silang_kelas']);
        $slot = array_values(array_filter((array) $a['slot'], fn (mixed $s): bool => is_array($s) && isset($s['mulai'], $s['selesai']))) ?: self::SLOT_BAWAAN;

        return [
            'slot' => array_map(fn (array $s): array => ['mulai' => substr((string) $s['mulai'], 0, 5), 'selesai' => substr((string) $s['selesai'], 0, 5)], $slot),
            'maks_sesi_hari' => max(1, (int) ($a['maks_sesi_hari'] ?? count($slot))),
            'pengawas_per_ruang' => max(1, (int) $a['pengawas_per_ruang']),
            'cadangan_per_sesi' => max(0, (int) $a['cadangan_per_sesi']),
            'mapel_nonaktif' => array_values(array_map(intval(...), (array) $a['mapel_nonaktif'])),
            'pola_kursi' => (string) $a['pola_kursi'],
        ];
    }

    /** @return list<string> tanggal ujian; Minggu dilewati kecuali event mengizinkan */
    public static function hari(UjianEvent $event): array
    {
        $hari = [];

        for ($t = $event->tanggal_mulai->copy(); $t->lte($event->tanggal_selesai); $t->addDay()) {
            if ($event->termasuk_minggu || ! $t->isSunday()) {
                $hari[] = $t->toDateString();
            }
        }

        return $hari;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function waktu(UjianEvent $event, string $tanggal, int $sesi): array
    {
        $slot = self::atur($event)['slot'][$sesi - 1] ?? self::SLOT_BAWAAN[0];

        return [Carbon::parse("{$tanggal} {$slot['mulai']}"), Carbon::parse("{$tanggal} {$slot['selesai']}")];
    }

    /**
     * Butir yang wajib dijadwalkan: mapel yang diajarkan di rombel event, tanpa mapel tidak diujikan tulis,
     * mapel dinonaktifkan di event, P5, dan mapel 0 SKS (terintegrasi).
     *
     * @return array<string, ButirTulis>
     */
    public static function butir(UjianEvent $event): array
    {
        $nonaktif = self::atur($event)['mapel_nonaktif'];
        $baris = DB::table('mapel_kelas as mk')->join('kelas as k', 'k.id', '=', 'mk.kelas_id')->join('mapel as m', 'm.id', '=', 'mk.mapel_id')
            ->join('ujian_event_kelas as ek', 'ek.kelas_id', '=', 'k.id')->where('ek.ujian_event_id', $event->id)
            ->whereNull('m.deleted_at')->whereNull('k.deleted_at')->where('m.non_tulis', false)->where('m.is_kokurikuler', false)
            ->where(fn ($q) => $q->whereNull('m.bobot_sks')->orWhere('m.bobot_sks', '>', 0))
            ->when($nonaktif !== [], fn ($q) => $q->whereNotIn('m.id', $nonaktif))
            ->orderBy('k.tingkat')->orderBy('m.urutan')->orderBy('m.nama')->orderBy('k.id')
            ->get(['mk.id as mk', 'k.id as kelas', 'k.tingkat', 'm.id as mapel', 'm.nama', 'm.kesukaran']);

        $butir = [];

        foreach ($baris as $b) {
            $kunci = "{$b->mapel}-{$b->tingkat}";
            $butir[$kunci] ??= ['kunci' => $kunci, 'mapel_id' => (int) $b->mapel, 'tingkat' => (int) $b->tingkat, 'nama' => (string) $b->nama,
                'bobot' => (Kesukaran::tryFrom((string) $b->kesukaran) ?? Kesukaran::Sedang)->bobot(), 'rombel' => []];
            $butir[$kunci]['rombel'][(int) $b->kelas] = (int) $b->mk;
        }

        return $butir;
    }

    /**
     * Kegiatan ujian lain yang menyita waktu rombel: CBT, ujian tulis event lain, dan majelis lisan.
     * CBT bergiliran dianggap menyita rentang sesi pertama sampai terakhir (aman: tidak tahu sesi tiap santri).
     *
     * @param  list<int>  $kelasIds
     * @return list<array{kelas_id: int, mulai: Carbon, selesai: Carbon, label: string}>
     */
    public static function kegiatanLain(UjianEvent $event, array $kelasIds, bool $termasukTulisSendiri = false): array
    {
        if ($kelasIds === []) {
            return [];
        }

        $dari = $event->tanggal_mulai->copy()->startOfDay();
        $sampai = $event->tanggal_selesai->copy()->endOfDay();
        $hasil = [];

        $cbt = DB::table('ujian as u')->join('ujian_kelas as uk', 'uk.ujian_id', '=', 'u.id')->join('mapel as m', 'm.id', '=', 'u.mapel_id')
            ->whereNull('u.deleted_at')->whereIn('uk.kelas_id', $kelasIds)->whereNotNull('u.mulai')->whereBetween('u.mulai', [$dari->copy()->subDay(), $sampai])
            ->get(['uk.kelas_id', 'u.mulai', 'u.selesai', 'u.sesi_json', 'u.durasi_menit', 'u.batas_telat_menit', 'm.nama']);

        foreach ($cbt as $u) {
            $sesi = json_decode((string) $u->sesi_json, true);
            $awal = Carbon::parse(is_array($sesi) && $sesi !== [] ? min($sesi) : $u->mulai);
            $akhir = is_array($sesi) && $sesi !== []
                ? Carbon::parse(max($sesi))->addMinutes((int) $u->durasi_menit + (int) $u->batas_telat_menit)
                : ($u->selesai !== null ? Carbon::parse($u->selesai) : $awal->copy()->addMinutes((int) $u->durasi_menit));
            $hasil[] = ['kelas_id' => (int) $u->kelas_id, 'mulai' => $awal, 'selesai' => $akhir, 'label' => "CBT {$u->nama}"];
        }

        $tulis = DB::table('ujian_tulis_jadwal as j')->join('ujian_tulis_jadwal_kelas as jk', 'jk.ujian_tulis_jadwal_id', '=', 'j.id')
            ->join('ujian_event as e', 'e.id', '=', 'j.ujian_event_id')->join('mapel as m', 'm.id', '=', 'j.mapel_id')
            ->whereNull('j.deleted_at')->whereNull('e.deleted_at')->whereIn('jk.kelas_id', $kelasIds)->whereBetween('j.tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->when(! $termasukTulisSendiri, fn ($q) => $q->where('j.ujian_event_id', '!=', $event->id))
            ->get(['jk.kelas_id', 'j.mulai', 'j.selesai', 'm.nama', 'e.nama as event']);

        foreach ($tulis as $j) {
            $hasil[] = ['kelas_id' => (int) $j->kelas_id, 'mulai' => Carbon::parse($j->mulai), 'selesai' => Carbon::parse($j->selesai), 'label' => "Tulis {$j->nama} ({$j->event})"];
        }

        $lisan = DB::table('ujian_lisan_majelis as lm')->join('ujian_event_peserta as p', 'p.lisan_kelompok_id', '=', 'lm.ujian_lisan_kelompok_id')
            ->join('ujian_lisan_pos as pos', 'pos.id', '=', 'lm.ujian_lisan_pos_id')->join('mapel as m', 'm.id', '=', 'pos.mapel_id')
            ->whereIn('p.kelas_id', $kelasIds)->whereBetween('lm.tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->distinct()->get(['p.kelas_id', 'lm.mulai', 'lm.selesai', 'pos.kode', 'm.nama']);

        foreach ($lisan as $l) {
            $hasil[] = ['kelas_id' => (int) $l->kelas_id, 'mulai' => Carbon::parse($l->mulai), 'selesai' => Carbon::parse($l->selesai), 'label' => "Lisan {$l->kode} {$l->nama}"];
        }

        return $hasil;
    }

    /**
     * Rombel lain (di mana pun) yang berbagi santri aktif dengan rombel ini (dua rombel 12B).
     *
     * @param  list<int>  $kelasIds
     * @return array<int, list<int>>
     */
    public static function tetangga(array $kelasIds): array
    {
        if ($kelasIds === []) {
            return [];
        }

        $hasil = [];
        $baris = DB::table('kelas_santri as a')->join('kelas_santri as b', 'b.santri_id', '=', 'a.santri_id')->join('santri as s', 's.id', '=', 'a.santri_id')
            ->whereIn('a.kelas_id', $kelasIds)->where('a.status', 'aktif')->where('b.status', 'aktif')->whereColumn('b.kelas_id', '!=', 'a.kelas_id')
            ->whereNull('s.deleted_at')->where('s.status', 'aktif')->distinct()->get(['a.kelas_id as a', 'b.kelas_id as b']);

        foreach ($baris as $x) {
            $hasil[(int) $x->a][] = (int) $x->b;
        }

        return $hasil;
    }

    /**
     * Satuan hari-H (D-149): ruang × sesi yang benar-benar dipakai, yaitu ruang berisi peserta yang rombelnya punya
     * jadwal di sesi itu. Baris baru dibuat, jam diperbarui, dan baris yang tak lagi dipakai dihapus selama belum ada
     * berita acara final atau kehadiran pengawas. Hanya dipanggil dari Action (di dalam transaksinya).
     *
     * @return Collection<int, UjianRuangSesi>
     */
    public static function sinkronRuangSesi(UjianEvent $event): Collection
    {
        $perlu = DB::table('ujian_tulis_jadwal as j')->join('ujian_tulis_jadwal_kelas as jk', 'jk.ujian_tulis_jadwal_id', '=', 'j.id')
            ->join('ujian_event_peserta as p', fn ($q) => $q->on('p.kelas_id', '=', 'jk.kelas_id')->on('p.ujian_event_id', '=', 'j.ujian_event_id'))
            ->where('j.ujian_event_id', $event->id)->whereNull('j.deleted_at')->whereNotNull('p.ruang_id')
            ->groupBy('j.tanggal', 'j.sesi_ke', 'p.ruang_id')
            ->selectRaw('j.tanggal, j.sesi_ke, p.ruang_id, min(j.mulai) as mulai, max(j.selesai) as selesai')->get();
        $simpan = [];

        foreach ($perlu as $x) {
            $rs = UjianRuangSesi::query()->updateOrCreate(
                ['ujian_event_id' => $event->id, 'tanggal' => Carbon::parse($x->tanggal)->toDateString(), 'sesi_ke' => (int) $x->sesi_ke, 'ruang_id' => (int) $x->ruang_id],
                ['mulai' => $x->mulai, 'selesai' => $x->selesai],
            );
            $simpan[] = $rs->id;
        }

        UjianRuangSesi::query()->where('ujian_event_id', $event->id)->whereNotIn('id', $simpan)->whereNull('ba_final_pada')
            ->whereDoesntHave('pengawas', fn ($q) => $q->whereNotNull('hadir_pada'))
            ->whereDoesntHave('amplop')->delete(); // rantai amplop hanya-tambah tak boleh ikut terhapus

        return UjianRuangSesi::query()->where('ujian_event_id', $event->id)->with('ruang')->orderBy('tanggal')->orderBy('sesi_ke')->orderBy('ruang_id')->get();
    }
}
