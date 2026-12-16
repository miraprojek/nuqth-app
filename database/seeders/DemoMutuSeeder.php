<?php

namespace Database\Seeders;

use App\Actions\Kinerja\CatatHasilSupervisi;
use App\Actions\Kinerja\IsiAdministrasiUstadz;
use App\Actions\Kinerja\JadwalkanSupervisi;
use App\Actions\Kinerja\SimpanInstrumenSupervisi;
use App\Actions\Kinerja\SimpanPortofolio;
use App\Actions\Kinerja\SimpanTugasTambahan;
use App\Actions\Kinerja\VerifikasiAdministrasiUstadz;
use App\Actions\Komunikasi\Alumni\IsiTracer;
use App\Actions\Komunikasi\Alumni\KirimTautanTracer;
use App\Actions\Komunikasi\Survei\IsiSurvei;
use App\Actions\Komunikasi\Survei\SimpanSurvei;
use App\Actions\Komunikasi\Survei\UbahStatusSurvei;
use App\Actions\Mutu\MajukanTahapSpmi;
use App\Actions\Mutu\PerbaruiProgresRkt;
use App\Actions\Mutu\PerbaruiRaporPondok;
use App\Actions\Mutu\SimpanDokumenResmi;
use App\Actions\Mutu\SimpanRktProgram;
use App\Actions\Mutu\SimpanSiklusSpmi;
use App\Actions\Mutu\SimpanSop;
use App\Actions\Mutu\SimpanStrukturOrganisasi;
use App\Actions\Mutu\TerbitkanVersiSop;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\KategoriSurveiMutu;
use App\Kinerja\ButirAdministrasi;
use App\Models\Alumni;
use App\Models\MapelKelas;
use App\Models\Pegawai;
use App\Models\SupervisiInstrumen;
use App\Models\Survei;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data demo Fase 9 — Dasbor & Mutu (unit TMI): instrumen & hasil supervisi akademik, checklist administrasi ustadz,
 * tugas tambahan & portofolio, RKT berprogres, SOP berversi, dokumen resmi, struktur organisasi, siklus SPMI,
 * survei mutu (kualitas pembelajaran & kebinekaan) dengan ≥ 12 responden, tracer study ≥ 10 alumni, lalu
 * snapshot Rapor Pondok pertama. Semua lewat ActionRunner; idempoten (dilewati bila instrumen demo sudah ada).
 */
class DemoMutuSeeder extends Seeder
{
    private const INSTRUMEN = 'Supervisi Pembelajaran Kelas (demo)';

    private const BUTIR_SUPERVISI = [
        ['kode' => 'A1', 'aspek' => 'Membuka pelajaran: salam, doa, apersepsi, dan tujuan', 'bobot' => 1],
        ['kode' => 'A2', 'aspek' => 'Penguasaan materi dan ketepatan penjelasan', 'bobot' => 2],
        ['kode' => 'A3', 'aspek' => 'Metode aktif yang melibatkan santri', 'bobot' => 2],
        ['kode' => 'A4', 'aspek' => 'Pengelolaan kelas dan adab belajar', 'bobot' => 1],
        ['kode' => 'A5', 'aspek' => 'Asesmen selama proses dan umpan balik', 'bobot' => 2],
        ['kode' => 'A6', 'aspek' => 'Menutup pelajaran: rangkuman, refleksi, doa', 'bobot' => 1],
    ];

    private ActionRunner $runner;

    private Actor $admin;

