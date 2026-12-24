<?php

namespace App\Support\Surat;

use App\Enums\JenisSurat;

/**
 * Redaksi bawaan surat resmi (D-227). Hanya titik awal: teksnya disalin ke surat saat dibuat dan boleh disunting per surat.
 * Penanda dalam kurung kurawal diisi `DataSurat`; penanda yang belum terisi menolak pengajuan.
 */
final class RedaksiSurat
{
    public const DIKTUM = ['KESATU', 'KEDUA', 'KETIGA', 'KEEMPAT', 'KELIMA', 'KEENAM', 'KETUJUH', 'KEDELAPAN'];

    public const TENGGAT_HARI = 14;

    /** @return array<string, mixed> */
    public static function rincian(JenisSurat $jenis): array
    {
        return match ($jenis) {
            JenisSurat::SkPengurus => self::sk(),
            JenisSurat::Spa => ['pasal' => self::pasal(), 'saksi' => self::saksi(), 'tenggat_hari' => self::TENGGAT_HARI],
            default => [],
        };
    }

    public static function isi(JenisSurat $jenis): string
    {
        return match ($jenis) {
            JenisSurat::Tugas => 'Melaksanakan tugas dengan penuh tanggung jawab, menjaga nama baik {lembaga}, dan menyampaikan laporan tertulis setelah tugas selesai.',
            JenisSurat::Keterangan => "Nama tersebut di atas benar terdaftar di {lembaga} sampai surat keterangan ini dikeluarkan.\n\nSurat keterangan ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.",
            default => '',
        };
    }

    /** @return array{menimbang: list<string>, mengingat: list<string>, memperhatikan: list<string>, diktum: list<string>, tembusan: list<string>} */
    private static function sk(): array
    {
        return [
            'menimbang' => [
                'bahwa untuk menjaga kesinambungan khidmat serta tertib pendidikan, pengasuhan, dan dakwah di {lembaga}, perlu ditetapkan susunan pengurus masa khidmat {masa};',
                'bahwa nama-nama yang tercantum dalam Lampiran keputusan ini dipandang mampu dan memenuhi syarat untuk mengemban amanah kepengurusan;',
                'bahwa berdasarkan pertimbangan pada huruf a dan huruf b, perlu ditetapkan Surat Keputusan {jabatan_penandatangan} {lembaga}.',
            ],
            'mengingat' => [
                'Undang-Undang Nomor 18 Tahun 2019 tentang Pesantren;',
                'Peraturan Menteri Agama Nomor 30 Tahun 2020 tentang Pendirian dan Penyelenggaraan Pesantren;',
                'Akta Pendirian {yayasan};',
                'Anggaran Dasar dan Anggaran Rumah Tangga lembaga;',
                'Visi, Misi, dan Panca Jiwa Pondok.',
            ],
            'memperhatikan' => ['Hasil rapat Dewan Pembina pada tanggal {tanggal_rapat}.'],
            'diktum' => [
                'Mengangkat nama-nama yang tercantum dalam Lampiran keputusan ini sebagai pengurus {lembaga} masa khidmat {masa}, terhitung mulai {mulai} sampai dengan {selesai}.',
                'Pengurus sebagaimana dimaksud pada diktum KESATU melaksanakan tugas pokok dan fungsinya dengan ikhlas dan amanah, serta bertanggung jawab kepada {jabatan_penandatangan}.',
                'Setiap pengurus menerima Surat Pengangkatan dan Pemberian Amanah (SPA), menyusun program kerja tahunan, dan menyampaikan laporan pertanggungjawaban pada akhir masa khidmat.',
                'Dengan berlakunya keputusan ini, keputusan sebelumnya yang bertentangan dinyatakan tidak berlaku.',
                'Keputusan ini berlaku sejak tanggal ditetapkan. Apabila di kemudian hari terdapat kekeliruan, akan diperbaiki sebagaimana mestinya.',
            ],
            'tembusan' => ['Ketua Yayasan;', 'Dewan Pembina;', 'Para kepala divisi dan kepala unit;', 'Arsip.'],
        ];
    }

    /** @return list<array{judul: string, isi: string}> */
    private static function pasal(): array
    {
        return [
            ['judul' => 'Penyerahan dan Penerimaan Amanah', 'isi' => 'PIHAK PERTAMA menyerahkan amanah kepada PIHAK KEDUA sebagai {amanah}, dan PIHAK KEDUA menerimanya dengan ikhlas, penuh kesadaran, dan tanggung jawab.'],
            ['judul' => 'Wewenang, Tugas, dan Masa Khidmat', 'isi' => 'PIHAK KEDUA menjalankan wewenang, tugas pokok, dan fungsi sesuai struktur organisasi dan ketentuan lembaga selama masa khidmat {masa}, terhitung mulai {mulai} sampai dengan {selesai}.'],
            ['judul' => 'Kewajiban Program Kerja', 'isi' => 'PIHAK KEDUA menyusun dan menyerahkan program kerja tahunan kepada PIHAK PERTAMA paling lambat {tenggat_hari} hari sejak surat ini ditetapkan, yaitu tanggal {tenggat}.'],
            ['judul' => 'Pelaporan dan Evaluasi', 'isi' => 'PIHAK KEDUA menyampaikan laporan berkala dan laporan pertanggungjawaban (LPJ) pada akhir masa khidmat, serta bersedia dievaluasi oleh PIHAK PERTAMA.'],
            ['judul' => 'Kode Etik dan Kerahasiaan', 'isi' => 'PIHAK KEDUA menjaga adab, nama baik, aset, serta kerahasiaan data lembaga, selama maupun setelah masa khidmat berakhir.'],
            ['judul' => 'Perubahan dan Pencabutan Amanah', 'isi' => 'PIHAK PERTAMA dapat mengubah atau mencabut amanah ini sebelum masa khidmat berakhir demi kemaslahatan lembaga, melalui surat keputusan tertulis.'],
            ['judul' => 'Penutup', 'isi' => 'Surat ini dibuat rangkap 2 (dua), masing-masing untuk PIHAK PERTAMA dan PIHAK KEDUA. Hal yang belum diatur diselesaikan dengan musyawarah.'],
        ];
    }

    /** @return list<array{nama: string|null, jabatan: string}> */
    private static function saksi(): array
    {
        return [['nama' => null, 'jabatan' => 'Kepala Divisi Kesekretariatan'], ['nama' => null, 'jabatan' => 'Perwakilan Dewan Pembina/Yayasan']];
    }
}
