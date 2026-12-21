<?php

namespace App\Queries;

use App\Enums\Hari;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use Illuminate\Support\Facades\DB;

/**
 * Deteksi bentrok jadwal (SPEC §6.1, D-028). Dua slot bentrok bila harinya sama dan rentang
 * waktunya beririsan (bukan sekadar id jam yang sama), di tahun ajaran bernama sama lintas unit:
 * - kelas: kelas yang sama sudah punya pelajaran di waktu itu;
 * - ustadz: pengampu yang sama mengajar di kelas lain (termasuk unit lain);
 * - ruang: ruang yang sama dipakai kelas lain;
 * - santri: peserta kelas ini sedang belajar di rombel keduanya (pondok ↔ formal, D-136).
 *
 * Membaca tanpa global scope: bentrok dengan unit yang tidak terlihat pengguna tetap harus terdeteksi.
 */
final class BentrokJadwal
{
    /**
     * @return list<array{jenis: string, jadwal_id: int, pesan: string}>
     */
    public function cari(Kelas $kelas, int $hari, JamPelajaran $jam, ?int $pegawaiId, ?int $ruangId, ?int $kecualiJadwalId = null): array
    {
        $namaTahunAjaran = DB::table('tahun_ajaran')->where('id', $kelas->tahun_ajaran_id)->value('nama');

        $berbagi = $this->rombelBerbagiSantri($kelas->id);

        $rows = DB::table('jadwal as j')
            ->join('jam_pelajaran as jp', 'jp.id', '=', 'j.jam_pelajaran_id')
            ->join('kelas as k', 'k.id', '=', 'j.kelas_id')
            ->join('tahun_ajaran as ta', 'ta.id', '=', 'k.tahun_ajaran_id')
            ->join('units as u', 'u.id', '=', 'k.unit_id')
            ->join('mapel_kelas as mk', 'mk.id', '=', 'j.mapel_kelas_id')
            ->join('mapel as m', 'm.id', '=', 'mk.mapel_id')
            ->leftJoin('pegawai as p', 'p.id', '=', 'mk.pegawai_id')
            ->leftJoin('users as us', 'us.id', '=', 'p.user_id')
            ->leftJoin('ruang as r', 'r.id', '=', 'j.ruang_id')
            ->whereNull('k.deleted_at')
            ->whereNull('ta.deleted_at')
            ->where('ta.nama', $namaTahunAjaran)
            ->where('j.hari', $hari)
            ->where('jp.mulai', '<', $jam->selesai)
            ->where('jp.selesai', '>', $jam->mulai)
            ->when($kecualiJadwalId !== null, fn ($q) => $q->where('j.id', '!=', $kecualiJadwalId))
            ->where(function ($q) use ($kelas, $pegawaiId, $ruangId, $berbagi): void {
                $q->whereIn('j.kelas_id', [$kelas->id, ...array_keys($berbagi)]);

                if ($pegawaiId !== null) {
                    $q->orWhere('mk.pegawai_id', $pegawaiId);
                }

                if ($ruangId !== null) {
                    $q->orWhere('j.ruang_id', $ruangId);
                }
            })
            ->orderBy('jp.mulai')
            ->get([
                'j.id', 'j.kelas_id', 'j.ruang_id', 'mk.pegawai_id', 'k.nama as kelas', 'u.kode as unit',
                'm.nama as mapel', 'us.name as pengampu', 'r.nama as ruang', 'jp.mulai', 'jp.selesai',
            ]);

        $namaHari = Hari::from($hari)->getLabel();
        $hasil = [];

        foreach ($rows as $row) {
            $waktu = $namaHari.' '.substr((string) $row->mulai, 0, 5).'–'.substr((string) $row->selesai, 0, 5);
            $tempat = "{$row->mapel} di kelas {$row->kelas} ({$row->unit}), {$waktu}";

            if ((int) $row->kelas_id === $kelas->id) {
                $hasil[] = ['jenis' => 'kelas', 'jadwal_id' => (int) $row->id, 'pesan' => "Kelas {$kelas->nama} sudah ada pelajaran {$tempat}."];
            }

            if ($pegawaiId !== null && (int) $row->pegawai_id === $pegawaiId) {
                $hasil[] = ['jenis' => 'ustadz', 'jadwal_id' => (int) $row->id, 'pesan' => istilah('ustadz')." {$row->pengampu} sudah mengajar {$tempat}."];
            }

            if ($ruangId !== null && (int) $row->ruang_id === $ruangId) {
                $hasil[] = ['jenis' => 'ruang', 'jadwal_id' => (int) $row->id, 'pesan' => "Ruang {$row->ruang} sudah dipakai {$tempat}."];
            }

            if (isset($berbagi[(int) $row->kelas_id])) {
                ['jumlah' => $n, 'contoh' => $nama] = $berbagi[(int) $row->kelas_id];
                $lain = $n > 1 ? ' dan '.($n - 1).' '.mb_strtolower(istilah('santri')).' lain' : '';
                $hasil[] = ['jenis' => 'santri', 'jadwal_id' => (int) $row->id, 'pesan' => "{$nama}{$lain} sedang belajar {$tempat}."];
            }
        }

        return $hasil;
    }

