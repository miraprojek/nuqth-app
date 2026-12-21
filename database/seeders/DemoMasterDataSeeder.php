<?php

namespace Database\Seeders;

use App\Actions\Akademik\AturPengampu;
use App\Actions\Akademik\BuatJadwal;
use App\Actions\Akademik\BuatJamPelajaran;
use App\Actions\Akademik\BuatKelas;
use App\Actions\Akademik\BuatMapel;
use App\Actions\Akademik\BuatRuang;
use App\Actions\Impor\ImporPegawai;
use App\Actions\Impor\ImporSantri;
use App\Actions\Kepegawaian\BuatPegawai;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Pegawai;
use App\Models\Ruang;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Data master demo Fase 2 (SPEC §18): per unit 6 kelas (18), 8 mapel, jam pelajaran, 15 ustadz (45),
 * pengampu & jadwal tanpa bentrok, 180 santri (540) dengan 700 wali (kakak-adik berbagi wali).
 * Semua lewat Action (impor untuk santri & ustadz) sehingga validasi, deteksi bentrok, dan audit ikut teruji.
 * Deterministik (tanpa Faker) dan idempoten.
 */
class DemoMasterDataSeeder extends Seeder
{
    public const KELAS_PER_UNIT = 6;

    public const SANTRI_PER_KELAS = 30;

    public const USTADZ_PER_UNIT = 15;

    /** Pasangan kakak-adik per unit: santri ke-i (kelas 1–2) berbagi wali dengan santri ke-(i+90) (kelas 4–5). */
    private const PASANGAN_SAUDARA = 50;

    /** @var array<string, array{tingkat: list<int>, mapel: list<array{0: string, 1: string, 2: string, 3: string, 4?: string}>}> */
    private const UNIT = [
        'TMI' => [
            'tingkat' => [1, 2, 3],
            'mapel' => [
                ['ARB', 'Bahasa Arab', 'diniyah', 'arab', 'اللغة العربية'],
                ['NHW', 'Nahwu', 'diniyah', 'arab', 'النحو'],
                ['SHF', 'Shorof', 'diniyah', 'arab', 'الصرف'],
                ['FIQ', 'Fiqih', 'diniyah', 'arab', 'الفقه'],
                ['TFS', 'Tafsir', 'diniyah', 'arab', 'التفسير'],
                ['HDS', 'Hadits', 'diniyah', 'arab', 'الحديث'],
                ['ING', 'Bahasa Inggris', 'umum', 'inggris'],
                ['MTL', 'Al-Muthola\'ah', 'diniyah', 'arab', 'المطالعة'], // pengganti Matematika: rombel pondok hanya memuat mapel kepesantrenan (D-136)
            ],
        ],
        'SMP' => [
            'tingkat' => [7, 8, 9],
            'mapel' => [
                ['PAI', 'Pendidikan Agama Islam', 'umum', 'indonesia'],
                ['BIN', 'Bahasa Indonesia', 'umum', 'indonesia'],
                ['MTK', 'Matematika', 'umum', 'indonesia'],
                ['IPA', 'Ilmu Pengetahuan Alam', 'umum', 'indonesia'],
                ['IPS', 'Ilmu Pengetahuan Sosial', 'umum', 'indonesia'],
                ['ING', 'Bahasa Inggris', 'umum', 'inggris'],
                ['ARB', 'Bahasa Arab', 'muatan_lokal', 'arab', 'اللغة العربية'],
                ['PJK', 'PJOK', 'umum', 'indonesia'],
            ],
        ],
        'SMK' => [
            'tingkat' => [10, 11, 12],
            'mapel' => [
                ['PAI', 'Pendidikan Agama Islam', 'umum', 'indonesia'],
                ['BIN', 'Bahasa Indonesia', 'umum', 'indonesia'],
                ['MTK', 'Matematika', 'umum', 'indonesia'],
                ['ING', 'Bahasa Inggris', 'umum', 'inggris'],
                ['DKJ', 'Dasar Kejuruan', 'kejuruan', 'indonesia'],
                ['PWB', 'Pemrograman Web', 'kejuruan', 'indonesia'],
                ['BSD', 'Basis Data', 'kejuruan', 'indonesia'],
                ['ARB', 'Bahasa Arab', 'muatan_lokal', 'arab', 'اللغة العربية'],
            ],
        ],
    ];