    public function run(ActionRunner $runner): void
    {
        $unit = Unit::query()->where('kode', 'TMI')->first();
        $admin = User::query()->where('email', (string) config('nuqth.demo.admin_email'))->first();

        if ($unit === null || $admin === null || SupervisiInstrumen::query()->where('nama', self::INSTRUMEN)->exists()) {
            return;
        }

        $this->runner = $runner;
        $this->admin = Actor::fromUser($admin);

        $ustadz = Pegawai::query()->where('unit_id', $unit->id)->where('jenis', 'ustadz')->where('is_aktif', true)
            ->whereNotNull('user_id')->with('user')->orderBy('id')->get();

        $this->supervisi($unit, $ustadz);
        $this->administrasi($ustadz);
        $this->tugasDanPortofolio($unit, $ustadz);
        $dokumen = $this->dokumen($unit);
        $this->sop($unit, $admin, $dokumen);
        $this->rkt($unit, $ustadz);
        $this->struktur($unit, $admin, $ustadz);
        $this->spmi($unit, $admin);
        $this->surveiMutu($unit);
        $this->tracer();

        $this->jalankan(PerbaruiRaporPondok::class, []);
    }

    /** @param  Collection<int, Pegawai>  $ustadz */
    private function supervisi(Unit $unit, Collection $ustadz): void
    {
        $instrumen = (int) $this->jalankan(SimpanInstrumenSupervisi::class, [
            'unit_id' => $unit->id, 'nama' => self::INSTRUMEN, 'jenis' => array_key_first(SimpanInstrumenSupervisi::JENIS), 'butir' => self::BUTIR_SUPERVISI,
        ])->data['id'];

        foreach ($ustadz->take(8)->values() as $n => $p) {
            $mk = MapelKelas::query()->where('pegawai_id', $p->id)->first();
            $selesai = $n < 6;
            $id = (int) $this->jalankan(JadwalkanSupervisi::class, [
                'pegawai_id' => $p->id, 'supervisi_instrumen_id' => $instrumen,
                'tanggal' => ($selesai ? today()->subDays(20 - $n * 2) : today()->addDays(3 + $n))->toDateString(),
                'kelas_id' => $mk?->kelas_id, 'mapel_kelas_id' => $mk?->id,
            ])->data['id'];

            if (! $selesai) {
                continue;
            }

            $skor = [];
            foreach (self::BUTIR_SUPERVISI as $i => $b) {
                $skor[$b['kode']] = $n === 5 ? 2 : min(4, 2 + (($n + $i) % 3));
            }

            $this->jalankan(CatatHasilSupervisi::class, [
                'supervisi_id' => $id, 'skor' => $skor,
                'catatan' => $n === 5 ? 'Pembelajaran masih satu arah; santri pasif.' : 'Pembelajaran runtut dan santri terlibat.',
                'tindak_lanjut' => $n === 5 ? 'Pendampingan metode aktif oleh wakil kurikulum, supervisi ulang bulan depan.' : null,
            ]);
        }
    }

    /** @param  Collection<int, Pegawai>  $ustadz */
    private function administrasi(Collection $ustadz): void
    {
        $butir = ButirAdministrasi::kunci();

        foreach ($ustadz->take(6)->values() as $n => $p) {
            // Ambil ulang satu per satu: Actor::fromUser membaca relasi izin (lazy loading dilarang pada koleksi).
            $aktor = Actor::fromUser(User::query()->findOrFail($p->user_id));

            foreach (array_slice($butir, 0, 6 - $n) as $i => $k) {
                $id = (int) $this->jalankan(IsiAdministrasiUstadz::class, [
                    'butir' => $k, 'tautan' => 'https://drive.example.test/perangkat/'.Str::slug($p->nama()).'/'.$k,
                ], $aktor)->data['id'];

                if ($i < 3) {
                    $this->jalankan(VerifikasiAdministrasiUstadz::class, ['administrasi_ustadz_id' => $id, 'keputusan' => 'diverifikasi']);
                } elseif ($i === 3 && $n % 2 === 0) {
                    $this->jalankan(VerifikasiAdministrasiUstadz::class, [
                        'administrasi_ustadz_id' => $id, 'keputusan' => 'ditolak', 'catatan' => 'Lengkapi capaian pembelajaran per bab.',
                    ]);
                }
            }
        }
    }