    /**
     * Rombel lain yang berbagi peserta aktif dengan kelas ini.
     *
     * @return array<int, array{jumlah: int, contoh: string}>
     */
    private function rombelBerbagiSantri(int $kelasId): array
    {
        return DB::table('kelas_santri as a')->join('kelas_santri as b', 'b.santri_id', '=', 'a.santri_id')->join('santri as s', 's.id', '=', 'a.santri_id')
            ->where('a.kelas_id', $kelasId)->where('a.status', 'aktif')->where('b.status', 'aktif')->where('b.kelas_id', '!=', $kelasId)
            ->whereNull('s.deleted_at')->where('s.status', 'aktif')
            ->groupBy('b.kelas_id')->selectRaw('b.kelas_id, count(*) as jumlah, min(s.nama) as contoh')->get()
            ->mapWithKeys(fn (object $x): array => [(int) $x->kelas_id => ['jumlah' => (int) $x->jumlah, 'contoh' => (string) $x->contoh]])->all();
    }

    /**
     * Benturan pertama antara jadwal dua kelas pada periode setara (nama tahun ajaran sama), untuk santri
     * yang akan berada di keduanya. null = aman.
     */
    public function antarKelas(int $kelasId, int $kelasLainId): ?string
    {
        $row = DB::table('jadwal as x')->join('jam_pelajaran as jx', 'jx.id', '=', 'x.jam_pelajaran_id')
            ->join('jadwal as y', 'y.hari', '=', 'x.hari')->join('jam_pelajaran as jy', 'jy.id', '=', 'y.jam_pelajaran_id')
            ->join('kelas as kx', 'kx.id', '=', 'x.kelas_id')->join('tahun_ajaran as tx', 'tx.id', '=', 'kx.tahun_ajaran_id')
            ->join('kelas as ky', 'ky.id', '=', 'y.kelas_id')->join('tahun_ajaran as ty', 'ty.id', '=', 'ky.tahun_ajaran_id')
            ->join('mapel_kelas as mx', 'mx.id', '=', 'x.mapel_kelas_id')->join('mapel as px', 'px.id', '=', 'mx.mapel_id')
            ->join('mapel_kelas as my', 'my.id', '=', 'y.mapel_kelas_id')->join('mapel as py', 'py.id', '=', 'my.mapel_id')
            ->where('x.kelas_id', $kelasId)->where('y.kelas_id', $kelasLainId)
            ->whereColumn('tx.nama', 'ty.nama')->whereColumn('jx.mulai', '<', 'jy.selesai')->whereColumn('jx.selesai', '>', 'jy.mulai')
            ->orderBy('x.hari')->orderBy('jx.mulai')
            ->first(['x.hari', 'jx.mulai', 'jx.selesai', 'px.nama as mapel', 'py.nama as mapel_lain', 'ky.nama as kelas_lain']);

        return $row === null ? null : sprintf('%s (%s %s–%s) berbenturan dengan %s di %s', $row->mapel, Hari::from((int) $row->hari)->getLabel(),
            substr((string) $row->mulai, 0, 5), substr((string) $row->selesai, 0, 5), $row->mapel_lain, $row->kelas_lain);
    }
}
