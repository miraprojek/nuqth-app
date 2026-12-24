<?php

namespace Database\Seeders;

use App\Actions\Akademik\AktifkanTahunAjaran;
use App\Actions\Akademik\BuatAgendaKalender;
use App\Actions\Akademik\BuatTahunAjaran;
use App\Actions\Akun\BuatAkun;
use App\Actions\Organisasi\BuatUnit;
use App\Actions\Organisasi\UbahYayasan;
use App\Actions\Sistem\UbahPengaturan;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Models\KalenderEvent;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Models\User;
use App\Support\AksesUnit;
use App\Support\Peran;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Data dummy untuk pengembangan (SPEC §18). Fase 1: yayasan, 3 unit, tahun ajaran aktif,
 * kalender akademik, dan 1 akun contoh per peran. Fase 2: data master (DemoMasterDataSeeder); Fase 5: pembinaan (DemoPembinaanSeeder); Fase 10: galeri, berita, SPMB & akun portal (DemoPublikSeeder). Semua penulisan bisnis lewat ActionRunner
 * (aktor sistem) sehingga tercatat di audit. Idempoten.
 */
class DemoSeeder extends Seeder
{
    /** Nama contoh per peran (Super Admin = akun admin demo). */
    private const AKUN = [
        'admin_unit' => 'Siti Aminah',
        'mudir' => 'KH. Ahmad Fauzi',
        'wakil_kurikulum' => 'Ust. Muhammad Ridwan',
        'wakil_kesiswaan' => 'Ust. Abdul Hakim',
        'wakil_sarpras' => 'Ust. Hasan Basri',
        'wakil_humas' => 'Ust. Faisal Rahman',
        'ustadz' => 'Ust. Umar Syarif',
        'wali_kelas' => 'Ustzh. Nur Aisyah',
        'musyrif' => 'Ust. Zainal Arifin',
        'konselor' => 'Ustzh. Fatimah Zahra',
        'psikolog' => 'Psikolog Demo',
        'petugas_uks' => 'Dewi Lestari, A.Md.Kep.',
        'bendahara' => 'Hj. Khadijah',
        'kasir_koperasi' => 'Rizki Ramadhan',
        'pustakawan' => 'Lutfi Hakim',
        'tendik' => 'Bambang Sutrisno',
        'kesekretariatan' => 'Ust. Ilham Maulana',
        'santri' => 'Muhammad Iqbal',
        'wali_santri' => 'Slamet Riyadi',
        'alumni' => 'Ahmad Zaki',
    ];

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder tidak boleh dijalankan di production.');
        }

        $this->runner = $runner;
        $this->call(ProductionSeeder::class);

        $this->identitas();
        $units = $this->unit();
        $this->tahunAjaran($units);
        $this->kalender($units['TMI']);
        $this->akun($units['TMI']);
        $this->call(DemoMasterDataSeeder::class);
        $this->call(DemoKehadiranSeeder::class);
        $this->call(DemoWajahLokasiSeeder::class);
        $this->call(DemoAkademikSeeder::class);
        $this->call(DemoPembinaanSeeder::class);
        $this->call(DemoKeuanganSeeder::class);
        $this->call(DemoKeuanganLanjutanSeeder::class);
        $this->call(DemoLayananSeeder::class);
        $this->call(DemoMutuSeeder::class);
        $this->call(DemoPublikSeeder::class);
        $this->call(DemoAgentSeeder::class);
        $this->call(KurikulumTmiSeeder::class);
        $this->call(DemoKurikulumSeeder::class);
        $this->call(DemoCbtSeeder::class);
        $this->call(DemoUjianSeeder::class);
        $this->call(Demo12d1Seeder::class);
        $this->call(Demo12d2Seeder::class);
        $this->call(Demo12e1Seeder::class);
        $this->call(Demo12e2Seeder::class);
        $this->call(Demo12e3Seeder::class);
        $this->call(Demo12f2Seeder::class); // sebelum Demo12fSeeder, yang membuka shift kasir
        $this->call(Demo12fSeeder::class);
        $this->call(Demo12gSeeder::class);
        $this->call(Demo12g2Seeder::class);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function jalankan(string $action, array $input): void
    {
        $result = $this->runner->run(app($action), Actor::system(), $input);

        if (! $result->isOk()) {
            throw new RuntimeException("DemoSeeder: {$action} gagal — {$result->message}");
        }
    }

    private function identitas(): void
    {
        $this->jalankan(UbahPengaturan::class, [
            'values' => [
                'pondok' => [
                    'nama' => 'Pondok Pesantren Darul Nuqth (Demo)',
                    'tagline' => 'Mencetak generasi berilmu dan berakhlak',
                    'alamat' => 'Jl. Pesantren No. 1, Desa Gontor, Kec. Mlarak',
                    'kota_ttd' => 'Ponorogo',
                    'telepon' => '081234567890',
                    'email' => 'info@darulnuqth.test',
                    'kode_surat' => 'PP-DN',
                    'janji_santri' => 'Kami santri Darul Nuqth berjanji menjaga akhlak, giat menuntut ilmu, dan menaati tata tertib pondok.',
                    'rekening' => [
                        ['jenis' => 'bank', 'nama' => 'BSI', 'nomor' => '7123456789', 'atas_nama' => 'Yayasan Darul Nuqth'],
                    ],
                ],
            ],
        ]);

        $this->jalankan(UbahYayasan::class, [
            'nama' => 'Yayasan Darul Nuqth',
            'nomor_sk' => 'AHU-0001234.AH.01.04.Tahun 2020',
            'alamat' => 'Jl. Pesantren No. 1, Ponorogo',
        ]);
    }

    /**
     * @return array<string, Unit>
     */
    private function unit(): array
    {
        $data = [
            ['kode' => 'TMI', 'nama' => 'Tarbiyatul Mu\'allimin al-Islamiyah', 'jenjang' => 'tmi', 'kurikulum' => 'KMI'],
            ['kode' => 'SMP', 'nama' => 'SMP Darul Nuqth', 'jenjang' => 'smp', 'kurikulum' => 'Kurikulum Merdeka', 'npsn' => '20512345'],
            ['kode' => 'SMK', 'nama' => 'SMK Darul Nuqth', 'jenjang' => 'smk', 'kurikulum' => 'Kurikulum Merdeka', 'npsn' => '20512346'],
        ];

        foreach ($data as $unit) {
            if (! Unit::query()->where('kode', $unit['kode'])->exists()) {
                $this->jalankan(BuatUnit::class, $unit);
            }
        }

        return Unit::query()->whereIn('kode', ['TMI', 'SMP', 'SMK'])->get()->keyBy('kode')->all();
    }

    /**
     * @param  array<string, Unit>  $units
     */
    private function tahunAjaran(array $units): void
    {
        foreach ($units as $unit) {
            $ta = TahunAjaran::query()->where('unit_id', $unit->id)->where('nama', '2026/2027')->first();

            if ($ta === null) {
                $this->jalankan(BuatTahunAjaran::class, [
                    'unit_id' => $unit->id,
                    'nama' => '2026/2027',
                    'mulai' => '2026-07-13',
                    'selesai' => '2027-06-30',
                    'semester_aktif' => 1,
                ]);

                $ta = TahunAjaran::query()->where('unit_id', $unit->id)->where('nama', '2026/2027')->firstOrFail();
            }

            if (! $ta->is_aktif) {
                $this->jalankan(AktifkanTahunAjaran::class, ['tahun_ajaran_id' => $ta->id]);
            }
        }
    }

    private function kalender(Unit $tmi): void
    {
        $agenda = [
            ['judul' => 'Khutbatul Arsy (pekan perkenalan)', 'jenis' => 'kegiatan', 'tanggal_mulai' => '2026-07-20', 'tanggal_selesai' => '2026-07-25', 'unit_id' => $tmi->id],
            ['judul' => 'Upacara HUT Kemerdekaan RI', 'jenis' => 'kegiatan', 'tanggal_mulai' => '2026-08-17', 'tanggal_selesai' => '2026-08-17'],
            ['judul' => 'Libur Maulid Nabi Muhammad SAW', 'jenis' => 'libur', 'tanggal_mulai' => '2026-08-25', 'tanggal_selesai' => '2026-08-25'],
            ['judul' => 'Ujian Tengah Semester Ganjil', 'jenis' => 'ujian', 'tanggal_mulai' => '2026-09-21', 'tanggal_selesai' => '2026-09-26'],
            ['judul' => 'Ujian Akhir Semester Ganjil', 'jenis' => 'ujian', 'tanggal_mulai' => '2026-12-07', 'tanggal_selesai' => '2026-12-12'],
            ['judul' => 'Libur Semester Ganjil', 'jenis' => 'libur', 'tanggal_mulai' => '2026-12-21', 'tanggal_selesai' => '2027-01-02'],
            ['judul' => 'Masuk lebih awal untuk remedial', 'jenis' => 'efektif_khusus', 'tanggal_mulai' => '2027-01-02', 'tanggal_selesai' => '2027-01-02', 'unit_id' => $tmi->id],
            ['judul' => 'Libur Idul Fitri 1448 H', 'jenis' => 'libur', 'tanggal_mulai' => '2027-03-04', 'tanggal_selesai' => '2027-03-20'],
        ];

        foreach ($agenda as $item) {
            if (! KalenderEvent::query()->where('judul', $item['judul'])->exists()) {
                $this->jalankan(BuatAgendaKalender::class, $item);
            }
        }
    }

    private function akun(Unit $tmi): void
    {
        $sandi = (string) config('nuqth.demo.admin_password');
        $emailAdmin = (string) config('nuqth.demo.admin_email');

        $admin = User::query()->updateOrCreate(['email' => $emailAdmin], [
            'name' => 'Admin Demo',
            'password' => $sandi,
            'status' => User::STATUS_AKTIF,
            'email_verified_at' => now(),
        ]);
        $admin->syncRoles([Peran::SUPER_ADMIN]);

        $baris = [[Peran::label(Peran::SUPER_ADMIN), $emailAdmin]];

        foreach (self::AKUN as $peran => $nama) {
            $email = str_replace('_', '-', $peran).'@nuqth.test';
            $aksesSemua = in_array(AksesUnit::IZIN_SEMUA, Peran::izinBawaan($peran), true);
            $ada = User::query()->where('email', $email)->first();

            if ($ada !== null && $ada->roles()->doesntExist()) {
                // Akun demo lama yang kehilangan peran (mis. setelah rollback migrasi izin): pulihkan.
                $ada->syncRoles([$peran]);
                $ada->units()->sync($aksesSemua ? [] : [$tmi->id]);
            }

            if ($ada === null) {
                $this->jalankan(BuatAkun::class, [
                    'name' => $nama,
                    'email' => $email,
                    'password' => $sandi,
                    'roles' => [$peran],
                    'units' => $aksesSemua ? [] : [$tmi->id],
                    'wajib_ganti_sandi' => false,
                ]);
            }

            $baris[] = [Peran::label($peran), $email];
        }

        if ($this->command !== null) {
            $this->command->info('Akun demo (sandi dari DEMO_ADMIN_PASSWORD di .env):');
            $this->command->table(['Peran', 'Email'], $baris);
            $this->command->warn('Super Admin, Mudir, dan Bendahara wajib memasang verifikasi dua langkah saat pertama masuk.');
        }
    }
}
