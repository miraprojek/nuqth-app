<?php

namespace Database\Seeders;

use App\Actions\Cbt\BagiSesi;
use App\Actions\Cbt\CatatPelanggaran;
use App\Actions\Cbt\HitungAnalisisButir;
use App\Actions\Cbt\KoreksiEsai;
use App\Actions\Cbt\KumpulkanUjian;
use App\Actions\Cbt\MulaiUjian;
use App\Actions\Cbt\SimpanBank;
use App\Actions\Cbt\SimpanJadwal;
use App\Actions\Cbt\SimpanSoalBank;
use App\Actions\Cbt\SinkronUjian;
use App\Actions\Cbt\TugaskanPengawas;
use App\Actions\Cbt\UbahStatusJadwal;
use App\Actions\Ujian\AturRuangEvent;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\SimpanEvent;
use App\Actions\Ujian\TempatkanPeserta;
use App\Actions\Ujian\UbahKelayakanPeserta;
use App\Actions\Ujian\UbahStatusEvent;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\JenisSoal;
use App\Enums\StatusKelayakan;
use App\Models\Jawaban;
use App\Models\Kelas;
use App\Models\KomponenNilai;
use App\Models\Mapel;
use App\Models\Pegawai;
use App\Models\Ruang;
use App\Models\Santri;
use App\Models\Soal;
use App\Models\Ujian;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianPeserta;
use App\Models\Unit;
use App\Models\User;
use App\Support\Cbt\JendelaSesi;
use App\Support\Cbt\KataKunci;
use App\Support\Cbt\TokenCbt;
use App\Support\Cbt\UrutanBeku;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data demo event ujian & CBT (Tahap 12C-1): satu event PAS berlangsung dengan kartu QR, dua bank soal lima tipe
 * (teks Arab), ujian Nahwu kemarin yang sudah selesai (sebagian esai menunggu koreksi, analisis butir terhitung), dan
 * ujian Fikih yang sedang berjalan dalam dua sesi. Waktu relatif terhadap saat seeder dijalankan. Lewat Action; idempoten.
 */
class DemoCbtSeeder extends Seeder
{
    private const EVENT = 'PAS Kepesantrenan Ganjil 2026/2027';

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;

        if (UjianEvent::query()->withoutGlobalScopes()->where('nama', self::EVENT)->exists()) {
            $this->command?->info('Data demo CBT sudah ada, dilewati.');

            return;
        }

