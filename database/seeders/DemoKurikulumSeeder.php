<?php

namespace Database\Seeders;

use App\Actions\Absensi\IsiJurnalMengajar;
use App\Actions\Akademik\AturPengampu;
use App\Actions\Akademik\BuatJadwal;
use App\Actions\Akademik\BuatJamPelajaran;
use App\Actions\Akademik\BuatKelas;
use App\Actions\Akademik\BuatRuang;
use App\Actions\Akademik\TempatkanSantri;
use App\Actions\Impor\ImporSantri;
use App\Actions\Kurikulum\AjukanRencanaAjar;
use App\Actions\Kurikulum\PutuskanRencanaAjar;
use App\Actions\Kurikulum\SimpanRencanaAjar;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\JenisRencanaAjar;
use App\Enums\Semester;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\SilabusButir;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Models\User;
use App\Queries\HariEfektif;
use App\Queries\Kurikulum\PetaSilabus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data demo dua rombel & kurikulum (Tahap 12B): rombel pondok 4 TMI A, 1/3/6 Int A dan rombel formal pasangannya
 * (X TKJ 1 dihuni dua program + siswa formal murni), jadwal dua jalur tanpa bentrok, RPP/I'dad berbagai status,
 * dan jurnal ber-butir silabus. Tiga anak akun wali demo juga masuk rombel formal 7C. Lewat Action; idempoten.
 */
class DemoKurikulumSeeder extends Seeder
{
    /** nama => [unit, tingkat, program, jumlah santri baru, urutan wali kelas, rombel formal pasangan] */
    private const ROMBEL = [
        'X TKJ 1' => ['SMK', 10, null, 6, 1, null],
        'XI TKJ 1' => ['SMK', 11, null, 0, 3, null],
        'XII TKJ 1' => ['SMK', 12, null, 0, 5, null],
        '7C' => ['SMP', 7, null, 0, 1, null],
        '4 TMI A' => ['TMI', 4, 'biasa', 10, 3, 'X TKJ 1'],
        '1 Int A' => ['TMI', 1, 'intensif', 8, 5, 'X TKJ 1'],
        '3 Int A' => ['TMI', 3, 'intensif', 6, 7, 'XI TKJ 1'],
        '6 Int A' => ['TMI', 6, 'intensif', 6, 9, 'XII TKJ 1'],
    ];

    private const JAM_MALAM = [['19:30', '20:10'], ['20:10', '20:50']];

    private const NAMA = ['Fikri', 'Nadia', 'Rasyid', 'Hilmi', 'Safira', 'Taufiq', 'Hanif', 'Laila', 'Arkan', 'Zulfa', 'Ghifari', 'Najwa'];

    private const KELUARGA = ['Abdurrahman', 'Basyir', 'Fadhil', 'Munawwar', 'Ridho', 'Shiddiq', 'Wahid'];

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;

        if (Kelas::query()->withoutGlobalScopes()->where('nama', '4 TMI A')->exists()) {
            $this->command?->info('Data demo kurikulum sudah ada, dilewati.');

            return;
        }