    /** Jam pelajaran profil pagi: 6 jam belajar + 1 istirahat. */
    private const JAM_PAGI = [
        ['07:00', '07:40', false], ['07:40', '08:20', false], ['08:20', '09:00', false],
        ['09:00', '09:20', true],
        ['09:20', '10:00', false], ['10:00', '10:40', false], ['10:40', '11:20', false],
    ];

    /** Jam sore TMI (diniyah sore). */
    private const JAM_SORE = [['14:00', '14:40', false], ['14:40', '15:20', false]];

    /** Hari jadwal demo: Sabtu–Selasa (pekan pondok dimulai Sabtu). */
    private const HARI = [6, 7, 1, 2];

    private const NAMA_PUTRA = ['Ahmad', 'Muhammad', 'Abdullah', 'Fajar', 'Rizki', 'Hasan', 'Husain', 'Ilham', 'Yusuf', 'Ibrahim', 'Umar', 'Ali', 'Hamzah', 'Zaid', 'Bilal', 'Faris', 'Naufal', 'Rafi', 'Akbar', 'Daffa'];

    private const NAMA_PUTRI = ['Aisyah', 'Fatimah', 'Khadijah', 'Zahra', 'Nabila', 'Salsabila', 'Aulia', 'Hafizah', 'Maryam', 'Nurul', 'Annisa', 'Syifa', 'Azzahra', 'Kayla', 'Alya', 'Naura', 'Zakiyah', 'Hana', 'Rania', 'Qonita'];

    private const NAMA_KELUARGA = ['Pratama', 'Saputra', 'Hidayat', 'Ramadhan', 'Nugroho', 'Firmansyah', 'Kurniawan', 'Wijaya', 'Setiawan', 'Maulana', 'Rahman', 'Hakim', 'Syahputra', 'Fauzan', 'Alfarizi', 'Hamdani', 'Iskandar', 'Mubarok', 'Habibi', 'Zulkarnain', 'Ardiansyah', 'Prasetyo', 'Santoso', 'Hermawan', 'Gunawan', 'Siregar', 'Nasution', 'Lubis', 'Harahap', 'Syahrir'];

    private const KOTA = ['Ponorogo', 'Madiun', 'Magetan', 'Ngawi', 'Pacitan', 'Trenggalek', 'Kediri', 'Surabaya', 'Malang', 'Sidoarjo'];

    private const PEKERJAAN = ['Petani', 'Wiraswasta', 'Pedagang', 'Guru', 'Karyawan swasta', 'PNS', 'Buruh', 'Nelayan', 'TNI/Polri', 'Dosen'];

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;
        $mulai = microtime(true);
        $keluarga = 0;

        foreach (array_keys(self::UNIT) as $u => $kode) {
            $unit = Unit::query()->where('kode', $kode)->firstOrFail();
            $ta = TahunAjaran::query()->where('unit_id', $unit->id)->where('is_aktif', true)->firstOrFail();

            $ustadz = $this->ustadz($unit, $u);
            $mapel = $this->mapel($unit);
            $jam = $this->jam($unit);
            $kelas = $this->kelas($unit, $ta, $ustadz);

            $this->jadwal($kelas, $mapel, $ustadz, $jam);
            $keluarga = $this->santri($unit, $kelas, $u, $keluarga);
        }

        $this->command?->info(sprintf('Data master demo siap dalam %.1f detik.', microtime(true) - $mulai));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function jalankan(string $action, array $input): ActionResult
    {
        $result = $this->runner->run(app($action), Actor::system(), $input);

        if (! $result->isOk()) {
            throw new RuntimeException("DemoMasterDataSeeder: {$action} gagal — {$result->message}");
        }

        return $result;
    }

