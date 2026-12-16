<?php

namespace Database\Seeders;

use App\Actions\Cms\SimpanBerita;
use App\Actions\Cms\SimpanFotoGaleri;
use App\Actions\Cms\SimpanGaleriPondok;
use App\Actions\Cms\TerbitkanBerita;
use App\Actions\Spmb\CatatNilaiTesSpmb;
use App\Actions\Spmb\DaftarSpmb;
use App\Actions\Spmb\DaftarUlangSpmb;
use App\Actions\Spmb\SimpanGelombang;
use App\Actions\Spmb\SimpanJalur;
use App\Actions\Spmb\TetapkanKelulusanSpmb;
use App\Actions\Spmb\VerifikasiDokumenSpmb;
use App\Actions\Spmb\VerifikasiPendaftar;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\StatusSantri;
use App\Models\Berita;
use App\Models\GaleriPondok;
use App\Models\Santri;
use App\Models\SpmbGelombang;
use App\Models\SpmbJalur;
use App\Models\SpmbPendaftar;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data demo Fase 10 (Portal publik, SPMB, Portal Santri/Wali): galeri (3 hero + 8 unggulan + foto pendukung)
 * dari aset lokal `public/images/publik/demo` (dibuat `php artisan publik:aset-demo`), 4 berita, gelombang SPMB
 * aktif dengan pendaftar di semua status (termasuk 1 yang sudah menjadi santri), serta akun demo wali
 * `wali-santri@nuqth.test` dengan 3 anak dan akun `santri@nuqth.test` yang terhubung. Semua lewat Action. Idempoten.
 */
class DemoPublikSeeder extends Seeder
{
    /** [judul, judul_singkat, subjudul_singkat, kategori] — urut sesuai manifest (hero-1..3, kartu-1..8). */
    private const GALERI = [
        'hero-1' => ['Tahfidz 30 Juz dengan Sanad', 'Tahfidz Al-Qur\'an', 'Halaqah pagi & malam bersama muhaffizh', 'tahfidz'],
        'hero-2' => ['Asrama yang Menumbuhkan Kemandirian', 'Asrama Santri', 'Musyrif mendampingi 24 jam', 'asrama'],
        'hero-3' => ['Kurikulum Terpadu Mu\'allimin', 'Akademik Terpadu', 'Ilmu syar\'i & umum seimbang', 'akademik'],
        'kartu-1' => ['Program Tahfidz Intensif', 'Tahfidz Intensif', 'Target 5 juz per tahun', 'tahfidz'],
        'kartu-2' => ['Kelas Bahasa Arab & Inggris', 'Dua Bahasa', 'Muhadatsah harian', 'akademik'],
        'kartu-3' => ['Asrama Putra Nyaman', 'Asrama Putra', 'Kamar 8 santri, musyrif tetap', 'asrama'],
        'kartu-4' => ['Masjid Pusat Kegiatan', 'Masjid Jami\'', 'Shalat berjamaah & kajian', 'fasilitas'],
        'kartu-5' => ['Laboratorium Sains', 'Lab Sains', 'Praktikum fisika, kimia, biologi', 'fasilitas'],
        'kartu-6' => ['Pramuka & Kepanduan', 'Kepanduan', 'Melatih disiplin & kepemimpinan', 'kegiatan'],
        'kartu-7' => ['Perpustakaan Kitab & Digital', 'Perpustakaan', 'Ribuan kitab & e-book', 'fasilitas'],
        'kartu-8' => ['Olahraga & Seni Islami', 'Olahraga & Seni', 'Futsal, panahan, kaligrafi', 'kegiatan'],
    ];

    private const KEUNGGULAN = [
        ['ikon' => 'tahfidz', 'judul' => 'Muhaffizh bersanad', 'teks' => 'Bimbingan hafalan dengan sanad yang jelas.'],
        ['ikon' => 'jadwal', 'judul' => 'Jadwal teratur', 'teks' => 'Rutinitas harian tertata dari Subuh hingga Isya.'],
        ['ikon' => 'santri', 'judul' => 'Kelompok kecil', 'teks' => 'Satu halaqah maksimal 12 santri.'],
        ['ikon' => 'rapor', 'judul' => 'Laporan berkala', 'teks' => 'Wali memantau capaian lewat portal.'],
        ['ikon' => 'kamar', 'judul' => 'Asrama terawat', 'teks' => 'Kebersihan dan keamanan dijaga musyrif.'],
        ['ikon' => 'pesan', 'judul' => 'Komunikasi terbuka', 'teks' => 'Pesan & tiket bantuan untuk wali.'],
    ];

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;
        $unit = Unit::query()->where('kode', 'TMI')->first() ?? Unit::query()->orderBy('id')->firstOrFail();