        $mulai = microtime(true);
        DB::transaction(fn () => $this->isi());
        $this->command?->info(sprintf('Data demo kurikulum siap dalam %.1f detik.', microtime(true) - $mulai));
    }

    private function isi(): void
    {
        $this->jamMalam();
        $kelas = [];

        foreach (self::ROMBEL as $nama => [$kode, $tingkat, $program, $jumlah, $wali]) {
            $kelas[$nama] = $this->rombel($nama, $kode, $tingkat, $program, $wali);
            $this->santriBaru($kelas[$nama], $kode, $jumlah);
        }

        // Rombel formal pasangan: santri pondok yang sama duduk di dua rombel.
        foreach (self::ROMBEL as $nama => [, , , , , $formal]) {
            if ($formal !== null) {
                $this->jalankan(TempatkanSantri::class, ['kelas_id' => $kelas[$formal]->id, 'santri_ids' => $this->penghuni($kelas[$nama]->id)]);
            }
        }

        $satuA = Kelas::query()->withoutGlobalScopes()->where('nama', '1A')->where('unit_id', Unit::query()->where('kode', 'TMI')->value('id'))->firstOrFail();
        $this->jalankan(TempatkanSantri::class, ['kelas_id' => $kelas['7C']->id, 'santri_ids' => array_slice($this->penghuni($satuA->id), 0, 8)]);

        foreach ($kelas as $nama => $k) {
            $this->jadwal($k, $nama);
        }

        $this->rencanaAjar($kelas);
        $this->jurnal([$kelas['4 TMI A'], $kelas['1 Int A'], $kelas['6 Int A'], $kelas['X TKJ 1']]);
    }

    private function jamMalam(): void
    {
        foreach (self::JAM_MALAM as $i => [$mulai, $selesai]) {
            $this->jalankan(BuatJamPelajaran::class, [
                'unit_id' => (int) Unit::query()->where('kode', 'TMI')->value('id'), 'profil' => 'malam', 'urutan' => $i + 1,
                'mulai' => $mulai, 'selesai' => $selesai, 'is_istirahat' => false,
            ]);
        }
    }

    private function rombel(string $nama, string $kode, int $tingkat, ?string $program, int $wali): Kelas
    {
        $unit = Unit::query()->where('kode', $kode)->firstOrFail();
        $ta = TahunAjaran::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->where('is_aktif', true)->firstOrFail();
        $ruang = $this->jalankan(BuatRuang::class, ['unit_id' => $unit->id, 'kode' => "{$kode}-".str_replace(' ', '', $nama), 'nama' => "Ruang {$nama}", 'kapasitas' => 36])->data['id'];
        $id = $this->jalankan(BuatKelas::class, [
            'unit_id' => $unit->id, 'tahun_ajaran_id' => $ta->id, 'tingkat' => $tingkat, 'nama' => $nama, 'kapasitas' => 36, 'ruang_id' => $ruang,
            'tipe_rombel' => $kode === 'TMI' ? 'pondok_tmi' : 'formal', 'program' => $program, 'profil_jam' => $kode === 'TMI' ? 'sore' : 'pagi',
            'wali_kelas_id' => $this->ustadz($unit->id)[$wali]->id,
        ])->data['id'];

        return Kelas::query()->withoutGlobalScopes()->findOrFail($id);
    }

    private function santriBaru(Kelas $kelas, string $kode, int $jumlah): void
    {
        static $urut = 900;
        $baris = [];

        for ($i = 0; $i < $jumlah; $i++) {
            $n = ++$urut;
            $keluarga = self::KELUARGA[$n % count(self::KELUARGA)];
            $putri = in_array(self::NAMA[$n % count(self::NAMA)], ['Nadia', 'Safira', 'Laila', 'Zulfa', 'Najwa'], true);
            $baris[] = [
                '_baris' => $i + 2,
                'nis' => sprintf('%s26%04d', $kode === 'TMI' ? '1' : '3', $n),
                'nisn' => sprintf('01%08d', $n), 'nik' => sprintf('350209%010d', $n),
                'nama' => self::NAMA[$n % count(self::NAMA)].' '.$keluarga, 'jk' => $putri ? 'P' : 'L',
                'tempat_lahir' => 'Ponorogo', 'tanggal_lahir' => sprintf('2010-%02d-%02d', 1 + $n % 12, 1 + $n % 28),
                'alamat' => 'Jl. Kenanga No. '.($n % 90 + 1), 'kabupaten' => 'Ponorogo', 'provinsi' => 'Jawa Timur', 'tanggal_masuk' => '2026-07-13',
                'kelas' => $kelas->nama, 'nama_ibu' => 'Ibu '.$keluarga, 'hp_ibu' => sprintf('0813%08d', $n), 'pekerjaan_ibu' => 'Wiraswasta',
            ];
        }

        if ($baris !== []) {
            $this->jalankan(ImporSantri::class, ['unit_id' => $kelas->unit_id, 'nama_berkas' => 'demo-santri-'.str_replace(' ', '-', $kelas->nama).'.xlsx', 'baris' => $baris]);
        }
    }

    /**
     * Pondok: 4 jam sore–malam × 6 hari = 24 hishoh. X TKJ 1: 4 jam pagi × 6 hari. Rombel formal lain hanya
     * Rabu–Kamis: santri 1A dan ustadz formal sudah mengajar/belajar pada Sabtu–Selasa pagi. Pengampu = ustadz pertama yang kosong di semua slotnya.
     */
    private function jadwal(Kelas $kelas, string $nama): void
    {
        $pondok = $kelas->tipe_rombel->value === 'pondok_tmi';
        $ringkas = ! $pondok && $nama !== 'X TKJ 1';
        $jam = JamPelajaran::query()->withoutGlobalScopes()->where('unit_id', $kelas->unit_id)->where('is_istirahat', false)
            ->whereIn('profil', $pondok ? ['sore', 'malam'] : ['pagi'])->orderBy('mulai')->limit($ringkas ? 6 : 4)->pluck('id')->all();
        $slot = [];

        foreach ($ringkas ? [3, 4] : [6, 7, 1, 2, 3, 4] as $hari) {
            foreach ($jam as $j) {
                $slot[] = [$hari, (int) $j];
            }
        }

        $mapel = array_slice($this->mapelBersilabus($kelas), 0, count($slot));
        $ustadz = $this->ustadz($kelas->unit_id);
        $sibuk = Jadwal::query()->withoutGlobalScopes()->join('mapel_kelas', 'mapel_kelas.id', '=', 'jadwal.mapel_kelas_id')
            ->whereIn('mapel_kelas.pegawai_id', array_column($ustadz, 'id'))->get(['mapel_kelas.pegawai_id', 'jadwal.hari', 'jadwal.jam_pelajaran_id'])
            ->mapWithKeys(fn (Jadwal $j): array => ["{$j->getAttribute('pegawai_id')}|{$j->hari->value}|{$j->jam_pelajaran_id}" => true])->all();

        foreach ($mapel as $m => $mp) {
            $milik = array_values(array_filter($slot, fn (int $t): bool => $t % count($mapel) === $m, ARRAY_FILTER_USE_KEY));
            // Akun demo ustadz@ (urutan 1 di TMI) mengampu Nahwu & Shorof 4 TMI A; sisanya digilir.
            $awal = $nama === '4 TMI A' && in_array($mp->kode, ['NHW', 'SHF'], true) ? 1 : $m + 2;
            $guru = null;

            for ($i = 0; $i < count($ustadz) && $guru === null; $i++) {
                $calon = $ustadz[($awal + $i) % count($ustadz)];
                $guru = array_filter($milik, fn (array $s): bool => isset($sibuk["{$calon->id}|{$s[0]}|{$s[1]}"])) === [] ? $calon : null;
            }

            if ($guru === null) {
                throw new RuntimeException("DemoKurikulumSeeder: tidak ada ustadz kosong untuk {$mp->nama} di {$nama}.");
            }

            $mk = $this->jalankan(AturPengampu::class, ['kelas_id' => $kelas->id, 'mapel_id' => $mp->id, 'pegawai_id' => $guru->id, 'jam_per_minggu' => count($milik)])->data['id'];

            foreach ($milik as [$hari, $j]) {
                $sibuk["{$guru->id}|{$hari}|{$j}"] = true;
                $this->jalankan(BuatJadwal::class, ['kelas_id' => $kelas->id, 'mapel_kelas_id' => $mk, 'hari' => $hari, 'jam_pelajaran_id' => $j, 'ruang_id' => $kelas->ruang_id]);
            }
        }
    }

    /** @return list<Mapel> mapel serumpun yang punya materi untuk kelas ini (bukan 0 SKS) */
    private function mapelBersilabus(Kelas $kelas): array
    {
        $peta = app(PetaSilabus::class);

        return array_values(Mapel::query()->withoutGlobalScopes()->where('unit_id', $kelas->unit_id)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('bobot_sks')->orWhere('bobot_sks', '>', 0))->orderBy('urutan')->get()
            ->filter(fn (Mapel $m): bool => $kelas->tipe_rombel->menerima($m->rumpun)
                && collect(Semester::cases())->contains(fn (Semester $s): bool => $peta->untukKelas($kelas, $m->id, $s)['butir']->isNotEmpty()))->all());
    }

    /** @param  array<string, Kelas>  $kelas */
    private function rencanaAjar(array $kelas): void
    {
        // Wakil Kurikulum memeriksa ketiga unit; namanya tercetak sebagai penyetuju di PDF.
        $wakil = User::query()->where('email', 'wakil-kurikulum@nuqth.test')->firstOrFail();
        $wakil->units()->syncWithoutDetaching(array_unique(array_column($kelas, 'unit_id')));

        foreach ([
            ['4 TMI A', 'NHW', 'disetujui'], ['4 TMI A', 'SHF', 'draf'], ['1 Int A', 'FIQ', 'dikembalikan'], ['6 Int A', 'BLG', 'disetujui'],
            ['X TKJ 1', 'MTK', 'disetujui'], ['X TKJ 1', 'BIN', 'diajukan'],
        ] as [$nama, $kode, $status]) {
            $mk = MapelKelas::query()->withoutGlobalScopes()->where('kelas_id', $kelas[$nama]->id)
                ->whereIn('mapel_id', Mapel::query()->withoutGlobalScopes()->where('unit_id', $kelas[$nama]->unit_id)->where('kode', $kode)->select('id'))->first();
            $semester = $kelas[$nama]->tahunAjaran()->withoutGlobalScopes()->firstOrFail()->semester_aktif;

            if ($mk === null) {
                continue;
            }

            $butir = app(PetaSilabus::class)->untukKelas($kelas[$nama], $mk->mapel_id, $semester)['butir']->take(2);
            $pertama = $butir->firstOrFail();
            $id = $this->jalankan(SimpanRencanaAjar::class, [
                'mapel_kelas_id' => $mk->id, 'semester' => $semester->value, 'judul' => mb_substr($pertama->materi, 0, 190), 'jumlah_pertemuan' => 2,
                'butir_ids' => $butir->modelKeys(), 'isi' => $nama === 'X TKJ 1' ? $this->isiRpp() : $this->isiIdad(mb_substr($pertama->materi, 0, 190)),
            ])->data['id'];

            if ($status !== 'draf') {
                $this->jalankan(AjukanRencanaAjar::class, ['rencana_ajar_id' => $id]);
            }

            if (in_array($status, ['disetujui', 'dikembalikan'], true)) {
                $this->jalankan(PutuskanRencanaAjar::class, ['rencana_ajar_id' => $id, 'keputusan' => $status, 'catatan' => $status === 'dikembalikan' ? 'Tambahkan contoh soal latihan.' : null], Actor::fromUser($wakil));
            }
        }
    }

    /** @return array<string, string> */
    private function isiIdad(string $materi): array
    {
        $isi = [
            'tujuan_umum' => "أن يفهم الطلاب {$materi} فهما صحيحا.",
            'tujuan_khusus' => 'أن يقدر الطلاب على ذكر القواعد، والإتيان بالأمثلة، وتطبيقها في الجمل المفيدة.',
            'metode' => 'الطريقة الاستقرائية والمناقشة.',
            'media' => 'السبورة والكتاب المقرر.',
            'pendahuluan' => 'السلام، وتنظيم الفصل، وسؤال الطلاب عن المادة السابقة وربطها بالدرس الجديد.',
            'penyajian' => "شرح {$materi} مع كتابة الأمثلة على السبورة، ثم قراءة الطلاب من الكتاب.",
            'asosiasi' => 'ربط الأمثلة بما درسه الطلاب من قبل.',
            'kesimpulan' => 'يستنبط الطلاب القاعدة من الأمثلة بإرشاد المدرس.',
            'latihan' => 'يجيب الطلاب عن الأسئلة ويأتون بثلاثة أمثلة من عندهم.',
        ];

        return array_intersect_key($isi, JenisRencanaAjar::Idad->bagian());
    }

    /** @return array<string, string> */
    private function isiRpp(): array
    {
        return [
            'tujuan' => 'Peserta didik mampu menjelaskan konsep utama materi dan menerapkannya pada masalah sehari-hari.',
            'pemahaman_bermakna' => 'Materi ini membantu mengambil keputusan berdasarkan data dan alasan yang jelas.',
            'pertanyaan_pemantik' => 'Di mana kalian menjumpai masalah seperti ini dalam kehidupan di pondok?',
            'pembuka' => 'Salam, doa, presensi, dan apersepsi (10 menit).',
            'inti' => 'Diskusi kelompok dengan lembar kerja, presentasi hasil, lalu penguatan oleh guru (60 menit).',
            'penutup' => 'Refleksi, kesimpulan, dan tugas mandiri (10 menit).',
            'asesmen' => 'Formatif: pengamatan diskusi dan lembar kerja. Sumatif: kuis lima soal.',
            'media' => 'Buku siswa, lembar kerja, dan proyektor.',
        ];
    }

    /**
     * Jurnal tiga pekan terakhir: butir berurutan per mapel, ketercapaian bervariasi, dua sesi terakhir tiap rombel berfoto.
     *
     * @param  list<Kelas>  $kelas
     */
    private function jurnal(array $kelas): void
    {
        $hariIni = CarbonImmutable::today();
        $berkas = public_path('images/publik/demo/kartu-2.webp');
        $foto = is_file($berkas) ? 'data:image/webp;base64,'.base64_encode((string) file_get_contents($berkas)) : null;
        $lokasi = pengaturan('absensi.geofence', [])[0] ?? null;

        foreach ($kelas as $n => $k) {
            $semester = $k->tahunAjaran()->withoutGlobalScopes()->firstOrFail()->semester_aktif;
            $jadwal = Jadwal::query()->withoutGlobalScopes()->where('kelas_id', $k->id)->with(['mapelKelas', 'jamPelajaran' => fn ($q) => $q->withoutGlobalScopes()])->get()
                ->sortBy(fn (Jadwal $j): string => $j->jamPelajaran->mulai)->groupBy(fn (Jadwal $j): int => $j->hari->value);
            $sesi = [];

            foreach (app(HariEfektif::class)->daftar($hariIni->subDays(21), $hariIni->subDay(), $k->unit_id) as $tgl) {
                foreach ($jadwal->get(CarbonImmutable::parse($tgl)->isoWeekday(), []) as $j) {
                    $sesi[] = [$tgl, $j];
                }
            }

            $ke = [];

            foreach ($sesi as $i => [$tgl, $j]) {
                if (($i + $n) % 11 === 10 && $i < count($sesi) - 2) {
                    continue; // sebagian kecil lupa mengisi jurnal (dua sesi terakhir berfoto selalu terisi)
                }

                $urut = $ke[$j->mapel_kelas_id] = ($ke[$j->mapel_kelas_id] ?? -1) + 1;
                $butir = app(PetaSilabus::class)->untukKelas($k, $j->mapelKelas->mapel_id, $semester)['butir']->values()->get($urut);
                $input = ['jadwal_id' => $j->id, 'tanggal' => $tgl, ...($butir instanceof SilabusButir
                    ? ['butir_ids' => [$butir->id], 'ketercapaian' => match ($i % 9) {
                        3, 6 => 'sebagian', 8 => 'belum', default => 'tuntas'
                    }]
                    : ['materi' => 'Pengulangan materi dan latihan soal'])];

                if ($foto !== null && $i >= count($sesi) - 2) {
                    // Foto distempel jam server, jadi jamnya diputar ke waktu sesi itu.
                    $gps = is_array($lokasi) && ! ($n === 1 && $i === count($sesi) - 1)
                        ? ['latitude' => $lokasi['lat'] + 0.0003 * ($i % 3), 'longitude' => $lokasi['lng'] + 0.0002, 'akurasi' => 8 + $i % 7] : [];
                    $this->padaWaktu("{$tgl} {$j->jamPelajaran->selesai}", fn () => $this->jalankan(IsiJurnalMengajar::class, [...$input, 'foto' => $foto, ...$gps]));

                    continue;
                }

                $this->jalankan(IsiJurnalMengajar::class, $input);
            }
        }
    }

    private function padaWaktu(string $waktu, callable $kerja): void
    {
        [$semula, $semulaTetap] = [Carbon::getTestNow(), CarbonImmutable::getTestNow()];

        try {
            Carbon::setTestNow($waktu);
            CarbonImmutable::setTestNow($waktu);
            $kerja();
        } finally {
            Carbon::setTestNow($semula);
            CarbonImmutable::setTestNow($semulaTetap);
        }
    }

    /** @return list<Pegawai> ustadz demo unit, urut seperti DemoMasterDataSeeder */
    private function ustadz(int $unitId): array
    {
        return array_values(Pegawai::query()->withoutGlobalScopes()->where('unit_id', $unitId)->where('jenis', 'ustadz')->where('niy', 'like', 'NIY-%')->orderBy('niy')->get()->all());
    }

    /** @return list<int> */
    private function penghuni(int $kelasId): array
    {
        return array_values(array_map('intval', Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('kelas_id', $kelasId)->orderBy('id')->pluck('id')->all()));
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(string $action, array $input, ?Actor $sebagai = null): ActionResult
    {
        $hasil = $this->runner->run(app($action), $sebagai ?? Actor::system(), $input);

        return $hasil->isOk() ? $hasil : throw new RuntimeException("DemoKurikulumSeeder: {$action} gagal — {$hasil->message}");
    }
}
