<?php

namespace App\Mcp\Resources;

use App\Mcp\Servers\PondokServer;
use Laravel\Mcp\Response;

final class StrukturData extends SumberAgent
{
    protected string $name = 'struktur-data';

    protected string $title = 'Struktur data & peta tool';

    protected string $uri = 'pondok://struktur-data';

    protected string $description = 'Entitas utama (santri, kelas, jadwal, tagihan, …), hubungan id-nya, dan tool yang membaca/menulisnya.';

    public function handle(): Response
    {
        $baris = ['# Struktur data NUQTH', '', 'Uang selalu integer rupiah. Tanggal YYYY-MM-DD. Id adalah bilangan bulat.', '',
            '| Entitas | Kunci | Hubungan | Tool |', '| --- | --- | --- | --- |',
            '| Santri | santri_id | unit_id, kelas_id, wali[] | santri_cari, santri_detail, santri_ringkasan_360 |',
            '| Kelas | kelas_id | unit_id, tahun_ajaran_id, wali_kelas | jadwal_kelas, absensi_rekap, nilai_rekap |',
            '| Jadwal | jadwal_id | kelas_id, mapel_kelas_id, jam ke | jadwal_kelas, jurnal_mengajar_isi |',
            '| Nilai | mapel_kelas_id + semester (1/2) | santri_id, komponen_nilai_id | nilai_rekap, nilai_input_batch |',
            '| Setoran hafalan | id | santri_id, halaqah_id, surah:ayat | tahfidz_progres, tahfidz_catat_setoran |',
            '| Izin santri | izin_id | santri_id, jenis, status | izin_santri_daftar, izin_santri_putuskan |',
            '| Tagihan | tagihan_id | santri_id, tagihan_jenis_id, periode | tagihan_tunggakan, tagihan_draf_massal |',
            '| Bukti transfer | bukti_transfer_id | santri_id → tagihan | bukti_transfer_menunggu, bukti_transfer_verifikasi |',
            '| Pengumuman | pengumuman_id | target peran/kelas/wali | pengumuman_draf, pengumuman_terbitkan |',
            '| Tiket bantuan | tiket_id | pelapor | tiket_daftar_belum_dijawab, tiket_jawab |',
            '| Pendaftar SPMB | spmb_pendaftar_id | gelombang, jalur | spmb_pendaftar_daftar, spmb_set_status |',
            '| Aksi agent | agent_aksi_id | token | agent_aksi_status, agent_aksi_batalkan |',
            '', '## Tool terdaftar ('.count(PondokServer::TOOLS).')'];

        foreach (PondokServer::TOOLS as $kelas) {
            $t = app($kelas);
            $baris[] = "- `{$t->name()}` — {$t->risk()->value} · skop `{$t->scope()}`";
        }

        return Response::text(implode("\n", $baris));
    }
}
