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
 * - ruang: ruang yang sama dipakai kelas lain.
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
            ->where('ta.nama', $namaTahunAjaran)
            ->where('j.hari', $hari)
            ->where('jp.mulai', '<', $jam->selesai)
            ->where('jp.selesai', '>', $jam->mulai)
            ->when($kecualiJadwalId !== null, fn ($q) => $q->where('j.id', '!=', $kecualiJadwalId))
            ->where(function ($q) use ($kelas, $pegawaiId, $ruangId): void {
                $q->where('j.kelas_id', $kelas->id);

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
        }

        return $hasil;
    }
}