    /**
     * 15 ustadz per unit. Di TMI dua yang pertama adalah akun demo ustadz@ dan wali-kelas@.
     *
     * @return list<Pegawai>
     */
    private function ustadz(Unit $unit, int $u): array
    {
        $baris = [];
        $nomor = $u * self::USTADZ_PER_UNIT;

        if ($unit->kode === 'TMI') {
            foreach (['wali-kelas@nuqth.test', 'ustadz@nuqth.test'] as $i => $email) {
                $user = User::query()->where('email', $email)->first();

                if ($user !== null && ! Pegawai::query()->withoutGlobalScopes()->where('user_id', $user->id)->exists()) {
                    $this->jalankan(BuatPegawai::class, [
                        'user_id' => $user->id, 'unit_id' => $unit->id, 'jenis' => 'ustadz',
                        'status_kepegawaian' => 'tetap', 'niy' => sprintf('NIY-%04d', $nomor + $i + 1), 'jk' => $i === 0 ? 'P' : 'L',
                    ]);
                }
            }

            $nomor += 2;
        }

        for ($n = $nomor + 1; $n <= ($u + 1) * self::USTADZ_PER_UNIT; $n++) {
            $putri = $n % 4 === 0;
            $baris[] = [
                '_baris' => count($baris) + 2,
                'name' => ($putri ? 'Ustzh. ' : 'Ust. ').$this->nama($n * 7, $putri),
                'email' => sprintf('ustadz-%02d@nuqth.test', $n),
                'phone' => sprintf('0857%08d', $n),
                'jenis' => 'ustadz',
                'status_kepegawaian' => $n % 3 === 0 ? 'tidak_tetap' : 'tetap',
                'niy' => sprintf('NIY-%04d', $n),
                'jk' => $putri ? 'P' : 'L',
                'pendidikan_terakhir' => $n % 5 === 0 ? 'S2' : 'S1',
                'tmt' => sprintf('20%02d-07-01', 10 + $n % 15),
            ];
        }

        $belum = array_filter($baris, fn (array $b): bool => ! User::query()->where('email', $b['email'])->exists());

        if ($belum !== []) {
            $this->jalankan(ImporPegawai::class, ['unit_id' => $unit->id, 'nama_berkas' => "demo-ustadz-{$unit->kode}.xlsx", 'baris' => array_values($belum)]);
        }

        $emails = [...($unit->kode === 'TMI' ? ['wali-kelas@nuqth.test', 'ustadz@nuqth.test'] : []), ...array_column($baris, 'email')];

        return array_map(
            fn (string $email): Pegawai => Pegawai::query()->withoutGlobalScopes()->whereHas('user', fn ($query) => $query->where('email', $email))->firstOrFail(),
            $emails,
        );
    }

    /** @return list<Mapel> */
    private function mapel(Unit $unit): array
    {
        $hasil = [];

        foreach (self::UNIT[$unit->kode]['mapel'] as $i => $m) {
            $ada = Mapel::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->where('kode', $m[0])->first();

            if ($ada === null) {
                $this->jalankan(BuatMapel::class, [
                    'unit_id' => $unit->id, 'kode' => $m[0], 'nama' => $m[1], 'nama_arab' => $m[4] ?? null,
                    'kelompok' => $m[2], 'bahasa_pengantar' => $m[3], 'kkm' => 70, 'urutan' => $i + 1,
                ]);
                $ada = Mapel::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->where('kode', $m[0])->firstOrFail();
            }

            $hasil[] = $ada;
        }

        return $hasil;
    }

