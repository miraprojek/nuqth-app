<?php

namespace App\Queries\Ujian;

use App\Models\UjianEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Waktu sibuk petugas & ruang ujian lintas event (Tahap 12C-2): pengawas tulis (termasuk cadangan), pengawas CBT,
 * penguji lisan, dan pemakaian ruang. Dipakai radar dan pembagi pengawas/penguji agar aturan bentroknya satu.
 *
 * @phpstan-type Sibuk array{orang: string, event_id: int, mulai: Carbon, selesai: Carbon, label: string, jenis: 'tulis'|'cbt'|'lisan'}
 */
final class PetugasUjian
{
    /**
     * Interval sibuk pegawai/santri pada rentang tanggal. Kunci orang: "p{pegawai_id}" atau "s{santri_id}".
     *
     * @return list<Sibuk>
     */
    public static function sibuk(string $dari, string $sampai): array
    {
        $hasil = [];

        // Pengawas tulis: ruang-sesi punya jam sendiri; cadangan memakai rentang jadwal sesi itu.
        $rentang = DB::table('ujian_tulis_jadwal')->whereNull('deleted_at')->whereBetween('tanggal', [$dari, $sampai])
            ->groupBy('ujian_event_id', 'tanggal', 'sesi_ke')->selectRaw('ujian_event_id, tanggal, sesi_ke, min(mulai) as mulai, max(selesai) as selesai');
        $pengawas = DB::table('ujian_sesi_pengawas as sp')->join('ujian_event as e', 'e.id', '=', 'sp.ujian_event_id')
            ->leftJoin('ujian_ruang_sesi as rs', 'rs.id', '=', 'sp.ujian_ruang_sesi_id')->leftJoin('ruang as r', 'r.id', '=', 'rs.ruang_id')
            ->leftJoinSub($rentang, 'rj', fn ($j) => $j->on('rj.ujian_event_id', '=', 'sp.ujian_event_id')->on('rj.tanggal', '=', 'sp.tanggal')->on('rj.sesi_ke', '=', 'sp.sesi_ke'))
            ->whereNull('e.deleted_at')->where('sp.status', 'bertugas')->whereBetween('sp.tanggal', [$dari, $sampai])
            ->get(['sp.pegawai_id', 'sp.ujian_event_id', 'sp.sesi_ke', 'e.nama as event', 'r.nama as ruang', 'rs.mulai as rs_mulai', 'rs.selesai as rs_selesai', 'rj.mulai as rj_mulai', 'rj.selesai as rj_selesai']);

        foreach ($pengawas as $p) {
            $mulai = $p->rs_mulai ?? $p->rj_mulai;
            $selesai = $p->rs_selesai ?? $p->rj_selesai;

            if ($mulai !== null && $selesai !== null) {
                $hasil[] = ['orang' => 'p'.$p->pegawai_id, 'event_id' => (int) $p->ujian_event_id, 'mulai' => Carbon::parse($mulai), 'selesai' => Carbon::parse($selesai),
                    'label' => ($p->ruang ? "mengawas {$p->ruang}" : 'cadangan pengawas')." sesi {$p->sesi_ke} ({$p->event})", 'jenis' => 'tulis'];
            }
        }

        $cbt = DB::table('ujian_pengawas as up')->join('ujian as u', 'u.id', '=', 'up.ujian_id')->whereNull('u.deleted_at')->whereNotNull('u.mulai')
            ->whereBetween('u.mulai', [$dari.' 00:00:00', $sampai.' 23:59:59'])
            ->get(['up.pegawai_id', 'u.ujian_event_id', 'u.judul', 'u.mulai', 'u.selesai', 'u.sesi_json', 'u.durasi_menit', 'u.batas_telat_menit']);

        foreach ($cbt as $u) {
            $sesi = json_decode((string) $u->sesi_json, true);
            $awal = Carbon::parse(is_array($sesi) && $sesi !== [] ? min($sesi) : $u->mulai);
            $akhir = is_array($sesi) && $sesi !== [] ? Carbon::parse(max($sesi))->addMinutes((int) $u->durasi_menit + (int) $u->batas_telat_menit)
                : ($u->selesai !== null ? Carbon::parse($u->selesai) : $awal->copy()->addMinutes((int) $u->durasi_menit));
            $hasil[] = ['orang' => 'p'.$u->pegawai_id, 'event_id' => (int) $u->ujian_event_id, 'mulai' => $awal, 'selesai' => $akhir, 'label' => "mengawas CBT {$u->judul}", 'jenis' => 'cbt'];
        }

        $penguji = DB::table('ujian_lisan_penguji as pg')->join('ujian_lisan_pos as pos', 'pos.id', '=', 'pg.ujian_lisan_pos_id')
            ->join('ujian_lisan_majelis as lm', fn ($j) => $j->on('lm.ujian_lisan_pos_id', '=', 'pg.ujian_lisan_pos_id')->on('lm.tanggal', '=', 'pg.tanggal'))
            ->whereBetween('pg.tanggal', [$dari, $sampai])
            ->groupBy('pg.pegawai_id', 'pg.santri_id', 'pos.ujian_event_id', 'pos.kode', 'lm.tanggal', 'lm.sesi_ke')
            ->selectRaw('pg.pegawai_id, pg.santri_id, pos.ujian_event_id, pos.kode, min(lm.mulai) as mulai, max(lm.selesai) as selesai')->get();

        foreach ($penguji as $g) {
            $hasil[] = ['orang' => $g->pegawai_id !== null ? 'p'.$g->pegawai_id : 's'.$g->santri_id, 'event_id' => (int) $g->ujian_event_id,
                'mulai' => Carbon::parse($g->mulai), 'selesai' => Carbon::parse($g->selesai), 'label' => "menguji pos {$g->kode}", 'jenis' => 'lisan'];
        }

        return $hasil;
    }