    /** @param  Collection<int, Pegawai>  $ustadz */
    private function tugasDanPortofolio(Unit $unit, Collection $ustadz): void
    {
        $tugas = ['Pembina OSPP (organisasi santri)', 'Koordinator tahfidz', 'Pembina pramuka', 'Operator rapor'];

        foreach ($ustadz->take(count($tugas))->values() as $n => $p) {
            $this->jalankan(SimpanTugasTambahan::class, [
                'pegawai_id' => $p->id, 'unit_id' => $unit->id, 'tugas' => $tugas[$n], 'nomor_sk' => sprintf('%03d/SK/TMI/VII/%s', 40 + $n, today()->format('Y')),
                'mulai' => today()->startOfYear()->addMonths(6)->subYear()->toDateString(), 'jam_ekuivalen' => [6, 4, 2, 2][$n],
            ]);
        }

        $jenis = array_keys(SimpanPortofolio::JENIS);
        $judul = ['Pelatihan Kurikulum Merdeka di pesantren', 'Sertifikat tahsin & sanad Al-Qur\'an', 'Modul ajar nahwu berbasis proyek'];

        foreach ($ustadz->take(3)->values() as $n => $p) {
            $this->jalankan(SimpanPortofolio::class, [
                'pegawai_id' => $p->id, 'jenis' => $jenis[$n % count($jenis)], 'judul' => $judul[$n],
                'tanggal' => today()->subMonths(2 + $n)->toDateString(), 'penyelenggara' => ['Kemenag Kab.', 'Lembaga Tahfidz', 'Mandiri'][$n],
            ]);
        }
    }

    /** @return array<string, int> */
    private function dokumen(Unit $unit): array
    {
        $tahun = today()->format('Y');
        $data = [
            'tatib' => ['sk', '012/SK/TMI/VII/'.$tahun, 'SK Tata Tertib Santri', 'tata tertib, disiplin, seragam, pelanggaran',
                'Mengatur kewajiban dan larangan santri: kehadiran salat berjamaah, seragam dan berpakaian sopan, penggunaan gawai, serta tingkat sanksi pelanggaran ringan, sedang, dan berat beserta pembinaannya.'],
            'kalender' => ['kebijakan', '015/SK/TMI/VII/'.$tahun, 'Kebijakan Kalender Pendidikan', 'kalender, libur, ujian',
                'Menetapkan hari efektif, libur semester, pekan ujian, dan perpulangan santri untuk tahun ajaran berjalan.'],
            'kepegawaian' => ['pedoman', null, 'Pedoman Kepegawaian Ustadz & Tendik', 'kepegawaian, cuti, gaji, kinerja',
                'Mengatur rekrutmen, hak cuti, penilaian kinerja (kehadiran, jurnal mengajar, ketepatan nilai, supervisi), serta pembinaan pegawai.'],
            'uks' => ['pedoman', null, 'Pedoman Layanan UKS', 'kesehatan, uks, rujukan',
                'Alur pemeriksaan santri sakit, rujukan ke puskesmas/rumah sakit, pemberitahuan wali, dan pencatatan obat.'],
            'lpj' => ['laporan', null, 'Laporan Evaluasi Diri Semester Ganjil', 'evaluasi diri, mutu, rapor pondok',
                'Ringkasan capaian 8 bidang Rapor Pondok, temuan supervisi, dan rencana tindak lanjut semester berikutnya.'],
            'gaji' => ['sk', '020/SK/YYS/I/'.$tahun, 'SK Skala Honorarium Pegawai', 'gaji, honor, tunjangan',
                'Skala honorarium per jam pelajaran dan tunjangan jabatan tambahan.', true],
        ];

        $id = [];
        foreach ($data as $k => $d) {
            $id[$k] = (int) $this->jalankan(SimpanDokumenResmi::class, [
                'unit_id' => $unit->id, 'jenis' => $d[0], 'nomor' => $d[1], 'judul' => $d[2], 'kata_kunci' => $d[3], 'isi_teks' => $d[4],
                'tanggal' => today()->subMonths(5)->toDateString(), 'rahasia' => $d[5] ?? false,
            ])->data['id'];
        }

        return $id;
    }

