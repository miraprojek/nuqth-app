<?php

namespace App\Api;

/**
 * Skema respons REST API v1 (JSON Schema 2020-12 di dalam OpenAPI 3.1, D-124). Satu sumber untuk
 * dokumentasi `/docs/api` dan tes kontrak: setiap bentuk `App\Api\Format` wajib cocok dengan skemanya.
 *
 * Notasi ringkas: `string`, `integer`, `number`, `boolean`, `date`, `datetime`, `object`, `string[]`,
 * `integer[]`, `@Nama` (rujukan), `@Nama[]` (larik rujukan), `enum:a|b`; awalan `?` = boleh null.
 */
final class Skema
{
    /** @return array<string, array<string, string>> */
    public static function ringkas(): array
    {
        return [
            'TokenSaya' => ['id' => 'integer', 'nama' => 'string', 'skop' => 'string[]', 'kedaluwarsa_pada' => '?datetime', 'terakhir_dipakai_pada' => '?datetime', 'pemilik' => '@PenggunaRingkas'],
            'PenggunaRingkas' => ['id' => 'integer', 'nama' => 'string', 'peran' => 'string[]'],
            'Dasbor' => ['santri_aktif' => 'integer', 'pegawai_aktif' => 'integer', 'kelas' => 'integer', 'hadir_hari_ini_persen' => '?number', 'rapor_pondok' => '?@RaporPondok'],
            'RaporPondok' => ['tanggal' => 'date', 'skor' => '?integer', 'bidang_cukup' => 'integer', 'rincian' => '@IndikatorRapor[]'],
            'IndikatorRapor' => ['kode' => 'string', 'skor' => '?integer', 'cukup' => 'boolean'],
            'Antrean' => ['kunci' => 'string', 'judul' => 'string', 'jumlah' => 'integer', 'lampu' => 'enum:merah|kuning|hijau', 'tautan' => '?string'],
            'RekapKehadiranKelas' => ['kelas_id' => 'integer', 'kelas' => 'string', 'unit' => 'string', 'santri' => 'integer', 'hari_efektif' => 'integer', 'hadir' => 'integer', 'sakit' => 'integer', 'izin' => 'integer', 'alpa' => 'integer', 'dispensasi' => 'integer', 'tercatat' => 'integer', 'belum_tercatat' => 'integer', 'persen' => '?number'],

            'Santri' => ['id' => 'integer', 'nis' => 'string', 'nisn' => '?string', 'nama' => 'string', 'nama_panggilan' => '?string', 'jk' => 'enum:L|P', 'tempat_lahir' => '?string', 'tanggal_lahir' => '?date', 'status' => 'string', 'unit' => '@Rujukan', 'kelas' => '?@Rujukan', 'tanggal_masuk' => '?date', 'kode_unik_bayar' => 'integer'],
            'SantriRinci' => ['id' => 'integer', 'nis' => 'string', 'nisn' => '?string', 'nama' => 'string', 'nama_panggilan' => '?string', 'jk' => 'enum:L|P', 'tempat_lahir' => '?string', 'tanggal_lahir' => '?date', 'status' => 'string', 'unit' => '@Rujukan', 'kelas' => '?@Rujukan', 'tanggal_masuk' => '?date', 'kode_unik_bayar' => 'integer', 'alamat' => '?string', 'asal_sekolah' => '?string', 'nik_akhir' => '?string', 'wali' => '@WaliRingkas[]', 'rombel' => '@RombelRingkas[]'],
            'RombelRingkas' => ['id' => 'integer', 'nama' => 'string', 'tipe' => 'enum:pondok_tmi|formal', 'unit' => 'string'],
            'WaliRingkas' => ['id' => 'integer', 'nama' => 'string', 'hubungan' => 'string', 'phone' => '?string', 'email' => '?string', 'kontak_dimasking' => 'boolean'],
            'Rujukan' => ['id' => 'integer', 'nama' => 'string'],

            'Kelas' => ['id' => 'integer', 'nama' => 'string', 'tingkat' => 'integer', 'unit' => '@Rujukan', 'tahun_ajaran_id' => 'integer', 'wali_kelas' => '?@Rujukan', 'kapasitas' => 'integer', 'jumlah_santri' => 'integer', 'tipe_rombel' => 'enum:pondok_tmi|formal', 'program' => '?string'],
            'Mapel' => ['id' => 'integer', 'kode' => 'string', 'nama' => 'string', 'nama_arab' => '?string', 'kelompok' => 'string', 'kkm' => 'integer', 'unit' => '@Rujukan', 'rumpun' => 'string', 'bobot_sks' => '?integer'],
            'Jadwal' => ['id' => 'integer', 'hari' => 'string', 'kelas' => '@Rujukan', 'mapel' => '@Rujukan', 'jam_ke' => 'integer', 'mulai' => 'string', 'selesai' => 'string', 'ruang' => '?@Rujukan', 'rumpun' => 'string', 'tipe_rombel' => 'enum:pondok_tmi|formal'],
            'AbsensiHarian' => ['id' => 'integer', 'tanggal' => 'date', 'santri' => '@Rujukan', 'kelas' => '@Rujukan', 'status' => 'string', 'keterangan' => '?string', 'metode' => 'string'],
            'JurnalMengajar' => ['id' => 'integer', 'jadwal_id' => 'integer', 'kelas_id' => 'integer', 'tanggal' => 'date', 'materi' => 'string', 'catatan' => '?string', 'terverifikasi' => 'boolean'],

            'SetoranHafalan' => ['id' => 'integer', 'tanggal' => 'date', 'santri' => '@Rujukan', 'jenis' => 'string', 'surah_awal' => 'integer', 'ayat_awal' => 'integer', 'surah_akhir' => 'integer', 'ayat_akhir' => 'integer', 'jumlah_ayat' => 'integer', 'juz_awal' => 'integer', 'juz_akhir' => 'integer', 'nilai_kelancaran' => 'integer', 'nilai_tajwid' => 'integer', 'predikat' => 'string', 'lulus' => 'boolean', 'dibatalkan' => 'boolean'],
            'IzinSantri' => ['id' => 'integer', 'nomor' => '?string', 'santri' => '@Rujukan', 'jenis' => 'string', 'keperluan' => 'string', 'tujuan' => '?string', 'mulai' => 'datetime', 'rencana_kembali' => 'datetime', 'aktual_keluar' => '?datetime', 'aktual_kembali' => '?datetime', 'status' => 'string'],
            'Kamar' => ['id' => 'integer', 'nama' => 'string', 'lantai' => '?string', 'gedung' => '@Rujukan', 'kapasitas' => 'integer', 'terisi' => 'integer', 'musyrif' => '?@Rujukan', 'is_aktif' => 'boolean'],
            'Pelanggaran' => ['id' => 'integer', 'waktu' => 'datetime', 'santri' => '@Rujukan', 'kategori' => 'string', 'poin' => 'integer', 'uraian' => '?string', 'status' => 'string'],
            'KunjunganUks' => ['id' => 'integer', 'waktu_datang' => 'datetime', 'santri' => '@Rujukan', 'keluhan' => 'string', 'prioritas' => 'boolean', 'kondisi_pulang' => '?string', 'rujukan_ke' => '?string', 'waktu_selesai' => '?datetime'],

            'Tagihan' => ['id' => 'integer', 'nomor' => 'string', 'santri' => '@Rujukan', 'jenis' => 'string', 'periode' => 'string', 'jumlah' => 'integer', 'diskon' => 'integer', 'terbayar' => 'integer', 'sisa' => 'integer', 'tanggal' => 'date', 'jatuh_tempo' => 'date', 'status' => 'string'],
            'Pembayaran' => ['id' => 'integer', 'nomor' => 'string', 'santri' => '@Rujukan', 'tanggal' => 'date', 'metode' => 'string', 'jumlah' => 'integer', 'jumlah_diterima' => 'integer', 'titipan' => 'integer', 'status' => 'string'],
            'BuktiTransfer' => ['id' => 'integer', 'santri' => '@Rujukan', 'tujuan' => 'string', 'tanggal_transfer' => 'date', 'jumlah_transfer' => 'integer', 'bank_pengirim' => '?string', 'nama_pengirim' => '?string', 'sumber' => 'string', 'status' => 'string', 'alasan_tolak' => '?string', 'dibuat_pada' => 'datetime'],

            'GelombangSpmb' => ['id' => 'integer', 'nama' => 'string', 'unit' => '@Rujukan', 'buka' => 'date', 'tutup' => 'date', 'pengumuman_pada' => '?date', 'kuota' => '?integer', 'biaya_daftar' => 'integer', 'biaya_daftar_ulang' => '?integer', 'is_aktif' => 'boolean', 'jumlah_pendaftar' => 'integer'],
            'PendaftarSpmb' => ['id' => 'integer', 'nomor' => 'string', 'nama' => 'string', 'jk' => 'enum:L|P', 'tanggal_lahir' => 'date', 'asal_sekolah' => '?string', 'gelombang' => '@Rujukan', 'jalur' => '@Rujukan', 'status' => 'string', 'nilai_akhir' => '?number', 'peringkat' => '?integer', 'wali_nama' => 'string', 'wali_phone' => '?string', 'kontak_dimasking' => 'boolean', 'santri_id' => '?integer', 'didaftarkan_pada' => '?datetime'],

            'Pengumuman' => ['id' => 'integer', 'judul' => 'string', 'isi' => 'string', 'kanal' => 'string[]', 'status' => 'string', 'tayang_mulai' => '?datetime', 'tayang_selesai' => '?datetime', 'jumlah_penerima' => 'integer', 'dikirim_pada' => '?datetime'],
            'Tiket' => ['id' => 'integer', 'nomor' => 'string', 'kategori' => 'string', 'judul' => 'string', 'isi' => 'string', 'prioritas' => 'string', 'status' => 'string', 'dibuat_pada' => '?datetime', 'selesai_pada' => '?datetime', 'jumlah_balasan' => 'integer'],
            'BalasanTiket' => ['id' => 'integer', 'tiket_id' => 'integer', 'isi' => 'string', 'internal' => 'boolean', 'dibuat_pada' => '?datetime'],
            'Pesan' => ['id' => 'integer', 'pesan_thread_id' => 'integer', 'isi' => 'string', 'dibuat_pada' => '?datetime'],
            'SuratMasuk' => ['id' => 'integer', 'nomor_agenda' => 'string', 'nomor_surat' => '?string', 'tanggal_surat' => '?date', 'tanggal_terima' => 'date', 'pengirim' => 'string', 'perihal' => 'string', 'sifat' => 'string', 'status' => 'string'],
            'SuratKeluar' => ['id' => 'integer', 'nomor' => '?string', 'kode' => 'string', 'tanggal' => 'date', 'tujuan' => 'string', 'perihal' => 'string', 'status' => 'string', 'terbit_pada' => '?datetime'],
            'LaporanKerusakan' => ['id' => 'integer', 'nomor' => 'string', 'ruang' => '@Rujukan', 'judul' => 'string', 'uraian' => 'string', 'prioritas' => 'string', 'status' => 'string', 'target_selesai' => '?date', 'selesai_pada' => '?datetime', 'dibuat_pada' => '?datetime'],
            'Pegawai' => ['id' => 'integer', 'nama' => 'string', 'niy' => '?string', 'jenis' => 'string', 'status_kepegawaian' => 'string', 'unit' => '?@Rujukan', 'jk' => '?enum:L|P', 'is_aktif' => 'boolean'],
            'Berita' => ['id' => 'integer', 'judul' => 'string', 'slug' => 'string', 'ringkasan' => '?string', 'status' => 'string', 'terbit_pada' => '?datetime'],
            'StatusSistem' => ['aplikasi' => 'string', 'versi_api' => 'string', 'waktu_server' => 'datetime', 'zona_waktu' => 'string', 'modul_aktif' => 'string[]'],

            'NotifikasiPoll' => ['id' => 'integer', 'jenis' => 'string', 'tujuan' => 'string', 'penerima_nama' => '?string', 'subjek' => '?string', 'isi' => 'string', 'tautan' => '?string', 'prioritas' => 'string', 'mode_uji' => 'boolean', 'dibuat_pada' => '?datetime', 'sewa_berakhir_pada' => 'datetime'],
            'NotifikasiLog' => ['id' => 'integer', 'jenis' => 'string', 'tujuan' => 'string', 'status' => 'string', 'percobaan' => 'integer', 'diambil_pada' => '?datetime', 'terkirim_pada' => '?datetime', 'ref_penyedia' => '?string', 'galat' => '?string', 'dibuat_pada' => '?datetime'],
            'PratinjauTagihan' => ['jumlah_tagihan' => 'integer', 'total' => 'integer', 'dilewati' => 'integer'],
        ];
    }