        $mulai = microtime(true);
        DB::transaction(fn () => $this->isi());
        $this->command?->info(sprintf('Data demo CBT siap dalam %.1f detik.', microtime(true) - $mulai));
    }

    private function isi(): void
    {
        $tmi = Unit::query()->where('kode', 'TMI')->firstOrFail();
        $kelas = Kelas::query()->withoutGlobalScopes()->where('unit_id', $tmi->id)->whereIn('nama', ['1A', '1 Int A', '4 TMI A'])->get()->keyBy('nama');
        $ustadz = User::query()->where('email', 'ustadz@nuqth.test')->firstOrFail();
        $guru = Actor::fromUser($ustadz, Channel::System);
        $mapel = Mapel::query()->withoutGlobalScopes()->where('unit_id', $tmi->id)->whereNull('deleted_at')->whereIn('kode', ['NHW', 'FIQ'])->pluck('id', 'kode');
        $kini = CarbonImmutable::now()->startOfMinute();

        $eventId = $this->event($tmi, $kelas->modelKeys(), $kelas['1A'], $kini);

        // Kemarin: Nahwu 4 TMI A dua sesi, diampu akun demo ustadz@ sehingga koreksinya bisa dicoba dari akun itu.
        $kemarin = $kini->subDay()->setTime(8, 0);
        $nahwu = $this->padaWaktu($kemarin->subHour(), fn (): Ujian => $this->jadwal($guru, $eventId, $this->bank($guru, $mapel['NHW'], 'Nahwu Kelas 4 (PAS Ganjil)', 4, self::soalNahwu()), 'PAS Nahwu Kelas 4', [$kelas['4 TMI A']->id],
            [$kemarin, $kemarin->addMinutes(75)], [
                'komponen_nilai_id' => KomponenNilai::query()->withoutGlobalScopes()->where('unit_id', $tmi->id)->where('kode', 'pas')->value('id'), 'izinkan_cetak' => true,
            ]));
        $this->kerjakanSemua($nahwu);
        $this->koreksiSebagian($nahwu, $guru);
        $this->jalankan(HitungAnalisisButir::class, ['ujian_id' => $nahwu->id], $guru);

        // Hari ini: Fikih 1A & 1 Int A, sesi 1 baru dibuka dan sesi 2 menyusul tiga jam kemudian.
        $fikih = $this->padaWaktu($kini->subMinutes(5), fn (): Ujian => $this->jadwal(Actor::system(), $eventId, $this->bank(Actor::system(), $mapel['FIQ'], 'Fikih Kelas 1 (PAS Ganjil)', 1, self::soalFikih()), 'PAS Fikih Kelas 1', [$kelas['1A']->id, $kelas['1 Int A']->id],
            [$kini, $kini->addHours(3)], ['batas_telat_menit' => 120, 'tampilkan_nilai' => true]));
        $this->jalankan(TugaskanPengawas::class, ['ujian_id' => $fikih->id, 'pengawas' => [
            ['pegawai_id' => (int) Pegawai::query()->withoutGlobalScopes()->where('user_id', $ustadz->id)->value('id'), 'ruang_id' => null],
        ]]);
        $this->sedangMengerjakan($fikih);
    }

    /** @param  list<int>  $kelasIds */
    private function event(Unit $unit, array $kelasIds, Kelas $contohDari, CarbonImmutable $kini): int
    {
        $id = $this->jalankan(SimpanEvent::class, [
            'unit_id' => $unit->id, 'tahun_ajaran_id' => $contohDari->tahun_ajaran_id, 'semester' => 1, 'jenis_ujian' => 'PAS', 'nama' => self::EVENT, 'moda_utama' => 'campuran', 'jalur' => 'pondok_tmi',
            'termasuk_minggu' => true, 'tanggal_mulai' => $kini->subDays(2)->toDateString(), 'tanggal_selesai' => $kini->addDays(7)->toDateString(), 'kelas_ids' => $kelasIds,
        ])->data['id'];

        $ruang = Ruang::query()->withoutGlobalScopes()->whereIn('nama', ['Ruang TMI 1A', 'Ruang TMI 1B'])->orderBy('nama')->pluck('id');
        $this->jalankan(AturRuangEvent::class, ['ujian_event_id' => $id, 'ruang' => $ruang->map(fn (int $r): array => ['ruang_id' => $r, 'baris' => 6, 'kolom' => 5])->all()]);
        $this->jalankan(DaftarkanPesertaEvent::class, ['ujian_event_id' => $id]);
        $this->jalankan(TempatkanPeserta::class, ['ujian_event_id' => $id]);
        $this->jalankan(UbahStatusEvent::class, ['ujian_event_id' => $id, 'status' => 'persiapan']);
        $this->jalankan(UbahStatusEvent::class, ['ujian_event_id' => $id, 'status' => 'berlangsung']);

        // Akun demo santri@ sengaja tidak dipilih supaya bisa langsung mencoba ujian.
        $contoh = UjianEventPeserta::query()->where('ujian_event_id', $id)->where('kelas_id', $contohDari->id)->whereHas('santri', fn ($q) => $q->whereNull('user_id'))->orderByDesc('id')->limit(2)->pluck('id')->all();
        $this->jalankan(UbahKelayakanPeserta::class, ['peserta_ids' => [$contoh[0]], 'status_kelayakan' => StatusKelayakan::Ditangguhkan->value, 'alasan' => 'Kartu izin pulang belum dikembalikan.']);
        $this->jalankan(UbahKelayakanPeserta::class, ['peserta_ids' => [$contoh[1]], 'status_kelayakan' => StatusKelayakan::Dispensasi->value, 'alasan' => 'Dispensasi pengasuhan sampai akhir pekan.']);

        return $id;
    }

    /** @param  list<array{0: string, 1: string, 2: array<mixed>|null, 3: mixed, 4?: float|int, 5?: string}>  $soal */
    private function bank(Actor $actor, int $mapelId, string $nama, int $tingkat, array $soal): int
    {
        $id = $this->jalankan(SimpanBank::class, ['mapel_id' => $mapelId, 'nama' => $nama, 'tingkat' => $tingkat], $actor)->data['id'];

        foreach ($soal as $s) {
            $this->jalankan(SimpanSoalBank::class, ['bank_soal_id' => $id, 'jenis' => $s[0], 'pertanyaan' => $s[1], 'opsi_json' => $s[2], 'kunci_json' => $s[3], 'bobot' => $s[4] ?? 1, 'level_kognitif' => $s[5] ?? 'C2'], $actor);
        }

        return $id;
    }

    /**
     * @param  list<int>  $kelasIds
     * @param  list<CarbonImmutable>  $sesi
     * @param  array<string, mixed>  $ubah
     */
    private function jadwal(Actor $actor, int $eventId, int $bankId, string $judul, array $kelasIds, array $sesi, array $ubah): Ujian
    {
        $id = $this->jalankan(SimpanJadwal::class, [
            'ujian_event_id' => $eventId, 'bank_soal_id' => $bankId, 'judul' => $judul, 'kelas_ids' => $kelasIds, 'sesi' => array_map(fn (CarbonImmutable $s): string => $s->format('Y-m-d H:i'), $sesi),
            'durasi_menit' => 60, 'batas_telat_menit' => 15, 'acak_soal' => true, 'acak_opsi' => true, 'pakai_token' => true, ...$ubah,
        ], $actor)->data['id'];
        $this->jalankan(UbahStatusJadwal::class, ['ujian_id' => $id, 'status' => 'aktif'], $actor);

        return Ujian::query()->withoutGlobalScopes()->findOrFail($id);
    }

    /** Setiap peserta mulai di sesinya dan mengumpulkan; kemampuan bertingkat agar analisis butir bermakna. */
    private function kerjakanSemua(Ujian $ujian): void
    {
        $esai = [
            "Fa'il adalah pelaku pekerjaan dan hukumnya marfu', contohnya كَتَبَ الطَّالِبُ. Naibul fa'il menggantikan pelaku pada fi'il majhul, contohnya كُتِبَ الدَّرْسُ.",
            "Fa'il itu pelaku. Naibul fa'il dipakai saat kalimatnya pasif karena pelakunya tidak disebut.",
            "Keduanya marfu', tetapi saya lupa contohnya.",
            'Perbedaannya pada letak kata di dalam kalimat.',
        ];
        $rafa = ['الضَّمَّةُ وَالْوَاوُ وَالْأَلِفُ وَالنُّونُ', 'الضمة، والواو، والألف', 'الضَّمَّةُ', ''];

        foreach (UjianPeserta::query()->where('ujian_id', $ujian->id)->orderBy('id')->get() as $i => $p) {
            $jendela = JendelaSesi::ke($ujian, $p->sesi_ke) ?? throw new RuntimeException('DemoCbtSeeder: peserta tanpa sesi.');
            $mulai = CarbonImmutable::parse($jendela['mulai'])->addMinutes($i % 8);
            $kunci = $this->padaWaktu($mulai, fn (): string => $this->mulai($ujian, $p));
            $jawaban = $this->jawaban($p, 95 - $i * 8, [$esai[$i % 4], $rafa[$i % 4]]);

            // Satu peserta melewati batas pelanggaran sehingga jawabannya dikumpulkan paksa.
            if ($i === 8) {
                for ($n = 1; $n <= $ujian->max_pelanggaran + 1; $n++) {
                    $this->padaWaktu($mulai->addMinutes(10 + $n * 2), fn () => $this->peserta(CatatPelanggaran::class, $p, ['resume_key' => $kunci, 'jenis' => 'tab', 'pelanggaran' => $n, 'jawaban_peserta' => $jawaban]));
                }

                continue;
            }

            $this->padaWaktu($mulai->addMinutes(35 + $i), fn () => $this->peserta(KumpulkanUjian::class, $p, ['resume_key' => $kunci, 'jawaban_peserta' => $jawaban]));
        }
    }

    /** Empat peserta selesai dikoreksi; sisanya menunggu supaya alur koreksi & saran skor bisa dicoba. */
    private function koreksiSebagian(Ujian $ujian, Actor $guru): void
    {
        $ids = UjianPeserta::query()->where('ujian_id', $ujian->id)->orderBy('id')->limit(4)->pluck('id');

        foreach (Jawaban::query()->whereIn('ujian_peserta_id', $ids)->whereNull('skor')->get() as $j) {
            $this->jalankan(KoreksiEsai::class, ['jawaban_id' => $j->id, 'skor' => (float) ($j->skor_saran ?? 0), 'umpan_balik' => 'Tambahkan contoh kalimatnya.'], $guru);
        }
    }

    private function sedangMengerjakan(Ujian $ujian): void
    {
        $santriDemo = Santri::query()->withoutGlobalScopes()->whereHas('user', fn ($q) => $q->where('email', 'santri@nuqth.test'))->value('id');
        $demo = UjianPeserta::query()->where('ujian_id', $ujian->id)->where('santri_id', $santriDemo)->value('id');

        if ($demo !== null) {
            $this->jalankan(BagiSesi::class, ['ujian_id' => $ujian->id, 'peserta_ids' => [$demo], 'sesi_ke' => 1]);
        }

        $aktif = UjianPeserta::query()->where('ujian_id', $ujian->id)->where('sesi_ke', 1)->where('id', '!=', $demo)
            ->whereHas('pesertaEvent', fn ($q) => $q->where('status_kelayakan', StatusKelayakan::Layak->value))->orderBy('id')->limit(6)->get();

        foreach ($aktif as $i => $p) {
            $kunci = $this->mulai($ujian, $p);
            $this->peserta(SinkronUjian::class, $p, ['resume_key' => $kunci, 'jawaban_peserta' => array_slice($this->jawaban($p, 80, ['Niat karena Allah, lalu membasuh muka.']), 0, 2 + $i, true)]);

            if ($i < 2) {
                $this->peserta(CatatPelanggaran::class, $p, ['resume_key' => $kunci, 'jenis' => 'tab', 'pelanggaran' => $i + 1]);
            }
        }
    }

    private function mulai(Ujian $ujian, UjianPeserta $p): string
    {
        return $this->peserta(MulaiUjian::class, $p, ['token' => TokenCbt::kini($ujian)['token'] ?? null])->data['resume_key'];
    }

    /**
     * Jawaban tiruan dalam kode tampil. $mampu 0–100: soal ke-n dijawab benar bila kemampuan melampaui tingkat sukarnya.
     *
     * @param  list<string>  $esai  satu jawaban per soal esai, urut nomor
     * @return array<int, mixed>
     */
    private function jawaban(UjianPeserta $p, int $mampu, array $esai): array
    {
        $soal = Soal::query()->withoutGlobalScopes()->whereIn('id', array_column($p->refresh()->urutan_soal_json ?? [], 'id'))->orderBy('nomor')->get()->keyBy('id');
        $sukar = array_flip($soal->keys()->all());
        // Urutan tampil diacak, jadi jawaban esai dipasangkan menurut nomor soal.
        $jawabEsai = array_combine($soal->where('jenis', JenisSoal::Esai)->keys()->all(), $esai);
        $hasil = [];

        foreach ($p->urutan_soal_json ?? [] as $butir) {
            $s = $soal[$butir['id']] ?? throw new RuntimeException('DemoCbtSeeder: soal tidak ditemukan.');
            $benar = $mampu >= 25 + ($sukar[$s->id] * 13) % 70;
            $kunci = $s->kunci_json;
            $isi = match ($s->jenis) {
                JenisSoal::Pg => $benar ? $kunci : (string) collect((array) $s->opsi_json)->pluck('k')->reject(fn (string $k): bool => $k === $kunci)->values()->get($p->id % 3),
                JenisSoal::PgKompleks => $benar ? $kunci : [((array) $kunci)[0], 'D'],
                JenisSoal::Bs => array_map(fn (string $v): string => $benar || $p->id % 2 === 0 ? $v : 'B', (array) $kunci),
                JenisSoal::Menjodohkan => $benar ? $kunci : array_combine(array_keys((array) $kunci), array_reverse(array_values((array) $kunci))),
                default => null,
            };
            $hasil[$s->id] = $s->jenis === JenisSoal::Esai ? $jawabEsai[$s->id] : UrutanBeku::keBrowser($butir, $isi);
        }

        return $hasil;
    }

    /** @return list<array{0: string, 1: string, 2: array<mixed>|null, 3: mixed, 4?: float|int, 5?: string}> */
    private static function soalNahwu(): array
    {
        return [
            ['pg', '<p>Kedudukan kata <strong>الطَّالِبُ</strong> pada kalimat berikut adalah …</p><p>ذَهَبَ الطَّالِبُ إِلَى الْمَدْرَسَةِ</p>', self::opsi('فَاعِلٌ', 'مَفْعُولٌ بِهِ', 'مُبْتَدَأٌ', 'خَبَرٌ'), 'A', 2, 'C3'],
            ['pg', '<p>مَا جَمْعُ كَلِمَةِ (كِتَابٌ)؟</p>', self::opsi('كَاتِبٌ', 'كُتُبٌ', 'مَكْتَبٌ', 'كِتَابَانِ'), 'B', 2, 'C1'],
            ['pg', "<p>Tanda rafa' pada isim mutsanna adalah …</p>", self::opsi('الضَّمَّةُ', 'الْوَاوُ', 'الْأَلِفُ', 'الْفَتْحَةُ'), 'C', 2, 'C2'],
            ['pg_kompleks', '<p>Pilih semua yang termasuk <strong>huruf jar</strong>.</p>', self::opsi('مِنْ', 'إِلَى', 'لَمْ', 'أَنَّ'), ['A', 'B'], 2, 'C2'],
            ['bs', '<p>Tentukan benar atau salah.</p>', [['k' => '1', 't' => "Fa'il hukumnya marfu'."], ['k' => '2', 't' => "Mubtada' hukumnya manshub."], ['k' => '3', 't' => "Maf'ul bih hukumnya manshub."]], ['1' => 'B', '2' => 'S', '3' => 'B'], 3, 'C2'],
            ['menjodohkan', '<p>Jodohkan kata dengan artinya.</p>', ['kiri' => [['k' => '1', 't' => 'قَلَمٌ'], ['k' => '2', 't' => 'بَابٌ'], ['k' => '3', 't' => 'كُرْسِيٌّ']], 'kanan' => [['k' => 'a', 't' => 'pena'], ['k' => 'b', 't' => 'pintu'], ['k' => 'c', 't' => 'kursi'], ['k' => 'd', 't' => 'jendela']]], ['1' => 'a', '2' => 'b', '3' => 'c'], 3, 'C1'],
            ['esai', "<p>Jelaskan perbedaan <strong>fa'il</strong> dan <strong>naibul fa'il</strong> beserta contohnya.</p>", null, ['rubrik' => "<p>Fa'il = pelaku; naibul fa'il = pengganti pelaku pada fi'il majhul. Keduanya marfu'. Nilai penuh bila ada contoh.</p>", 'kata_kunci' => KataKunci::urai('pelaku|فاعل=2; majhul|pasif|مجهول=2; marfu|مرفوع')], 5, 'C4'],
            ['esai', '<p>اُذْكُرْ عَلَامَاتِ الرَّفْعِ</p>', null, ['rubrik' => '<p>الضَّمَّةُ، الْوَاوُ، الْأَلِفُ، النُّونُ</p>', 'kata_kunci' => KataKunci::urai('الضمة|والضمة; الواو|والواو; الألف|والألف; النون|والنون')], 4, 'C1'],
        ];
    }

    /** @return list<array{0: string, 1: string, 2: array<mixed>|null, 3: mixed, 4?: float|int, 5?: string}> */
    private static function soalFikih(): array
    {
        return [
            ['pg', "<p>Rukun wudhu yang pertama menurut mazhab Syafi'i adalah …</p>", self::opsi('membasuh muka', 'niat', 'mengusap kepala', 'tertib'), 'B', 2, 'C1'],
            ['pg', '<p>مَا مَعْنَى كَلِمَةِ (الطَّهَارَةُ)؟</p>', self::opsi('bersuci', 'berpuasa', 'bersedekah', 'berdoa'), 'A', 2, 'C1'],
            ['pg_kompleks', '<p>Pilih semua yang membatalkan wudhu.</p>', self::opsi('tidur nyenyak tidak tetap duduknya', 'keluar angin', 'minum air', 'membaca kitab'), ['A', 'B'], 2, 'C2'],
            ['bs', '<p>Tentukan benar atau salah.</p>', [['k' => '1', 't' => 'Tayamum memakai debu yang suci.'], ['k' => '2', 't' => 'Air teh boleh dipakai berwudhu.']], ['1' => 'B', '2' => 'S'], 2, 'C2'],
            ['menjodohkan', '<p>Jodohkan istilah dengan artinya.</p>', ['kiri' => [['k' => '1', 't' => 'وُضُوءٌ'], ['k' => '2', 't' => 'نَجَاسَةٌ']], 'kanan' => [['k' => 'a', 't' => 'wudhu'], ['k' => 'b', 't' => 'najis'], ['k' => 'c', 't' => 'mandi wajib']]], ['1' => 'a', '2' => 'b'], 2, 'C1'],
            ['esai', '<p>Sebutkan rukun wudhu secara berurutan.</p>', null, ['rubrik' => '<p>Enam rukun: niat, membasuh muka, membasuh tangan sampai siku, mengusap kepala, membasuh kaki, tertib.</p>', 'kata_kunci' => KataKunci::urai('niat; muka|wajah; tangan; kepala; kaki; tertib|berurutan')], 6, 'C2'],
        ];
    }

    /** @return list<array{k: string, t: string}> */
    private static function opsi(string ...$teks): array
    {
        return array_map(fn (string $t, int $i): array => ['k' => chr(65 + $i), 't' => $t], array_values($teks), array_keys(array_values($teks)));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $kerja
     * @return T
     */
    private function padaWaktu(CarbonImmutable $waktu, callable $kerja): mixed
    {
        [$semula, $semulaTetap] = [Carbon::getTestNow(), CarbonImmutable::getTestNow()];

        try {
            Carbon::setTestNow($waktu);
            CarbonImmutable::setTestNow($waktu);

            return $kerja();
        } finally {
            Carbon::setTestNow($semula);
            CarbonImmutable::setTestNow($semulaTetap);
        }
    }

    /** @param  array<string, mixed>  $input */
    private function peserta(string $action, UjianPeserta $p, array $input): ActionResult
    {
        return $this->jalankan($action, ['peserta_id' => $p->id, ...$input], Actor::pesertaUjian($p->id));
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(string $action, array $input, ?Actor $sebagai = null): ActionResult
    {
        $hasil = $this->runner->run(app($action), $sebagai ?? Actor::system(), $input);

        return $hasil->isOk() ? $hasil : throw new RuntimeException("DemoCbtSeeder: {$action} gagal — {$hasil->message}");
    }
}