    /** @param  array<string, int>  $dokumen */
    private function sop(Unit $unit, User $admin, array $dokumen): void
    {
        $data = [
            ['SOP-KES-01', 'Penanganan santri sakit', 'kesiswaan', [
                "1. Musyrif mencatat keluhan dan membawa santri ke UKS.\n2. Petugas UKS memeriksa dan mencatat di aplikasi.\n3. Bila perlu rujukan, wali diberi tahu sebelum berangkat.\n4. Santri rawat inap UKS dicek tiap 4 jam.",
                "1. Musyrif mencatat keluhan dan membawa santri ke UKS.\n2. Petugas UKS memeriksa dan mencatat di aplikasi (prioritas otomatis).\n3. Bila perlu rujukan, wali diberi tahu lewat notifikasi sebelum berangkat.\n4. Santri rawat inap UKS dicek tiap 4 jam; malam hari oleh piket keamanan.",
            ]],
            ['SOP-AKD-01', 'Input dan verifikasi nilai', 'kurikulum', [
                "1. Ustadz menginput nilai paling lambat tenggat yang ditetapkan.\n2. Wali kelas memeriksa kelengkapan.\n3. Wakil kurikulum mengunci nilai sebelum rapor dicetak.",
            ]],
            ['SOP-KEU-01', 'Verifikasi bukti transfer wali', 'keuangan', [
                "1. Bendahara memeriksa mutasi rekening.\n2. Bukti yang cocok diverifikasi pada hari yang sama.\n3. Bukti tidak cocok ditolak dengan alasan dan wali diberi tahu.",
            ]],
        ];

        foreach ($data as [$kode, $judul, $bidang, $versi]) {
            $sop = (int) $this->jalankan(SimpanSop::class, ['unit_id' => $unit->id, 'kode' => $kode, 'judul' => $judul, 'bidang' => $bidang, 'pemilik_user_id' => $admin->id])->data['id'];

            foreach ($versi as $i => $isi) {
                $this->jalankan(TerbitkanVersiSop::class, [
                    'sop_id' => $sop, 'isi' => $isi, 'catatan_perubahan' => $i === 0 ? 'Versi awal' : 'Pemberitahuan wali lewat aplikasi & piket malam',
                    'berlaku_mulai' => today()->subMonths(count($versi) - $i + 1)->toDateString(),
                    'dokumen_resmi_id' => $kode === 'SOP-KES-01' ? $dokumen['uks'] : null,
                ]);
            }
        }
    }

    /** @param  Collection<int, Pegawai>  $ustadz */
    private function rkt(Unit $unit, Collection $ustadz): void
    {
        $tahun = (int) today()->format('Y');
        $pj = $ustadz->pluck('user_id')->filter()->values();
        $data = [
            ['kurikulum', 'Workshop modul ajar berbasis proyek', 'Seluruh ustadz memiliki modul ajar terverifikasi', 7_500_000, 100, 7_250_000],
            ['kurikulum', 'Supervisi akademik dua kali per semester', '100% ustadz disupervisi', 1_500_000, 60, 600_000],
            ['kesiswaan', 'Program pembiasaan 7 kebiasaan', 'Rata-rata skor kebiasaan ≥ 5 dari 7', 3_000_000, 45, 1_200_000],
            ['sarpras', 'Renovasi kamar mandi asrama putra', '12 kamar mandi layak pakai', 45_000_000, 30, 15_000_000],
            ['keuangan', 'Digitalisasi pembayaran syahriah', '≥ 80% tagihan dibayar lewat kanal digital', 5_000_000, 80, 4_100_000],
            ['humas', 'Tracer study alumni 5 angkatan', '≥ 50 alumni mengisi', 1_000_000, 0, 0],
            ['mutu', 'Penyusunan dokumen evaluasi diri', 'Dokumen EDS disahkan mudir', 2_000_000, 20, 300_000],
        ];

        foreach ($data as $n => [$bidang, $nama, $indikator, $anggaran, $progres, $realisasi]) {
            $id = (int) $this->jalankan(SimpanRktProgram::class, [
                'unit_id' => $unit->id, 'tahun' => $tahun, 'bidang' => $bidang, 'nama' => $nama, 'indikator' => $indikator,
                'pj_user_id' => $pj->get($n % max(1, $pj->count())), 'anggaran' => $anggaran,
                'mulai' => today()->startOfYear()->toDateString(), 'selesai' => today()->endOfYear()->toDateString(),
            ])->data['id'];

            if ($progres > 0) {
                $this->jalankan(PerbaruiProgresRkt::class, ['rkt_program_id' => $id, 'progres' => $progres, 'realisasi' => $realisasi]);
            }
        }
    }

