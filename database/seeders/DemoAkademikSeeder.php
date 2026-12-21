<?php

namespace Database\Seeders;

use App\Actions\Akademik\Nilai\CatatRemedial;
use App\Actions\Akademik\Nilai\FinalkanNilai;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Actions\Akademik\PasangKomponenBawaan;
use App\Actions\Akademik\Rapor\AturPengaturanRapor;
use App\Actions\Akademik\Rapor\FinalkanRapor;
use App\Actions\Akademik\Rapor\SimpanCatatanRapor;
use App\Actions\Akademik\Rapor\TerbitkanRapor;
use App\Actions\Akademik\Skl\TerbitkanSkl;
use App\Actions\Akademik\Tugas\BuatTugas;
use App\Actions\Akademik\Tugas\NilaiTugas;
use App\Actions\Akademik\Ujian\AnalisisButirSoal;
use App\Actions\Akademik\Ujian\BuatSoal;
use App\Actions\Akademik\Ujian\BuatUjian;
use App\Actions\Akademik\Ujian\CatatKejadianCbt;
use App\Actions\Akademik\Ujian\KoreksiJawaban;
use App\Actions\Akademik\Ujian\MasukCbt;
use App\Actions\Akademik\Ujian\SelesaikanUjian;
use App\Actions\Akademik\Ujian\SimpanJawaban;
use App\Actions\Akademik\Ujian\TerbitkanUjian;
use App\Actions\Akademik\Ujian\TutupUjian;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\JenisSoal;
use App\Enums\Semester;
use App\Models\Jawaban;
use App\Models\Kelas;
use App\Models\MapelKelas;
use App\Models\Pegawai;
use App\Models\PengaturanRapor;
use App\Models\Soal;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use App\Models\Unit;
use App\Models\User;
use App\Queries\Akademik\LembarNilai;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Data demo Fase 4 (SPEC §18): komponen nilai bawaan, pengaturan rapor (TMI = diniyah Arab RTL),
 * nilai 2 kelas per unit, satu kelas perwalian dengan alur lengkap (nilai final → remedial → catatan →
 * rapor final → terbit → SKL ber-QR), bank soal (Arab & rumus), satu CBT selesai + koreksi + analisis
 * butir, satu CBT yang sedang berlangsung (7 hari, untuk dicoba), dan dua tugas. Semua lewat ActionRunner, deterministik & idempoten.
 */
class DemoAkademikSeeder extends Seeder
{
    public const JUDUL_CBT = 'Ulangan Harian 1 (demo CBT)';

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        if (Soal::query()->withoutGlobalScopes()->exists()) {
            $this->command?->info('Data akademik demo sudah ada — dilewati.');

            return;
        }

        $this->runner = $runner;
        $mulai = microtime(true);
        $units = Unit::query()->orderBy('id')->get();

        foreach ($units as $unit) {
            $this->jalankan(PasangKomponenBawaan::class, ['unit_id' => $unit->id]);
        }

        $this->pengaturanRapor($units);

        $wali = $this->kelasPerwalian();
        $kelasDinilai = $this->kelasDinilai($units, $wali);

        foreach ($kelasDinilai as $kelas) {
            foreach (MapelKelas::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->orderBy('id')->get() as $mk) {
                $this->isiNilai($mk);
            }
        }

        if ($wali !== null) {
            $this->alurRapor($wali);
        }