    /**
     * @return list<JamPelajaran> jam belajar profil pagi (tanpa istirahat), urut
     */
    private function jam(Unit $unit): array
    {
        $profil = ['pagi' => self::JAM_PAGI, ...($unit->kode === 'TMI' ? ['sore' => self::JAM_SORE] : [])];

        foreach ($profil as $nama => $daftar) {
            foreach ($daftar as $i => [$mulai, $selesai, $istirahat]) {
                $ada = JamPelajaran::query()->withoutGlobalScopes()
                    ->where('unit_id', $unit->id)->where('profil', $nama)->where('urutan', $i + 1)->exists();

                if (! $ada) {
                    $this->jalankan(BuatJamPelajaran::class, [
                        'unit_id' => $unit->id, 'profil' => $nama, 'urutan' => $i + 1,
                        'mulai' => $mulai, 'selesai' => $selesai, 'is_istirahat' => $istirahat,
                    ]);
                }
            }
        }

        return JamPelajaran::query()->withoutGlobalScopes()
            ->where('unit_id', $unit->id)->where('profil', 'pagi')->where('is_istirahat', false)
            ->orderBy('urutan')->get()->all();
    }

    /**
     * @param  list<Pegawai>  $ustadz
     * @return list<Kelas>
     */
    private function kelas(Unit $unit, TahunAjaran $ta, array $ustadz): array
    {
        $hasil = [];
        $k = 0;

        foreach (self::UNIT[$unit->kode]['tingkat'] as $tingkat) {
            foreach (['A', 'B'] as $rombel) {
                $nama = $tingkat.$rombel;
                $kodeRuang = "{$unit->kode}-{$nama}";

                $ruang = Ruang::query()->withoutGlobalScopes()->where('kode', $kodeRuang)->first();

                if ($ruang === null) {
                    $this->jalankan(BuatRuang::class, ['unit_id' => $unit->id, 'kode' => $kodeRuang, 'nama' => "Ruang {$unit->kode} {$nama}", 'kapasitas' => 36]);
                    $ruang = Ruang::query()->withoutGlobalScopes()->where('kode', $kodeRuang)->firstOrFail();
                }

                $kelas = Kelas::query()->withoutGlobalScopes()->where('tahun_ajaran_id', $ta->id)->where('nama', $nama)->first();

                if ($kelas === null) {
                    $this->jalankan(BuatKelas::class, [
                        'unit_id' => $unit->id, 'tahun_ajaran_id' => $ta->id, 'tingkat' => $tingkat, 'nama' => $nama,
                        'wali_kelas_id' => $ustadz[($k * 2) % count($ustadz)]->id, 'ruang_id' => $ruang->id, 'kapasitas' => 32,
                    ]);
                    $kelas = Kelas::query()->withoutGlobalScopes()->where('tahun_ajaran_id', $ta->id)->where('nama', $nama)->firstOrFail();
                }

                $hasil[] = $kelas;
                $k++;
            }
        }

        return $hasil;
    }

    /**
     * Jadwal tanpa bentrok: pada slot t, kelas k belajar mapel (t + k) mod 8, diampu ustadz
     * (k + 6·((m − k) mod 8)) mod 15 — untuk satu slot, nilai itu berbeda untuk tiap kelas.
     *
     * @param  list<Kelas>  $kelas
     * @param  list<Mapel>  $mapel
     * @param  list<Pegawai>  $ustadz
     * @param  list<JamPelajaran>  $jam
     */
    private function jadwal(array $kelas, array $mapel, array $ustadz, array $jam): void
    {
        $jumlahMapel = count($mapel);
        $slot = count(self::HARI) * count($jam);

        foreach ($kelas as $k => $kls) {
            $mk = [];

            foreach ($mapel as $m => $mp) {
                $pengampu = $ustadz[($k + 6 * ((($m - $k) % $jumlahMapel + $jumlahMapel) % $jumlahMapel)) % count($ustadz)];
                $mk[$m] = (int) $this->jalankan(AturPengampu::class, [
                    'kelas_id' => $kls->id, 'mapel_id' => $mp->id, 'pegawai_id' => $pengampu->id, 'jam_per_minggu' => intdiv($slot, $jumlahMapel),
                ])->data['id'];
            }

            if (Jadwal::query()->withoutGlobalScopes()->where('kelas_id', $kls->id)->exists()) {
                continue;
            }

            for ($t = 0; $t < $slot; $t++) {
                $this->jalankan(BuatJadwal::class, [
                    'kelas_id' => $kls->id,
                    'mapel_kelas_id' => $mk[($t + $k) % $jumlahMapel],
                    'hari' => self::HARI[intdiv($t, count($jam))],
                    'jam_pelajaran_id' => $jam[$t % count($jam)]->id,
                    'ruang_id' => $kls->ruang_id,
                ]);
            }
        }
    }

