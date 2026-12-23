<?php

namespace Database\Seeders;

use App\Actions\Mutu\KonfirmasiSop;
use App\Actions\Mutu\SimpanSop;
use App\Actions\Mutu\SimpanStrukturOrganisasi;
use App\Actions\Mutu\TerbitkanVersiSop;
use App\Actions\Organisasi\AktifkanMasaKhidmat;
use App\Actions\Organisasi\SimpanDivisi;
use App\Actions\Organisasi\SimpanMasaKhidmat;
use App\Actions\Organisasi\TugaskanPengurus;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Models\MasaKhidmat;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data demo Tahap 12G-1: susunan pengurus tingkat pondok (8 divisi, 31 posisi, 3 rangkap jabatan, 1 posisi kosong), tupoksi, dan SOP bersasaran.
 * Nama pengurus diambil dari pegawai demo yang fiktif. Semua lewat ActionRunner. Idempoten: berhenti bila masa khidmatnya sudah ada.
 */
class Demo12gSeeder extends Seeder
{
    public const MASA = '2026/2027';

    /** Divisi → [jabatan, cakupan, atasan, akun demo pejabat (null = kosong)]. Urutan daftar = urutan tampil. */
    private const SUSUNAN = [
        'Pimpinan Pondok' => [
            ['Pimpinan', 'umum', null, ['ustadz-15']],
            ['Wakil Pimpinan', 'umum', 'Pimpinan', ['ustadz-06']],
            ['Lurah Pondok Ikhwan', 'ikhwan', 'Pimpinan', ['musyrif']],
            ['Lurah Pondok Akhwat', 'akhwat', 'Pimpinan', ['wali-kelas']],
        ],
        'Keuangan' => [
            ['Bendahara', 'umum', 'Pimpinan', ['ustadz-10']],
            ['Administrator Keuangan Ikhwan', 'ikhwan', 'Bendahara', ['ustadz-09']],
            ['Administrator Keuangan Akhwat', 'akhwat', 'Bendahara', ['ustadz-04']],
        ],
        'Kesekretariatan' => [
            ['Kepala Divisi Kesekretariatan', 'umum', 'Pimpinan', ['ustadz-21']],
            ['Staf Kesekretariatan', 'umum', 'Kepala Divisi Kesekretariatan', ['ustadz-22']],
        ],
        'Pendidikan' => [
            ['Direktur TMI', 'umum', 'Pimpinan', ['ustadz']],
            ['Staf TMI', 'umum', 'Direktur TMI', ['ustadz-11', 'ustadz-13', 'ustadz-14']],
            ['Kepala Sekolah SMK', 'umum', 'Pimpinan', ['ustadz-38']],
            ['Operator SMK', 'umum', 'Kepala Sekolah SMK', ['ustadz-37']],
            ['Kepala Sekolah SMP', 'umum', 'Pimpinan', ['ustadz-19']],
            ['Operator SMP', 'umum', 'Kepala Sekolah SMP', ['ustadz-25']],
            ['Kepala Sekolah TK', 'umum', 'Pimpinan', ['ustadz-08']],
        ],
        'Pengasuhan Santri' => [
            ['Ketua MPS Ikhwan', 'ikhwan', 'Lurah Pondok Ikhwan', ['ustadz-07']],
            ['Staf MPS Ikhwan', 'ikhwan', 'Ketua MPS Ikhwan', ['ustadz-03']],
            ['Ketua MPS Akhwat', 'akhwat', 'Lurah Pondok Akhwat', ['wali-kelas']],
            ['Staf MPS Akhwat', 'akhwat', 'Ketua MPS Akhwat', ['ustadz-12', 'ustadz-16']],
        ],
        'Bisnis Center' => [
            ['Bagian Koperasi Ikhwan', 'ikhwan', 'Bendahara', ['ustadz-23']],
            ['Bagian Koperasi Akhwat', 'akhwat', 'Bendahara', ['ustadz-04']],
            ['Bagian Walapa & Kafe Ikhwan', 'ikhwan', 'Bendahara', ['ustadz-29']],
            ['Bagian Walapa & Kafe Akhwat', 'akhwat', 'Bendahara', ['ustadz-20']],
        ],
        'Pembangunan & Inventaris' => [
            ['Kabid. Perawatan', 'umum', 'Wakil Pimpinan', ['ustadz-30']],
            ['Kabid. Inventaris', 'umum', 'Wakil Pimpinan', [null]],
        ],
        'Dapur' => [
            ['Bagian Dapur Ikhwan', 'ikhwan', 'Wakil Pimpinan', ['ustadz-31']],
            ['Bagian Dapur Akhwat', 'akhwat', 'Wakil Pimpinan', ['ustadz-08']],
        ],
    ];