        $jalur = $this->spmb($unit);
        $this->galeri($unit, $jalur);
        $this->berita();
        $this->portal($unit);
    }

    /** @return array<string, int> kode jalur → id */
    private function spmb(Unit $unit): array
    {
        if (SpmbGelombang::query()->exists()) {
            return SpmbJalur::query()->pluck('id', 'kode')->map(fn ($id): int => (int) $id)->all();
        }

        $reg = (int) $this->jalankan(SimpanJalur::class, ['kode' => 'REG', 'nama' => 'Reguler', 'deskripsi' => 'Tes tulis, baca Al-Qur\'an & wawancara.', 'dokumen_wajib' => ['akta', 'kk']])->data['id'];
        $thf = (int) $this->jalankan(SimpanJalur::class, ['kode' => 'TAHFIDZ', 'nama' => 'Tahfidz', 'deskripsi' => 'Hafalan minimal 3 juz, sertakan sertifikat.', 'dokumen_wajib' => ['akta', 'kk', 'sertifikat']])->data['id'];
        $gid = (int) $this->jalankan(SimpanGelombang::class, [
            'unit_id' => $unit->id, 'nama' => 'Gelombang 1 '.(today()->year + 1).'/'.(today()->year + 2),
            'buka' => today()->subDays(20)->toDateString(), 'tutup' => today()->addDays(40)->toDateString(), 'pengumuman_pada' => today()->addDays(50)->toDateString(),
            'kuota' => 120, 'biaya_daftar_ulang' => 2_500_000,
            'jalur' => [['spmb_jalur_id' => $reg, 'kuota' => 100], ['spmb_jalur_id' => $thf, 'kuota' => 20]],
            'komponen' => [['kode' => 'quran', 'nama' => 'Tes Al-Qur\'an', 'bobot' => 60, 'nilai_minimal' => 50], ['kode' => 'wawancara', 'nama' => 'Wawancara', 'bobot' => 40]],
        ])->data['id'];
        $g = SpmbGelombang::query()->with('komponen')->findOrFail($gid);
        $k = $g->komponen->keyBy('kode');

        // [nama, jk, lahir, jalur, tipe, tujuan status]
        $daftar = [
            ['Ahmad Fauzan Hakim', 'L', '2014-02-11', 'REG', 'mukim', 'baru'],
            ['Nabila Khairunnisa', 'P', '2014-07-23', 'REG', 'mukim', 'baru'],
            ['Rafi Ramadhan', 'L', '2014-09-02', 'TAHFIDZ', 'mukim', 'baru'],
            ['Zahra Aulia Putri', 'P', '2014-01-30', 'REG', 'non_mukim', 'baru'],
            ['Muhammad Alif Firdaus', 'L', '2014-05-17', 'REG', 'mukim', 'perbaikan'],
            ['Salsabila Azzahra', 'P', '2014-11-05', 'TAHFIDZ', 'mukim', 'perbaikan'],
            ['Hafidz Abdurrahman', 'L', '2014-03-14', 'REG', 'mukim', 'terverifikasi'],
            ['Aisyah Humaira', 'P', '2014-08-09', 'REG', 'mukim', 'terverifikasi'],
            ['Umar Faruq Al-Hakim', 'L', '2014-04-21', 'TAHFIDZ', 'mukim', 'diterima'],
            ['Khadijah Nur Azizah', 'P', '2014-06-12', 'REG', 'mukim', 'diterima'],
            ['Bilal Maulana', 'L', '2014-10-28', 'REG', 'mukim', 'cadangan'],
            ['Yusuf Habibi', 'L', '2014-12-01', 'REG', 'mukim', 'ditolak'],
            ['Fatimah Az-Zahra Rahma', 'P', '2014-02-26', 'REG', 'mukim', 'batal'],
            ['Ilham Nur Hidayat', 'L', '2014-03-03', 'REG', 'non_mukim', 'menjadi_santri'],
        ];
        $jalur = ['REG' => $reg, 'TAHFIDZ' => $thf];
        $nilai = ['diterima' => [92, 88], 'menjadi_santri' => [90, 86], 'cadangan' => [74, 70], 'ditolak' => [45, 60]];

        foreach ($daftar as $i => [$nama, $jk, $lahir, $kodeJalur, $tipe, $tujuan]) {
            $berkas = ['akta' => $this->berkasMasuk(), 'kk' => $this->berkasMasuk()];
            if ($kodeJalur === 'TAHFIDZ') {
                $berkas['sertifikat'] = $this->berkasMasuk();
            }
            $id = (int) $this->jalankan(DaftarSpmb::class, [
                'spmb_gelombang_id' => $g->id, 'spmb_jalur_id' => $jalur[$kodeJalur], 'tipe_asrama' => $tipe, 'nama' => $nama, 'jk' => $jk,
                'tempat_lahir' => 'Ponorogo', 'tanggal_lahir' => $lahir, 'asal_sekolah' => 'SD Islam Terpadu Demo',
                'wali_nama' => 'Bapak/Ibu '.Str::of($nama)->explode(' ')->last(), 'wali_hubungan' => $jk === 'L' ? 'ayah' : 'ibu',
                'wali_phone' => '0813'.str_pad((string) (55500100 + $i), 8, '0', STR_PAD_LEFT), 'setuju' => '1', 'berkas' => $berkas,
            ], Actor::publik())->data['id'];

            if ($tujuan === 'baru') {
                continue;
            }

            $p = SpmbPendaftar::query()->with('dokumen')->findOrFail($id);
            foreach ($p->dokumen as $n => $d) {
                $perbaiki = $tujuan === 'perbaikan' && $n === 0;
                $this->jalankan(VerifikasiDokumenSpmb::class, ['spmb_dokumen_id' => $d->id, 'status' => $perbaiki ? 'perbaiki' : 'sah', 'catatan' => $perbaiki ? 'Foto akta buram, mohon unggah ulang.' : null]);
            }

            if ($tujuan === 'perbaikan') {
                $this->jalankan(VerifikasiPendaftar::class, ['spmb_pendaftar_id' => $id, 'keputusan' => 'perbaikan', 'catatan' => 'Akta kelahiran perlu diunggah ulang dengan foto yang jelas.']);

                continue;
            }

            $this->jalankan(VerifikasiPendaftar::class, ['spmb_pendaftar_id' => $id, 'keputusan' => $tujuan === 'batal' ? 'batal' : 'terverifikasi', 'catatan' => $tujuan === 'batal' ? 'Mengundurkan diri.' : null]);

            if (isset($nilai[$tujuan])) {
                $this->jalankan(CatatNilaiTesSpmb::class, ['spmb_pendaftar_id' => $id, 'nilai' => [$k['quran']->id => $nilai[$tujuan][0], $k['wawancara']->id => $nilai[$tujuan][1]]]);
                $this->jalankan(TetapkanKelulusanSpmb::class, ['spmb_pendaftar_ids' => [$id], 'hasil' => $tujuan === 'menjadi_santri' ? 'diterima' : $tujuan]);
            }

            if ($tujuan === 'menjadi_santri') {
                // Santri baru tahun ajaran berikutnya: kelas & kamar ditempatkan kemudian (rombel berjalan tetap 30).
                $this->jalankan(DaftarUlangSpmb::class, ['spmb_pendaftar_id' => $id, 'buat_akun' => true]);
            }
        }

        return $jalur;
    }

    /** @param  array<string, int>  $jalur */
    private function galeri(Unit $unit, array $jalur): void
    {
        if (GaleriPondok::query()->exists()) {
            return;
        }

        $folder = public_path('images/publik/demo');
        $manifest = json_decode((string) @file_get_contents($folder.'/manifest.json'), true);

        if (! is_array($manifest) || ! isset($manifest['foto']) || ! is_array($manifest['foto'])) {
            $this->command?->warn('Aset demo publik belum ada — jalankan `php artisan publik:aset-demo` lalu seed ulang galeri.');

            return;
        }

        $pendukung = collect(array_values(array_filter(array_map(
            fn (mixed $f): ?string => is_array($f) && ($f['jenis'] ?? null) === 'pendukung' ? (string) ($f['nama'] ?? '') : null,
            $manifest['foto'],
        ))));
        $urut = ['hero' => 0, 'unggulan' => 0];

        foreach (self::GALERI as $nama => [$judul, $singkat, $sub, $kategori]) {
            $asli = $this->salinFoto($folder, $nama);
            if ($asli === null) {
                continue;
            }

            $slot = str_starts_with($nama, 'hero') ? 'hero' : 'unggulan';
            $id = (int) $this->jalankan(SimpanGaleriPondok::class, [
                'unit_id' => $unit->id, 'judul' => $judul, 'judul_singkat' => $singkat, 'subjudul_singkat' => $sub, 'kategori' => $kategori,
                'slot_publik' => $slot, 'urutan' => ++$urut[$slot],
                'deskripsi' => "{$judul}. ".'Program ini dirancang agar santri tumbuh dalam ilmu, adab, dan kemandirian — dengan pendampingan asatidz dan musyrif yang berpengalaman.',
                'keunggulan' => self::KEUNGGULAN, 'spmb_jalur_id' => $kategori === 'tahfidz' ? ($jalur['TAHFIDZ'] ?? null) : ($jalur['REG'] ?? null),
                'foto_asli' => $asli, 'alt_teks' => "{$judul} — ilustrasi {$singkat}", 'is_tayang' => true, 'terbit_pada' => now()->subDay()->toDateTimeString(),
            ])->data['id'];

            foreach ($pendukung->take(3)->values() as $n => $namaPendukung) {
                $p = $this->salinFoto($folder, (string) $namaPendukung, $nama.'-'.$n);
                if ($p !== null) {
                    $this->jalankan(SimpanFotoGaleri::class, ['galeri_pondok_id' => $id, 'foto_asli' => $p, 'keterangan' => "Suasana {$singkat}", 'urutan' => $n + 1]);
                }
            }
            $pendukung = $pendukung->slice(1)->concat($pendukung->take(1))->values();
        }
    }

    private function berita(): void
    {
        if (Berita::query()->exists()) {
            return;
        }

        $daftar = [
            ['Pembukaan SPMB Gelombang 1', 'Pendaftaran santri baru dibuka secara daring.', 'Alhamdulillah, pendaftaran santri baru gelombang 1 telah dibuka. Calon wali dapat mendaftar lewat menu Daftar SPMB, mengunggah berkas, dan memantau status secara mandiri.'],
            ['Wisuda Tahfidz Angkatan Ke-7', '42 santri menuntaskan hafalan 5 juz.', 'Sebanyak 42 santri mengikuti wisuda tahfidz. Para wisudawan diuji langsung oleh dewan muhaffizh di hadapan wali santri.'],
            ['Santri Raih Juara Olimpiade Sains', 'Tim lab sains meraih medali perak tingkat provinsi.', 'Tim olimpiade sains pondok meraih medali perak pada kompetisi tingkat provinsi. Prestasi ini buah pembinaan rutin di laboratorium.'],
            ['Kajian Akbar Bersama Wali Santri', 'Silaturahim dan kajian parenting islami.', 'Pondok mengundang seluruh wali santri dalam kajian akbar bertema pendidikan anak di era digital, dilanjutkan temu wali kelas.'],
        ];

        foreach ($daftar as $i => [$judul, $ringkas, $isi]) {
            $id = (int) $this->jalankan(SimpanBerita::class, ['judul' => $judul, 'ringkasan' => $ringkas, 'isi' => "<p>{$isi}</p>"])->data['id'];
            $this->jalankan(TerbitkanBerita::class, ['berita_id' => $id, 'aksi' => 'terbit', 'terbit_pada' => now()->subDays(3 + $i * 6)->toDateTimeString()]);
        }
    }

    /** Akun demo portal: wali 3 anak (pemilih anak) & santri terhubung. Login: email atau HP 081200009999. */
    private function portal(Unit $unit): void
    {
        $userWali = User::query()->where('email', 'wali-santri@nuqth.test')->first();
        $userSantri = User::query()->where('email', 'santri@nuqth.test')->first();

        if ($userWali === null || Wali::query()->withoutGlobalScopes()->where('user_id', $userWali->id)->exists()) {
            return;
        }

        $anak = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('unit_id', $unit->id)
            ->where('status', StatusSantri::Aktif->value)->whereNotNull('kelas_id')->orderBy('id')->limit(3)->get();

        $hp = '6281200009999';
        $userWali->forceFill(['phone' => $hp])->save();
        $wali = Wali::query()->create(['nama' => $userWali->name, 'hubungan' => 'ayah', 'phone' => $hp, 'user_id' => $userWali->id, 'pekerjaan' => 'Wiraswasta']);

        foreach ($anak as $s) {
            $s->wali()->syncWithoutDetaching([$wali->id => ['hubungan' => 'ayah', 'is_utama' => false]]);
        }

        if ($userSantri !== null && ($pertama = $anak->first()) !== null && $pertama->user_id === null) {
            $pertama->forceFill(['user_id' => $userSantri->id])->save();
        }
    }

    private function salinFoto(string $folder, string $nama, ?string $akhiran = null): ?string
    {
        $sumber = $folder.'/'.$nama.'.webp';
        if (! File::exists($sumber)) {
            return null;
        }

        $tujuan = 'galeri/asli/demo-'.($akhiran ?? $nama).'.webp';
        Storage::disk('public')->put($tujuan, (string) File::get($sumber));

        return $tujuan;
    }

    private function berkasMasuk(): string
    {
        $path = 'spmb/masuk/'.Str::random(40).'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n1 0 obj<< /Type /Catalog >>endobj\ntrailer<< /Root 1 0 R >>\n%%EOF");

        return $path;
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(string $action, array $input, ?Actor $actor = null): ActionResult
    {
        $hasil = $this->runner->run(app($action), $actor ?? Actor::system(), $input);

        if (! $hasil->isOk()) {
            throw new RuntimeException("DemoPublikSeeder: {$action} gagal — {$hasil->message}");
        }

        return $hasil;
    }
}