    /** @param  Collection<int, Pegawai>  $ustadz */
    private function struktur(Unit $unit, User $admin, Collection $ustadz): void
    {
        $mudir = (int) $this->jalankan(SimpanStrukturOrganisasi::class, [
            'jabatan' => 'Mudir', 'user_id' => $admin->id, 'nomor_sk' => '001/SK/YYS/VII/'.today()->format('Y'), 'urutan' => 1,
        ])->data['id'];

        $jabatan = ['Wakil Mudir Bidang Kurikulum', 'Wakil Mudir Bidang Kesiswaan', 'Kepala Pengasuhan', 'Bendahara', 'Kepala Tata Usaha'];

        foreach ($jabatan as $n => $j) {
            $this->jalankan(SimpanStrukturOrganisasi::class, [
                'unit_id' => $unit->id, 'jabatan' => $j, 'atasan_id' => $mudir, 'urutan' => 10 + $n,
                'user_id' => $ustadz->get($n)?->user_id, 'nama_pejabat' => $ustadz->get($n) === null ? 'Belum ditetapkan' : null,
            ]);
        }
    }

    private function spmi(Unit $unit, User $admin): void
    {
        $tahun = (int) today()->format('Y');
        $a = (int) $this->jalankan(SimpanSiklusSpmi::class, [
            'unit_id' => $unit->id, 'tahun' => $tahun, 'standar' => 'Standar proses pembelajaran', 'target' => '≥ 90% sesi mengajar memiliki jurnal; nilai supervisi rata-rata ≥ 80',
            'pj_user_id' => $admin->id,
        ])->data['id'];
        $this->jalankan(MajukanTahapSpmi::class, ['spmi_siklus_id' => $a, 'catatan' => 'Standar disahkan dalam rapat pimpinan.']);
        $this->jalankan(MajukanTahapSpmi::class, ['spmi_siklus_id' => $a, 'catatan' => 'Jurnal & supervisi berjalan sesuai jadwal.', 'capaian' => 'Jurnal 86%, supervisi 6 dari 8 ustadz']);

        $b = (int) $this->jalankan(SimpanSiklusSpmi::class, [
            'unit_id' => $unit->id, 'tahun' => $tahun, 'standar' => 'Standar rasa aman santri', 'target' => 'Skor survei rasa aman ≥ 80 dan tidak ada laporan perundungan berat',
        ])->data['id'];
        $this->jalankan(MajukanTahapSpmi::class, ['spmi_siklus_id' => $b, 'catatan' => 'Instrumen survei disepakati bersama BK.']);
    }