    private const TUPOKSI = [
        'Pimpinan' => ['Memimpin dan mengendalikan seluruh kegiatan pondok.', ['Menetapkan arah dan program tahunan', 'Membina pengurus dan pendidik'], ['Mengangkat dan memberhentikan pengurus', 'Mengesahkan SK dan SOP pondok'], ['Tercapainya program tahunan', 'Laporan berkala kepada yayasan']],
        'Bendahara' => ['Mengelola penerimaan dan pengeluaran pondok.', ['Menyusun RAPB bersama pimpinan', 'Memeriksa bukti transaksi harian'], ['Menunda pembayaran yang buktinya belum lengkap'], ['Kesesuaian saldo kas dengan pembukuan', 'Laporan keuangan bulanan']],
        'Kepala Divisi Kesekretariatan' => ['Mengatur administrasi dan surat resmi pondok.', ['Mencatat surat masuk dan surat keluar', 'Menyiapkan SK dan surat tugas'], ['Memberi nomor surat resmi'], ['Kerapian arsip', 'Ketepatan data pengurus']],
        'Direktur TMI' => ['Memimpin pembelajaran Tarbiyatul Mu\'allimin.', ['Menyusun kalender dan jadwal pelajaran', 'Membina dan mensupervisi ustadz'], ['Menetapkan wali kelas dan pengampu'], ['Mutu pembelajaran', 'Ketuntasan silabus tiap semester']],
        'Ketua MPS Ikhwan' => ['Memimpin pengasuhan santri putra di luar jam pelajaran.', ['Mengatur jadwal piket dan kegiatan asrama', 'Mendampingi santri yang bermasalah'], ['Memberi izin keluar harian'], ['Ketertiban dan keamanan asrama']],
        'Ketua MPS Akhwat' => ['Memimpin pengasuhan santri putri di luar jam pelajaran.', ['Mengatur jadwal piket dan kegiatan asrama', 'Mendampingi santri yang bermasalah'], ['Memberi izin keluar harian'], ['Ketertiban dan keamanan asrama']],
    ];

    /** Kode, judul, bidang, divisi sasaran, jabatan sasaran, isi, akun yang sudah mengonfirmasi. */
    private const SOP = [
        ['SOP-PDK-01', 'Penerimaan tamu dan wali santri', 'humas', [], [], "1. Tamu mengisi buku tamu di pos depan.\n2. Petugas menghubungi yang dituju dan mengantar tamu ke ruang tunggu.\n3. Wali bertemu santri di ruang kunjungan pada jam yang ditentukan.\n4. Tamu tidak memasuki asrama tanpa pendamping.", ['ustadz-15', 'ustadz-06', 'musyrif', 'ustadz-10', 'ustadz-21']],
        ['SOP-PDK-02', 'Pengeluaran kas harian', 'keuangan', ['Keuangan'], [], "1. Pemohon mengisi formulir dan melampirkan bukti.\n2. Administrator keuangan memeriksa kelengkapan.\n3. Bendahara menyetujui, lalu uang diserahkan.\n4. Transaksi dicatat pada hari yang sama.", ['ustadz-10', 'ustadz-09']],
        ['SOP-PDK-03', 'Izin pulang santri', 'kesiswaan', ['Pengasuhan Santri'], ['Lurah Pondok Ikhwan', 'Lurah Pondok Akhwat', 'Direktur TMI'], "1. Wali mengajukan izin lewat portal.\n2. Musyrif memeriksa catatan kehadiran dan pelanggaran.\n3. Ketua MPS memutuskan izin paling lambat H-1.\n4. Santri dijemput wali dan melapor kembali saat tiba.", ['musyrif', 'ustadz-07']],
    ];