    /**
     * Kegiatan lain pegawai yang menabrak rentang ini (null = bebas). Tugas pengawas tulis event ini sendiri diabaikan:
     * yang itu dijaga indeks unik per sesi.
     */
    public static function bentrokPegawai(int $pegawaiId, Carbon $mulai, Carbon $selesai, int $eventId): ?string
    {
        foreach (self::sibuk($mulai->toDateString(), $selesai->toDateString()) as $s) {
            if ($s['orang'] === 'p'.$pegawaiId && ($s['event_id'] !== $eventId || $s['jenis'] !== 'tulis') && $s['mulai']->lt($selesai) && $mulai->lt($s['selesai'])) {
                return $s['label'];
            }
        }

        return null;
    }

    /**
     * Temuan radar petugas & ruang untuk event ini.
     *
     * @return list<array{kode: string, tingkat: 'merah'|'kuning', pesan: string, jadwal_id: int|null}>
     */
    public static function bentrok(UjianEvent $event): array
    {
        $dari = $event->tanggal_mulai->toDateString();
        $sampai = $event->tanggal_selesai->toDateString();
        $temuan = [];
        $nama = self::nama();

        $sibuk = self::sibuk($dari, $sampai);
        $perOrang = [];

        foreach ($sibuk as $s) {
            $perOrang[$s['orang']][] = $s;
        }

        foreach ($perOrang as $orang => $daftar) {
            usort($daftar, fn (array $a, array $b): int => $a['mulai'] <=> $b['mulai']);
            $n = count($daftar);

            for ($i = 0; $i < $n; $i++) {
                for ($k = $i + 1; $k < $n && $daftar[$k]['mulai']->lt($daftar[$i]['selesai']); $k++) {
                    [$a, $b] = [$daftar[$i], $daftar[$k]];

                    if ($a['event_id'] !== $event->id && $b['event_id'] !== $event->id) {
                        continue;
                    }

                    $kode = $a['jenis'] === 'lisan' || $b['jenis'] === 'lisan' ? 'PENGUJI_DOBEL' : 'PENGAWAS_DOBEL';
                    $temuan[] = RadarUjian::temuan($kode, 'merah', sprintf('%s %s dan %s pada %s.', $nama($orang), $a['label'], $b['label'], $a['mulai']->translatedFormat('l, d M H.i')));
                }
            }
        }

        // Ruang: ruang-sesi event ini vs ruang-sesi event lain dan pos lisan pada jam yang sama.
        $ruang = DB::table('ujian_ruang_sesi as a')->join('ruang as r', 'r.id', '=', 'a.ruang_id')->where('a.ujian_event_id', $event->id)
            ->join('ujian_ruang_sesi as b', fn ($j) => $j->on('b.ruang_id', '=', 'a.ruang_id')->on('b.ujian_event_id', '!=', 'a.ujian_event_id')->on('b.mulai', '<', 'a.selesai')->on('a.mulai', '<', 'b.selesai'))
            ->join('ujian_event as e', 'e.id', '=', 'b.ujian_event_id')->whereNull('e.deleted_at')
            ->get(['r.nama', 'a.mulai', 'e.nama as event']);

        foreach ($ruang as $x) {
            $temuan[] = RadarUjian::temuan('RUANG_BENTROK', 'merah', "Ruang {$x->nama} juga dipakai {$x->event} pada ".Carbon::parse($x->mulai)->translatedFormat('l, d M H.i').'.');
        }

        $ruangLisan = DB::table('ujian_ruang_sesi as a')->join('ruang as r', 'r.id', '=', 'a.ruang_id')->where('a.ujian_event_id', $event->id)
            ->join('ujian_lisan_pos as pos', 'pos.ruang_id', '=', 'a.ruang_id')
            ->join('ujian_lisan_majelis as lm', fn ($j) => $j->on('lm.ujian_lisan_pos_id', '=', 'pos.id')->on('lm.mulai', '<', 'a.selesai')->on('a.mulai', '<', 'lm.selesai'))
            ->distinct()->get(['r.nama', 'a.mulai', 'pos.kode']);

        foreach ($ruangLisan as $x) {
            $temuan[] = RadarUjian::temuan('RUANG_BENTROK', 'merah', "Ruang {$x->nama} dipakai ujian tulis dan pos lisan {$x->kode} pada ".Carbon::parse($x->mulai)->translatedFormat('l, d M H.i').'.');
        }

        // Pengawas mengawasi ruang berisi peserta mapel yang ia ampu sendiri.
        $sendiri = DB::table('ujian_sesi_pengawas as sp')->join('ujian_ruang_sesi as rs', 'rs.id', '=', 'sp.ujian_ruang_sesi_id')->join('ruang as r', 'r.id', '=', 'rs.ruang_id')
            ->join('ujian_tulis_jadwal as j', fn ($q) => $q->on('j.ujian_event_id', '=', 'sp.ujian_event_id')->on('j.tanggal', '=', 'sp.tanggal')->on('j.sesi_ke', '=', 'sp.sesi_ke'))
            ->join('ujian_tulis_jadwal_kelas as jk', 'jk.ujian_tulis_jadwal_id', '=', 'j.id')->join('mapel_kelas as mk', 'mk.id', '=', 'jk.mapel_kelas_id')
            ->join('mapel as m', 'm.id', '=', 'j.mapel_id')
            ->whereColumn('mk.pegawai_id', 'sp.pegawai_id')->where('sp.ujian_event_id', $event->id)->where('sp.status', 'bertugas')->whereNull('j.deleted_at')
            ->whereExists(fn ($q) => $q->from('ujian_event_peserta as p')->whereColumn('p.ujian_event_id', 'sp.ujian_event_id')->whereColumn('p.ruang_id', 'rs.ruang_id')->whereColumn('p.kelas_id', 'jk.kelas_id'))
            ->distinct()->get(['sp.pegawai_id', 'r.nama as ruang', 'm.nama as mapel', 'j.id', 'j.mulai']);

        foreach ($sendiri as $x) {
            $temuan[] = RadarUjian::temuan('AWASI_MAPEL_SENDIRI', 'kuning', sprintf('%s mengawasi %s saat ujian %s yang ia ampu (%s).', $nama('p'.$x->pegawai_id), $x->ruang, $x->mapel, Carbon::parse($x->mulai)->translatedFormat('D d M H.i')), (int) $x->id);
        }

        return $temuan;
    }

    /** @return \Closure(string): string */
    private static function nama(): \Closure
    {
        $cache = [];

        return function (string $orang) use (&$cache): string {
            return $cache[$orang] ??= (string) (str_starts_with($orang, 'p')
                ? DB::table('pegawai as p')->join('users as u', 'u.id', '=', 'p.user_id')->where('p.id', (int) substr($orang, 1))->value('u.name')
                : DB::table('santri')->where('id', (int) substr($orang, 1))->value('nama'));
        };
    }
}