        $ustadz = $this->ustadzDemo();
        $mkUstadz = MapelKelas::query()->withoutGlobalScopes()->where('pegawai_id', $ustadz['pegawai']->id)
            ->whereIn('kelas_id', Kelas::query()->withoutGlobalScopes()->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))->pluck('id'))
            ->when($wali !== null, fn ($q) => $q->where('kelas_id', '!=', $wali->id))
            ->orderBy('id')->first()
            ?? throw new RuntimeException('DemoAkademikSeeder: ustadz demo belum mengampu mapel.');

        $soal = $this->bankSoal($mkUstadz, $ustadz['actor']);
        $this->cbtSelesai($mkUstadz, $soal, $ustadz['actor']);
        $this->cbtBerlangsung($mkUstadz, $soal, $ustadz['actor']);
        $this->tugas($mkUstadz, $ustadz['actor']);

        $this->command?->info(sprintf('Data akademik demo dibuat dalam %.1f detik.', microtime(true) - $mulai));
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(string $action, array $input, ?Actor $actor = null): ActionResult
    {
        $hasil = $this->runner->run(app($action), $actor ?? Actor::system(), $input);

        if (! $hasil->isOk()) {
            throw new RuntimeException("DemoAkademikSeeder: {$action} gagal — {$hasil->message}");
        }

        return $hasil;
    }

    /** @param  Collection<int, Unit>|\Illuminate\Database\Eloquent\Collection<int, Unit>  $units */
    private function pengaturanRapor(iterable $units): void
    {
        $predikat = PengaturanRapor::PREDIKAT_BAWAAN;

        foreach ($units as $unit) {
            $tmi = $unit->kode === 'TMI';
            $this->jalankan(AturPengaturanRapor::class, [
                'unit_id' => $unit->id,
                'template' => $tmi ? 'diniyah' : 'nasional',
                'bahasa' => $tmi ? 'arab' : 'indonesia',
                'predikat' => $predikat,
                'judul' => $tmi ? 'Rapor Hasil Belajar KMI' : 'Laporan Hasil Belajar',
                'judul_arab' => $tmi ? 'كشف الدرجات' : null,
                'jabatan_kepala' => $tmi ? 'Direktur KMI' : 'Kepala Sekolah',
                'angka_arab' => $tmi,
                'tampilkan_peringkat' => true,
            ]);
        }
    }

    private function kelasPerwalian(): ?Kelas
    {
        $pegawai = Pegawai::query()->withoutGlobalScopes()->whereHas('user', fn ($q) => $q->where('email', 'wali-kelas@nuqth.test'))->first();

        return $pegawai === null ? null : Kelas::query()->withoutGlobalScopes()->where('wali_kelas_id', $pegawai->id)
            ->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))->orderBy('id')->first();
    }

    /**
     * Dua kelas pertama per unit + kelas perwalian demo.
     *
     * @param  iterable<Unit>  $units
     * @return list<Kelas>
     */
    private function kelasDinilai(iterable $units, ?Kelas $wali): array
    {
        $hasil = [];

        foreach ($units as $unit) {
            foreach (Kelas::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))->orderBy('tingkat')->orderBy('nama')->limit(2)->get() as $k) {
                $hasil[$k->id] = $k;
            }
        }

        if ($wali !== null) {
            $hasil[$wali->id] = $wali;
        }

        return array_values($hasil);
    }

    /** Nilai deterministik 50–99: kemampuan santri + variasi per komponen & mapel. */
    public static function angka(int $santriId, int $komponenId, int $mkId): int
    {
        $dasar = 52 + (($santriId * 37) % 30);

        return min(99, $dasar + (($komponenId * 13 + $mkId * 7 + $santriId) % 18));
    }

    private function isiNilai(MapelKelas $mk): void
    {
        $lembar = app(LembarNilai::class)->untuk($mk, Semester::Ganjil);
        $entri = [];

        foreach ($lembar['baris'] as $b) {
            foreach ($lembar['komponen'] as $k) {
                $entri[] = ['santri_id' => $b['santri_id'], 'komponen_nilai_id' => $k['id'], 'angka' => self::angka($b['santri_id'], $k['id'], $mk->id)];
            }
        }

        if ($entri !== []) {
            $this->jalankan(SimpanNilai::class, ['mapel_kelas_id' => $mk->id, 'semester' => Semester::Ganjil->value, 'entri' => $entri]);
        }
    }

    private function alurRapor(Kelas $kelas): void
    {
        $semester = Semester::Ganjil->value;
        $mkDaftar = MapelKelas::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->orderBy('id')->get();

        foreach ($mkDaftar as $mk) {
            $this->jalankan(FinalkanNilai::class, ['mapel_kelas_id' => $mk->id, 'semester' => $semester]);
        }

        // Remedial untuk maksimal 3 santri yang belum tuntas pada mapel pertama.
        $pertama = $mkDaftar->first();

        if ($pertama !== null) {
            $belum = collect(app(LembarNilai::class)->untuk($pertama, Semester::Ganjil)['baris'])->where('tuntas', false)->take(3);

            foreach ($belum as $b) {
                $this->jalankan(CatatRemedial::class, [
                    'mapel_kelas_id' => $pertama->id, 'semester' => $semester, 'santri_id' => $b['santri_id'],
                    'nilai_remedial' => 78, 'tanggal' => now()->subDays(3)->toDateString(), 'catatan' => 'Remedial tertulis (demo)',
                ]);
            }
        }

        $sikap = ['sangat_baik', 'baik', 'baik', 'cukup'];
        $catatan = [
            'Pertahankan semangat belajar dan hafalan.',
            'Tingkatkan kedisiplinan muraja\'ah setiap malam.',
            'Aktif di kelas; perbanyak latihan muhadatsah.',
            'Perlu pendampingan pada pelajaran nahwu.',
        ];

        foreach (app(LembarNilai::class)->santri($kelas->id) as $i => $s) {
            $this->jalankan(SimpanCatatanRapor::class, [
                'kelas_id' => $kelas->id, 'semester' => $semester, 'santri_id' => $s['id'],
                'predikat_sikap' => $sikap[$i % 4], 'sikap' => 'Santun, menjaga adab kepada asatidz dan teman.', 'catatan_wali_kelas' => $catatan[$i % 4],
            ]);
        }

        $this->jalankan(FinalkanRapor::class, ['kelas_id' => $kelas->id, 'semester' => $semester]);
        $this->jalankan(TerbitkanRapor::class, ['kelas_id' => $kelas->id, 'semester' => $semester]);

        $santri = app(LembarNilai::class)->santri($kelas->id)[0] ?? null;

        if ($santri !== null) {
            $this->jalankan(TerbitkanSkl::class, ['santri_id' => $santri['id'], 'tanggal_lulus' => now()->toDateString()]);
        }
    }

    /** @return array{pegawai: Pegawai, actor: Actor} */
    private function ustadzDemo(): array
    {
        $user = User::query()->where('email', 'ustadz@nuqth.test')->first();
        $pegawai = $user === null ? null : Pegawai::query()->withoutGlobalScopes()->where('user_id', $user->id)->first();

        if ($user !== null && $pegawai !== null && MapelKelas::query()->withoutGlobalScopes()->where('pegawai_id', $pegawai->id)->exists()) {
            return ['pegawai' => $pegawai, 'actor' => Actor::fromUser($user, Channel::System)];
        }

        // Cadangan: pengampu pertama yang punya akun.
        $pegawai = Pegawai::query()->withoutGlobalScopes()->whereNotNull('user_id')
            ->whereIn('id', MapelKelas::query()->withoutGlobalScopes()->select('pegawai_id'))->orderBy('id')->firstOrFail();

        return ['pegawai' => $pegawai, 'actor' => Actor::fromUser(User::query()->findOrFail($pegawai->user_id), Channel::System)];
    }

    /** @return list<Soal> */
    private function bankSoal(MapelKelas $mk, Actor $actor): array
    {
        $daftar = [
            ['jenis' => 'pg', 'kesulitan' => 'mudah', 'bab' => 'Thaharah', 'pertanyaan' => 'Hukum berwudhu sebelum shalat fardhu adalah …', 'opsi' => [
                ['teks' => 'Wajib', 'is_benar' => true], ['teks' => 'Sunnah'], ['teks' => 'Makruh'], ['teks' => 'Mubah'],
            ]],
            ['jenis' => 'pg', 'kesulitan' => 'sedang', 'bab' => 'Mufradat', 'bahasa' => 'arab', 'pertanyaan' => 'ما معنى كلمة "المَدْرَسَة"؟', 'opsi' => [
                ['teks' => 'Sekolah', 'is_benar' => true], ['teks' => 'Masjid'], ['teks' => 'Rumah'], ['teks' => 'Pasar'],
            ]],
            ['jenis' => 'pg', 'kesulitan' => 'sedang', 'bab' => 'Nahwu', 'bahasa' => 'arab', 'pertanyaan' => 'أيّ الكلمات التالية فعل ماضٍ؟', 'opsi' => [
                ['teks' => 'كَتَبَ', 'is_benar' => true], ['teks' => 'كِتَابٌ'], ['teks' => 'مَكْتَبٌ'], ['teks' => 'كَاتِبٌ'],
            ]],
            ['jenis' => 'pg', 'kesulitan' => 'sulit', 'bab' => 'Faraidh', 'pertanyaan' => 'Bagian istri bila suami wafat dan meninggalkan anak adalah $\\frac{1}{8}$. Jika harta $8x$, bagian istri …', 'opsi' => [
                ['teks' => '$x$', 'is_benar' => true], ['teks' => '$2x$'], ['teks' => '$\\frac{x}{2}$'], ['teks' => '$4x$'],
            ]],
            ['jenis' => 'pg_kompleks', 'kesulitan' => 'sedang', 'bab' => 'Thaharah', 'pertanyaan' => 'Pilih semua yang termasuk rukun wudhu.', 'opsi' => [
                ['teks' => 'Niat', 'is_benar' => true], ['teks' => 'Membasuh muka', 'is_benar' => true], ['teks' => 'Berkumur'], ['teks' => 'Membaca basmalah'],
            ]],
            ['jenis' => 'isian', 'kesulitan' => 'mudah', 'bab' => 'Mufradat', 'pertanyaan' => 'Terjemahkan: كِتَابٌ', 'kunci' => ['buku', 'kitab']],
            ['jenis' => 'menjodohkan', 'kesulitan' => 'mudah', 'bab' => 'Shalat', 'pertanyaan' => 'Jodohkan shalat dengan jumlah rakaatnya.', 'opsi' => [
                ['teks' => 'Subuh', 'pasangan' => '2 rakaat'], ['teks' => 'Maghrib', 'pasangan' => '3 rakaat'], ['teks' => 'Isya', 'pasangan' => '4 rakaat'],
            ]],
            ['jenis' => 'esai', 'kesulitan' => 'sedang', 'bab' => 'Akhlak', 'pertanyaan' => 'Jelaskan dua hikmah menuntut ilmu menurut hadits: «طَلَبُ الْعِلْمِ فَرِيضَةٌ عَلَى كُلِّ مُسْلِمٍ».'],
        ];

        $hasil = [];

        foreach ($daftar as $d) {
            $id = $this->jalankan(BuatSoal::class, ['mapel_id' => $mk->mapel_id, ...$d], $actor)->data['id'];
            $hasil[] = Soal::query()->withoutGlobalScopes()->with('opsi')->findOrFail($id);
        }

        return $hasil;
    }

    /** @param  list<Soal>  $soal */
    private function cbtSelesai(MapelKelas $mk, array $soal, Actor $actor): void
    {
        $id = $this->jalankan(BuatUjian::class, [
            'mapel_id' => $mk->mapel_id, 'judul' => self::JUDUL_CBT, 'jenis' => 'uh', 'mode' => 'cbt', 'durasi_menit' => 60,
            'mulai' => now()->subHours(3)->toDateTimeString(), 'selesai' => now()->addHours(2)->toDateTimeString(),
            'acak_soal' => true, 'acak_opsi' => true, 'tampilkan_nilai' => true,
            'kelas_ids' => [$mk->kelas_id],
            'soal' => array_map(fn (Soal $s): array => ['soal_id' => $s->id, 'bobot' => $s->jenis === JenisSoal::Esai ? 4 : 2], $soal),
        ], $actor)->data['id'];
        $this->jalankan(TerbitkanUjian::class, ['ujian_id' => $id], $actor);
        $ujian = Ujian::query()->withoutGlobalScopes()->findOrFail($id);

        $peserta = UjianPeserta::query()->where('ujian_id', $id)->with(['santri' => fn ($q) => $q->withoutGlobalScopes()])->orderBy('id')->get();

        foreach ($peserta as $n => $p) {
            // Empat peserta terakhir tidak hadir (status "belum masuk" untuk demo pengawasan).
            if ($n >= $peserta->count() - 4) {
                continue;
            }

            $sesi = 'demo-'.$p->id;
            $pid = $this->jalankan(MasukCbt::class, ['nis' => $p->santri->nis, 'kode_akses' => $p->kode_akses, 'token' => $ujian->token, 'sesi_id' => $sesi], Actor::pesertaUjian($p->id))->data['peserta_id'];
            $aktor = Actor::pesertaUjian($pid);
            $kemampuan = ($p->santri_id * 37) % 100;

            foreach ($soal as $i => $s) {
                $benar = ($kemampuan + $i * 23) % 100 < 45 + intdiv($kemampuan, 2);
                $this->jalankan(SimpanJawaban::class, ['peserta_id' => $pid, 'sesi_id' => $sesi, 'soal_id' => $s->id, 'jawaban' => self::jawaban($s, $benar, $p->santri_id + $i), 'ragu' => ! $benar && $i % 3 === 0], $aktor);
            }

            if ($n % 5 === 0) {
                $this->runner->run(app(CatatKejadianCbt::class), $aktor, ['peserta_id' => $pid, 'sesi_id' => $sesi, 'jenis' => 'pindah_tab', 'detik' => 8 + $n]);
            }

            $this->jalankan(SelesaikanUjian::class, ['peserta_id' => $pid, 'sesi_id' => $sesi], $aktor);
        }

        // Koreksi uraian kecuali tiga terakhir (antrean koreksi demo).
        $esai = collect($soal)->firstWhere('jenis', JenisSoal::Esai);

        if ($esai !== null) {
            $jawaban = Jawaban::query()->where('soal_id', $esai->id)->whereIn('ujian_peserta_id', $peserta->pluck('id'))->orderBy('id')->get();

            foreach ($jawaban->slice(0, max(0, $jawaban->count() - 3)) as $j) {
                $this->jalankan(KoreksiJawaban::class, ['jawaban_id' => $j->id, 'skor' => 1 + ($j->ujian_peserta_id % 4), 'umpan_balik' => 'Sudah baik, tambahkan dalil.'], $actor);
            }
        }

        $this->jalankan(TutupUjian::class, ['ujian_id' => $id], $actor);
        $this->jalankan(AnalisisButirSoal::class, ['ujian_id' => $id], $actor);
    }

    private static function jawaban(Soal $s, bool $benar, int $acak): mixed
    {
        $opsi = $s->opsi->sortBy('urutan')->values();

        return match ($s->jenis) {
            JenisSoal::Pg => $benar ? $opsi->firstWhere('is_benar', true)?->id : $opsi->where('is_benar', false)->values()->get($acak % max(1, $opsi->where('is_benar', false)->count()))?->id,
            JenisSoal::PgKompleks => $benar ? $opsi->where('is_benar', true)->pluck('id')->values()->all() : [$opsi->first()?->id],
            JenisSoal::Isian => $benar ? 'Buku' : 'meja',
            JenisSoal::Bs => null, // hanya di bank CBT
            JenisSoal::Esai => $benar ? 'Ilmu mengangkat derajat dan menjadi jalan menuju surga.' : 'Supaya pintar.',
            JenisSoal::Menjodohkan => $opsi->mapWithKeys(fn ($o, $k): array => [$o->id => $benar || $k === 0 ? $o->id : $opsi->get(($k + 1) % $opsi->count())?->id])->all(),
        };
    }

    /** @param  list<Soal>  $soal */
    private function cbtBerlangsung(MapelKelas $mk, array $soal, Actor $actor): void
    {
        // Sengaja terbuka 7 hari sejak seed agar layar CBT santri bisa langsung dicoba (kartu ujian berisi kode akses).
        $mulai = now()->subHour()->startOfHour();
        $id = $this->jalankan(BuatUjian::class, [
            'mapel_id' => $mk->mapel_id, 'judul' => 'Penilaian Tengah Semester (demo, sedang berlangsung)', 'jenis' => 'pts', 'mode' => 'cbt', 'durasi_menit' => 90,
            'mulai' => $mulai->toDateTimeString(), 'selesai' => $mulai->copy()->addDays(7)->toDateTimeString(),
            'kelas_ids' => [$mk->kelas_id],
            'soal' => array_map(fn (Soal $s): array => ['soal_id' => $s->id, 'bobot' => 2], array_slice($soal, 0, 6)),
        ], $actor)->data['id'];
        $this->jalankan(TerbitkanUjian::class, ['ujian_id' => $id], $actor);
    }

    private function tugas(MapelKelas $mk, Actor $actor): void
    {
        $santri = app(LembarNilai::class)->santri($mk->kelas_id);

        $lewat = $this->jalankan(BuatTugas::class, [
            'mapel_kelas_id' => $mk->id, 'judul' => 'Menulis 10 mufradat baru (demo)', 'tenggat' => now()->subDays(2)->setTime(21, 0)->toDateTimeString(),
            'instruksi' => "Tulis 10 kosakata baru beserta artinya.\nمثال: قَلَمٌ = pena",
        ], $actor)->data['id'];

        $entri = [];

        foreach (array_slice($santri, 0, 24) as $i => $s) {
            $entri[] = [
                'santri_id' => $s['id'],
                'dikumpulkan_pada' => now()->subDays($i % 6 === 0 ? 1 : 3)->setTime(19, 30)->toDateTimeString(),
                'nilai' => 70 + (($s['id'] * 11) % 30),
                'umpan_balik' => $i % 4 === 0 ? 'Rapi, harakat lengkap.' : null,
            ];
        }

        if ($entri !== []) {
            $this->jalankan(NilaiTugas::class, ['tugas_id' => $lewat, 'entri' => $entri], $actor);
        }

        $this->jalankan(BuatTugas::class, [
            'mapel_kelas_id' => $mk->id, 'judul' => 'Ringkasan bab thaharah (demo)', 'tenggat' => now()->addDays(3)->setTime(21, 0)->toDateTimeString(),
            'instruksi' => 'Buat ringkasan satu halaman tentang syarat dan rukun wudhu.',
        ], $actor);
    }
}