    /**
     * 180 santri per unit lewat ImporSantri. Santri ke-i (i < 50) dan ke-(i+90) bersaudara (berbagi wali);
     * 8 dari tiap 39 keluarga hanya mencatat ibu → total 700 wali untuk 540 santri.
     *
     * @param  list<Kelas>  $kelas
     */
    private function santri(Unit $unit, array $kelas, int $u, int $keluargaAwal): int
    {
        $jumlah = count($kelas) * self::SANTRI_PER_KELAS;
        $keluarga = $keluargaAwal;
        $keluargaSantri = [];
        $baris = [];

        for ($i = 0; $i < $jumlah; $i++) {
            $adik = $i >= 90 && $i < 90 + self::PASANGAN_SAUDARA;
            $keluargaSantri[$i] = $adik ? $keluargaSantri[$i - 90] : $keluarga++;
            $f = $keluargaSantri[$i];
            $g = $u * $jumlah + $i;
            $putri = $g % 2 === 1;
            $kls = $kelas[intdiv($i, self::SANTRI_PER_KELAS)];
            $tingkat = (int) $kls->tingkat;
            $usia = $tingkat <= 3 ? 12 + $tingkat : 6 + $tingkat;
            $namaKeluarga = self::NAMA_KELUARGA[$f % count(self::NAMA_KELUARGA)];
            $tanpaAyah = $f % 39 < 8;

            $baris[] = [
                '_baris' => $i + 2,
                'nis' => sprintf('%s26%04d', $unit->kode === 'TMI' ? '1' : ($unit->kode === 'SMP' ? '2' : '3'), $i + 1),
                'nisn' => sprintf('01%08d', $g + 1),
                'nik' => sprintf('3502%02d%010d', $u + 1, $g + 1),
                'nama' => $this->nama($g, $putri).' '.$namaKeluarga,
                'jk' => $putri ? 'P' : 'L',
                'tempat_lahir' => self::KOTA[$f % count(self::KOTA)],
                'tanggal_lahir' => sprintf('%d-%02d-%02d', 2026 - $usia, 1 + $g % 12, 1 + $g % 28),
                'alamat' => sprintf('Jl. Melati No. %d', 1 + $f % 120),
                'kabupaten' => self::KOTA[$f % count(self::KOTA)],
                'provinsi' => 'Jawa Timur',
                'tanggal_masuk' => '2026-07-13',
                'kelas' => $kls->nama,
                'nama_ayah' => $tanpaAyah ? null : $this->nama($f * 3, false).' '.$namaKeluarga,
                'hp_ayah' => $tanpaAyah ? null : sprintf('0812%08d', $f + 1),
                'pekerjaan_ayah' => $tanpaAyah ? null : self::PEKERJAAN[$f % count(self::PEKERJAAN)],
                'nama_ibu' => $this->nama($f * 5, true),
                'hp_ibu' => sprintf('0813%08d', $f + 1),
                'pekerjaan_ibu' => $f % 3 === 0 ? 'Guru' : 'Ibu rumah tangga',
            ];
        }

        if (! Santri::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->exists()) {
            $this->jalankan(ImporSantri::class, ['unit_id' => $unit->id, 'nama_berkas' => "demo-santri-{$unit->kode}.xlsx", 'baris' => $baris]);
        }

        return $keluarga;
    }

    private function nama(int $n, bool $putri): string
    {
        $daftar = $putri ? self::NAMA_PUTRI : self::NAMA_PUTRA;

        return $daftar[$n % count($daftar)];
    }
}