    private function surveiMutu(Unit $unit): void
    {
        $peran = ['ustadz', 'wali_kelas', 'musyrif', 'admin_unit', 'wakil_kurikulum', 'bendahara'];
        $responden = User::query()->role($peran)->orderBy('id')->limit(20)->pluck('id');
        $survei = [
            [KategoriSurveiMutu::KualitasPembelajaran, 'Survei Kualitas Pembelajaran', [
                'Ustadz datang tepat waktu dan mengajar sesuai jadwal', 'Penjelasan materi mudah dipahami santri',
                'Santri aktif bertanya dan berdiskusi', 'Penilaian disampaikan dengan umpan balik yang jelas',
            ]],
            [KategoriSurveiMutu::Kebinekaan, 'Survei Kebinekaan & Akhlak Sosial', [
                'Santri dari berbagai daerah saling menghormati', 'Santri menolong teman tanpa membedakan asal',
                'Perbedaan pendapat diselesaikan dengan musyawarah', 'Santri santun kepada tamu dan masyarakat sekitar',
            ]],
        ];

        foreach ($survei as $s => [$kategori, $judul, $pertanyaan]) {
            $id = (int) $this->jalankan(SimpanSurvei::class, [
                'unit_id' => $unit->id, 'judul' => $judul, 'target_peran' => $peran, 'anonim' => true, 'kategori_mutu' => $kategori->value,
                'mulai' => today()->subDays(14)->toDateString(), 'selesai' => today()->addDays(14)->toDateString(),
                'pertanyaan' => [...array_map(fn (string $t): array => ['teks' => $t, 'jenis' => 'skala', 'wajib' => true], $pertanyaan),
                    ['teks' => 'Saran perbaikan', 'jenis' => 'teks', 'wajib' => false]],
            ])->data['id'];
            $this->jalankan(UbahStatusSurvei::class, ['survei_id' => $id, 'aksi' => 'buka']);

            $p = Survei::query()->findOrFail($id)->pertanyaan()->where('jenis', 'skala')->pluck('id');

            foreach ($responden as $n => $u) {
                $jawaban = [];
                foreach ($p as $i => $pid) {
                    $jawaban[$pid] = (string) (3 + (($n + $i + $s) % 3 === 0 ? 2 : 1) - ($n % 7 === 0 ? 1 : 0));
                }

                $this->jalankan(IsiSurvei::class, ['survei_id' => $id, 'jawaban' => $jawaban], Actor::fromUser(User::query()->findOrFail($u)));
            }
        }
    }

    private function tracer(): void
    {
        $kegiatan = ['kuliah', 'bekerja', 'kuliah', 'mengabdi', 'wirausaha', 'kuliah', 'kuliah', 'bekerja', 'mengabdi', 'kuliah', 'lainnya', 'kuliah'];

        foreach (Alumni::query()->orderBy('id')->limit(12)->get() as $n => $a) {
            // Skenario demo: tautan "sudah dikirim" — token dibuat di sini, hanya hash-nya yang disimpan (D-102).
            $token = Str::random(40);
            $a->forceFill(['tracer_token_hash' => KirimTautanTracer::hashToken($token), 'tracer_token_kedaluwarsa' => now()->addDays(30), 'tracer_dikirim_pada' => now()])->save();

            $this->jalankan(IsiTracer::class, [
                'token' => $token, 'kegiatan' => $kegiatan[$n % count($kegiatan)], 'instansi' => $a->instansi, 'kota' => $a->kota,
                'relevansi' => 3 + $n % 3, 'kepuasan' => 4 + ($n % 4 === 0 ? 1 : 0) - ($n % 5 === 0 ? 1 : 0), 'rentang_penghasilan' => 'tidak',
            ], Actor::publik());
        }
    }

    /**
     * @param  class-string  $action
     * @param  array<string, mixed>  $input
     */
    private function jalankan(string $action, array $input, ?Actor $actor = null): ActionResult
    {
        $hasil = $this->runner->run(app($action), $actor ?? $this->admin, $input);

        if (! $hasil->isOk()) {
            throw new RuntimeException("DemoMutuSeeder: {$action} gagal — {$hasil->message}");
        }

        return $hasil;
    }
}
