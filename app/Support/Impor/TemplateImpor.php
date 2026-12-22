<?php

namespace App\Support\Impor;

use App\Enums\JenisImpor;

/**
 * Definisi kolom template Pusat Impor Data (SPEC §6.1). Dipakai untuk membuat template .xlsx
 * (lembar Data + Petunjuk) dan memetakan judul kolom berkas ke kunci input Action.
 */
final class TemplateImpor
{
    public const MAKS_BARIS = 500;

    /**
     * @return array<string, array{judul: string, wajib: bool, contoh: string, keterangan: string}>
     */
    public static function kolom(JenisImpor $jenis): array
    {
        return match ($jenis) {
            JenisImpor::Santri => self::santri(),
            JenisImpor::Wali => self::wali(),
            JenisImpor::Pegawai => self::pegawai(),
            JenisImpor::Alumni => self::alumni(),
        };
    }

    public static function namaBerkas(JenisImpor $jenis): string
    {
        return 'template-impor-'.$jenis->value.'.xlsx';
    }

    /**
     * @return array<string, array{judul: string, wajib: bool, contoh: string, keterangan: string}>
     */
    private static function santri(): array
    {
        $s = istilah('santri');

        return [
            'nis' => self::k('NIS', true, '2026001', "Nomor induk {$s}, unik per unit. NIS yang sudah ada dilewati."),
            'nisn' => self::k('NISN', false, '0123456789', '10 digit. Format sel sebagai Teks.'),
            'nik' => self::k('NIK', false, '3502011234560001', '16 digit, disimpan terenkripsi. Format sel sebagai Teks.'),
            'nama' => self::k('Nama Lengkap', true, 'Muhammad Iqbal Ramadhan', ''),
            'jk' => self::k('L/P', true, 'L', 'L = laki-laki, P = perempuan.'),
            'tempat_lahir' => self::k('Tempat Lahir', false, 'Ponorogo', ''),
            'tanggal_lahir' => self::k('Tanggal Lahir', false, '2013-05-17', 'Format tahun-bulan-tanggal atau sel tanggal Excel.'),
            'anak_ke' => self::k('Anak Ke', false, '2', ''),
            'alamat' => self::k('Alamat', false, 'Jl. Merdeka No. 5 RT 02/RW 01', ''),
            'desa' => self::k('Desa/Kelurahan', false, 'Mlarak', ''),
            'kecamatan' => self::k('Kecamatan', false, 'Mlarak', ''),
            'kabupaten' => self::k('Kabupaten/Kota', false, 'Ponorogo', ''),
            'provinsi' => self::k('Provinsi', false, 'Jawa Timur', ''),
            'kode_pos' => self::k('Kode Pos', false, '63472', ''),
            'asal_sekolah' => self::k('Asal Sekolah', false, 'SDN 1 Mlarak', ''),
            'tanggal_masuk' => self::k('Tanggal Masuk', false, '2026-07-13', 'Kosong = hari ini.'),
            'kelas' => self::k('Kelas', false, '7A', 'Nama kelas pada tahun ajaran aktif unit ini. Kosong = belum ditempatkan.'),
            'nama_ayah' => self::k('Nama Ayah', false, 'Slamet Riyadi', ''),
            'hp_ayah' => self::k('HP Ayah', false, '081234567890', 'Wali dengan HP sama (kakak-adik) digabung.'),
            'pekerjaan_ayah' => self::k('Pekerjaan Ayah', false, 'Petani', ''),
            'nama_ibu' => self::k('Nama Ibu', false, 'Siti Aminah', ''),
            'hp_ibu' => self::k('HP Ibu', false, '081298765432', ''),
            'pekerjaan_ibu' => self::k('Pekerjaan Ibu', false, 'Ibu rumah tangga', ''),
            'nama_wali' => self::k('Nama Wali', false, '', 'Isi bila wali bukan ayah/ibu.'),
            'hp_wali' => self::k('HP Wali', false, '', ''),
        ];
    }