    public function run(ActionRunner $runner): void
    {
        $sekretaris = User::query()->where('email', 'kesekretariatan@nuqth.test')->first();
        $pegawai = Pegawai::query()->withoutGlobalScopes()->with('user')->where('is_aktif', true)->get()->keyBy(fn (Pegawai $p): string => str_replace('@nuqth.test', '', $p->user->email));

        if ($sekretaris === null || ! $pegawai->has('ustadz-38') || MasaKhidmat::query()->withoutGlobalScopes()->whereNull('unit_id')->where('nama', self::MASA)->exists()) {
            return;
        }

        $aktor = Actor::fromUser($sekretaris);
        $jalankan = function (string $aksi, array $input, ?Actor $sebagai = null) use ($runner, $aktor): int {
            $r = $runner->run(app($aksi), $sebagai ?? $aktor, $input);

            return $r->isOk() ? (int) $r->data['id'] : throw new RuntimeException("Data demo organisasi gagal: {$r->message}");
        };

        DB::transaction(function () use ($jalankan, $pegawai): void {
            $masa = $jalankan(SimpanMasaKhidmat::class, ['nama' => self::MASA, 'mulai_at' => '2026-07-06', 'selesai_at' => '2027-06-30']);
            $jalankan(AktifkanMasaKhidmat::class, ['masa_khidmat_id' => $masa]);
            $divisi = $jabatan = [];

            foreach (self::SUSUNAN as $nama => $daftar) {
                $divisi[$nama] = $jalankan(SimpanDivisi::class, ['nama' => $nama, 'urutan' => count($divisi) + 1]);

                foreach ($daftar as $n => [$j, $cakupan, $atasan, $pejabat]) {
                    [$pokok, $fungsi, $wewenang, $tanggung] = self::TUPOKSI[$j] ?? [null, [], [], []];
                    $jabatan[$j] = $jalankan(SimpanStrukturOrganisasi::class, [
                        'divisi_id' => $divisi[$nama], 'jabatan' => $j, 'cakupan' => $cakupan, 'formasi' => count($pejabat), 'atasan_id' => $atasan === null ? null : $jabatan[$atasan], 'urutan' => $n + 1,
                        'tupoksi' => $pokok === null ? null : ['tugas_pokok' => $pokok, 'fungsi' => $fungsi, 'wewenang' => $wewenang, 'tanggung_jawab' => $tanggung],
                    ]);

                    foreach (array_filter($pejabat) as $akun) {
                        $jalankan(TugaskanPengurus::class, ['masa_khidmat_id' => $masa, 'struktur_organisasi_id' => $jabatan[$j], 'pegawai_id' => $pegawai[$akun]->id, 'nomor_sk' => '001/SK/PPTDA/VII/2026']);
                    }
                }
            }

            foreach (self::SOP as [$kode, $judul, $bidang, $keDivisi, $keJabatan, $isi, $sudah]) {
                $sop = $jalankan(SimpanSop::class, ['kode' => $kode, 'judul' => $judul, 'bidang' => $bidang,
                    'divisi_ids' => array_map(fn (string $d): int => $divisi[$d], $keDivisi), 'jabatan_ids' => array_map(fn (string $j): int => $jabatan[$j], $keJabatan)]);
                $versi = $jalankan(TerbitkanVersiSop::class, ['sop_id' => $sop, 'isi' => $isi, 'catatan_perubahan' => 'Versi awal', 'berlaku_mulai' => '2026-07-06']);

                foreach ($sudah as $akun) {
                    $jalankan(KonfirmasiSop::class, ['sop_versi_id' => $versi], Actor::fromUser(User::query()->findOrFail($pegawai[$akun]->user_id)));
                }
            }
        });
    }
}