    /** @return array<string, array<string, mixed>> skema JSON penuh untuk `components.schemas` */
    public static function komponen(): array
    {
        $hasil = [];
        foreach (self::ringkas() as $nama => $kolom) {
            $hasil[$nama] = self::objek($kolom);
        }
        ksort($hasil);

        return $hasil;
    }

    /**
     * @param  array<string, string>  $kolom
     * @return array<string, mixed>
     */
    public static function objek(array $kolom): array
    {
        $properti = [];
        foreach ($kolom as $k => $t) {
            $properti[$k] = self::tipe($t);
        }

        return ['type' => 'object', 'required' => array_keys($kolom), 'properties' => $properti, 'additionalProperties' => false];
    }

    /** @return array<string, mixed> */
    public static function tipe(string $t): array
    {
        $null = str_starts_with($t, '?');
        $t = ltrim($t, '?');

        $skema = match (true) {
            str_starts_with($t, '@') && str_ends_with($t, '[]') => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/'.substr($t, 1, -2)]],
            str_starts_with($t, '@') => ['$ref' => '#/components/schemas/'.substr($t, 1)],
            str_starts_with($t, 'enum:') => ['type' => 'string', 'enum' => explode('|', substr($t, 5))],
            $t === 'date' => ['type' => 'string', 'format' => 'date'],
            $t === 'datetime' => ['type' => 'string', 'format' => 'date-time'],
            str_ends_with($t, '[]') => ['type' => 'array', 'items' => ['type' => substr($t, 0, -2)]],
            default => ['type' => $t],
        };

        if (! $null) {
            return $skema;
        }

        if (isset($skema['$ref'])) {
            return ['oneOf' => [$skema, ['type' => 'null']]];
        }

        $skema['type'] = [$skema['type'], 'null'];
        if (isset($skema['enum'])) {
            $skema['enum'][] = null;
        }

        return $skema;
    }
}