    /**
     * @return array<string, array{judul: string, wajib: bool, contoh: string, keterangan: string}>
     */
    private static function wali(): array
    {
        return [
            'nis_santri' => self::k('NIS '.istilah('santri'), true, '2026001', 'NIS di unit yang dipilih.'),
            'hubungan' => self::k('Hubungan', true, 'ayah', 'ayah, ibu, atau wali.'),
            'nama' => self::k('Nama', true, 'Slamet Riyadi', ''),
            'phone' => self::k('HP', false, '081234567890', 'Wali dengan HP yang sudah ada tidak dibuat ulang, cukup dihubungkan.'),
            'email' => self::k('Email', false, 'slamet@contoh.id', ''),
            'nik' => self::k('NIK', false, '3502011234560002', '16 digit, terenkripsi. Format sel sebagai Teks.'),
            'pekerjaan' => self::k('Pekerjaan', false, 'Wiraswasta', ''),
            'pendidikan' => self::k('Pendidikan', false, 'SMA', ''),
            'alamat' => self::k('Alamat', false, '', ''),
            'utama' => self::k('Wali Utama', false, 'ya', 'ya/tidak. Penerima utama notifikasi.'),
        ];
    }

    /**
     * @return array<string, array{judul: string, wajib: bool, contoh: string, keterangan: string}>
     */
    private static function pegawai(): array
    {
        return [
            'name' => self::k('Nama Lengkap', true, 'Ust. Ahmad Mustofa, S.Pd.I.', ''),
            'email' => self::k('Email', true, 'ahmad.mustofa@contoh.id', 'Untuk login. Email yang sudah terdaftar dilewati.'),
            'phone' => self::k('HP', false, '081234567890', ''),
            'jenis' => self::k('Jenis', true, 'ustadz', 'ustadz atau tendik.'),
            'status_kepegawaian' => self::k('Status Kepegawaian', true, 'tetap', 'tetap, tidak_tetap, honorer, pns.'),
            'niy' => self::k('NIY/NIP', false, 'NIY-2020-001', ''),
            'nuptk' => self::k('NUPTK', false, '', '16 digit. Format sel sebagai Teks.'),
            'jk' => self::k('L/P', false, 'L', ''),
            'tempat_lahir' => self::k('Tempat Lahir', false, 'Kediri', ''),
            'tanggal_lahir' => self::k('Tanggal Lahir', false, '1990-02-11', ''),
            'pendidikan_terakhir' => self::k('Pendidikan Terakhir', false, 'S1', ''),
            'tmt' => self::k('TMT', false, '2020-07-01', 'Terhitung mulai tanggal bertugas.'),
            'alamat' => self::k('Alamat', false, '', ''),
        ];
    }

    /**
     * @return array<string, array{judul: string, wajib: bool, contoh: string, keterangan: string}>
     */
    private static function alumni(): array
    {
        return [
            'nama' => self::k('Nama Lengkap', true, 'Hasan Basri', ''),
            'angkatan' => self::k('Tahun Lulus', true, '1998', 'Nama dan tahun lulus yang sudah tercatat dilewati.'),
            'no_induk' => self::k('NIS Lama', false, '0123', 'NIS yang sudah tercatat di unit ini dilewati. Format sel sebagai Teks.'),
            'jenis_kelamin' => self::k('L/P', false, 'L', 'L = laki-laki, P = perempuan.'),
            'angkatan_ke' => self::k('Angkatan Ke', false, '1', 'Angka saja.'),
            'nama_angkatan' => self::k('Nama Angkatan', false, 'Al-Fatih', ''),
            'tahun_masuk' => self::k('Tahun Masuk', false, '1992', ''),
            'phone' => self::k('HP', false, '081234567890', ''),
            'email' => self::k('Email', false, 'hasan@contoh.id', 'Diperlukan untuk membuat akun Portal Alumni.'),
            'kota' => self::k('Kota Domisili', false, 'Ponorogo', ''),
            'alamat' => self::k('Alamat', false, '', ''),
            'kegiatan' => self::k('Kegiatan', false, 'bekerja', 'kuliah, bekerja, wirausaha, mengabdi, atau lainnya.'),
            'instansi' => self::k('Instansi', false, 'MTs Al-Hidayah', ''),
        ];
    }

    /** @return array{judul: string, wajib: bool, contoh: string, keterangan: string} */
    private static function k(string $judul, bool $wajib, string $contoh, string $keterangan): array
    {
        return compact('judul', 'wajib', 'contoh', 'keterangan');
    }
}
