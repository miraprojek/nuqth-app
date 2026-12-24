<?php

namespace Database\Seeders;

use App\Actions\Absensi\AjukanIzinSantri;
use App\Actions\Absensi\BuatJadwalPiket;
use App\Actions\Absensi\CatatAbsensiHarian;
use App\Actions\Absensi\CatatAbsensiSesi;
use App\Actions\Absensi\CatatGerbangIzin;
use App\Actions\Absensi\IsiJurnalMengajar;
use App\Actions\Absensi\LaporKeamananKelas;
use App\Actions\Absensi\PutuskanIzinSantri;
use App\Actions\Absensi\TindakLanjutLaporanKeamanan;
use App\Actions\Absensi\TugaskanPengganti;
use App\Actions\Absensi\VerifikasiJurnal;
use App\Actions\Akademik\BuatAgendaKalender;
use App\Actions\Kepegawaian\CatatAbsensiPegawai;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\Hari;
use App\Enums\JenisPegawai;
use App\Enums\StatusSantri;
use App\Models\AbsensiHarian;
use App\Models\IzinSantri;
use App\Models\Jadwal;
use App\Models\JurnalMengajar;
use App\Models\KalenderEvent;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\Unit;
use App\Models\User;
use App\Queries\HariEfektif;
use App\Queries\IzinBerjalan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Data kehadiran demo 30 hari terakhir (Fase 3A): absen harian & sesi, jurnal (sebagian terverifikasi),
 * pola bolos untuk ±12 santri, izin keluar/pulang/sakit (beberapa terlambat), piket, laporan keamanan
 * kelas, dan absensi pegawai. Hari libur & bukan hari sekolah dilewati. Deterministik & idempoten:
 * dilewati bila absen harian sudah ada. Semua penulisan lewat ActionRunner.
 *
 * Hari ini sengaja dibiarkan sebagian kosong supaya akun demo ustadz/wali kelas bisa mencoba absen,
 * dan supaya halaman Kelas Kosong punya isi.
 */
class DemoKehadiranSeeder extends Seeder
{
    private const HARI = 30;

    private ActionRunner $runner;

    private HariEfektif $hariEfektif;

    /** @var array<string, User|null> */
    private array $akun = [];

    public function run(ActionRunner $runner, HariEfektif $hariEfektif): void
    {
        if (AbsensiHarian::query()->withoutGlobalScopes()->exists()) {
            $this->command?->info('Data kehadiran demo sudah ada — dilewati.');

            return;
        }

        $this->runner = $runner;
        $this->hariEfektif = $hariEfektif;
        $mulai = microtime(true);
        mt_srand(2026);

        foreach (['musyrif', 'wakil-kesiswaan', 'wakil-kurikulum', 'ustadz', 'wali-kelas', 'konselor'] as $peran) {
            $this->akun[$peran] = User::query()->where('email', "{$peran}@nuqth.test")->first();
        }

        $hariIni = CarbonImmutable::today();
        $awal = $hariIni->subDays(self::HARI - 1);
        $this->liburDemo($hariIni);

        $kelas = Kelas::query()->withoutGlobalScopes()->whereNull('deleted_at')->with('unit')
            ->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))->orderBy('id')->get();
        $anggota = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('status', StatusSantri::Aktif->value)
            ->whereIn('kelas_id', $kelas->modelKeys())->orderBy('id')->get(['id', 'kelas_id', 'unit_id', 'nama']);

        $rawan = $this->santriRawan($kelas, $anggota);
        $this->piket();
        $this->izin($anggota, $rawan, $hariIni);

        $hari = [];
        foreach ($kelas->pluck('unit_id')->unique() as $unitId) {
            $hari[$unitId] = $this->hariEfektif->daftar($awal, $hariIni, (int) $unitId);
        }

        $kosongHariIni = $this->kehadiran($kelas, $anggota, $rawan, $hari, $hariIni);
        $this->verifikasiJurnal($hariIni);
        $this->pengganti($hariIni, $kosongHariIni);
        $this->keamanan($kelas, $anggota, $rawan, $hari, $hariIni);
        $this->pegawai($hari, $hariIni);

        $this->command?->info(sprintf('Data kehadiran demo (%d hari) siap dalam %.1f detik.', self::HARI, microtime(true) - $mulai));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function jalankan(string $action, array $input, ?User $sebagai = null): ActionResult
    {
        $actor = $sebagai !== null ? Actor::fromUser($sebagai, Channel::System) : Actor::system();
        $result = $this->runner->run(app($action), $actor, $input);

        if (! $result->isOk()) {
            throw new RuntimeException("DemoKehadiranSeeder: {$action} gagal — {$result->message}");
        }

        return $result;
    }

    /** Satu hari libur di tengah rentang supaya terlihat bahwa libur tidak dihitung alpa. */
    private function liburDemo(CarbonImmutable $hariIni): void
    {
        $judul = 'Libur kegiatan pondok (demo)';

        if (KalenderEvent::query()->where('judul', $judul)->exists()) {
            return;
        }

        $tgl = $hariIni->subDays(17);
        while (! in_array($tgl->isoWeekday(), HariEfektif::hariSekolah(), true)) {
            $tgl = $tgl->subDay();
        }

        $this->jalankan(BuatAgendaKalender::class, ['judul' => $judul, 'jenis' => 'libur', 'tanggal_mulai' => $tgl->toDateString(), 'tanggal_selesai' => $tgl->toDateString()]);
    }

    /**
     * 12 santri dengan pola bolos: 0–4 alpa tersebar, 5–8 alpa beruntun, 9–11 bolos jam pelajaran.
     *
     * @param  EloquentCollection<int, Kelas>  $kelas
     * @param  EloquentCollection<int, Santri>  $anggota  santri aktif semua kelas
     * @return array<int, string> santri_id => pola (tersebar|beruntun|sesi)
     */
    private function santriRawan(Collection $kelas, Collection $anggota): array
    {
        $rawan = [];
        $pola = ['tersebar', 'tersebar', 'tersebar', 'tersebar', 'tersebar', 'beruntun', 'beruntun', 'beruntun', 'beruntun', 'sesi', 'sesi', 'sesi'];

        foreach ($kelas->take(6)->values() as $i => $k) {
            foreach ([3, 7] as $j => $urut) {
                $s = $anggota->where('kelas_id', $k->id)->values()->get($urut);
                if ($s !== null) {
                    $rawan[$s->id] = $pola[$i * 2 + $j];
                }
            }
        }

        return $rawan;
    }

    private function piket(): void
    {
        foreach (Unit::query()->orderBy('id')->get() as $unit) {
            $ustadz = Pegawai::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->where('is_aktif', true)
                ->where('jenis', JenisPegawai::Ustadz->value)->orderBy('id')->pluck('id')->values();

            if ($ustadz->count() < 2) {
                continue;
            }

            foreach (HariEfektif::hariSekolah() as $n => $hari) {
                foreach ([0, 1] as $k) {
                    $this->jalankan(BuatJadwalPiket::class, [
                        'unit_id' => $unit->id,
                        'hari' => $hari,
                        'pegawai_id' => $ustadz[($n * 2 + $k) % $ustadz->count()],
                        'tugas' => $k === 0 ? 'Piket harian' : 'Keamanan kelas',
                    ]);
                }
            }
        }
    }

    /**
     * ±40 izin di unit TMI (akun demo musyrif & wakil kesiswaan), dengan waktu "diputar"
     * supaya jam keluar/kembali tercatat realistis. Beberapa terlambat, ditolak, dan masih berjalan.
     *
     * @param  EloquentCollection<int, Santri>  $anggota  santri aktif semua kelas
     * @param  array<int, string>  $rawan
     */
    private function izin(Collection $anggota, array $rawan, CarbonImmutable $hariIni): void
    {
        $tmi = Unit::query()->where('kode', 'TMI')->first();
        $pengaju = $this->akun['musyrif'];
        $pemutus = $this->akun['wakil-kesiswaan'];

        if ($tmi === null) {
            return;
        }

        $sekarang = CarbonImmutable::now();
        $jamDikunci = CarbonImmutable::hasTestNow();
        $kandidat = $anggota->where('unit_id', $tmi->id)->reject(fn (Santri $s): bool => isset($rawan[$s->id]))->values();
        $keperluan = [
            'keluar' => ['Membeli kitab di toko buku', 'Berobat ke klinik', 'Potong rambut', 'Mengambil kiriman di kantor pos', 'Fotokopi tugas'],
            'pulang' => ['Acara keluarga', 'Pernikahan saudara', 'Keluarga sakit', 'Mengurus dokumen kependudukan'],
            'sakit' => ['Demam, istirahat di rumah', 'Rawat jalan pasca berobat', 'Gejala tifus, dijemput orang tua'],
        ];

        try {
            for ($i = 0; $i < 40; $i++) {
                $santri = $kandidat[($i * 7) % $kandidat->count()];
                $jenis = $i % 7 < 4 ? 'keluar' : ($i % 7 < 6 ? 'pulang' : 'sakit');
                $mundur = (int) floor($i * (self::HARI - 2) / 40) + 1;
                $hari = $hariIni->subDays(self::HARI - $mundur);

                if ($i >= 36) {
                    $hari = $hariIni; // izin hari ini: diajukan / disetujui / sedang di luar
                    $jenis = 'keluar';
                }

                [$mulai, $kembali] = match ($jenis) {
                    'keluar' => $i >= 36 ? [$sekarang->subHours(2)->startOfHour(), $sekarang->addHours(2)->startOfHour()] : [$hari->setTime(13, 0), $hari->setTime(16, 0)],
                    'pulang' => [$hari->setTime(13, 0), $hari->addDays(2)->setTime(17, 0)],
                    default => [$hari->setTime(8, 0), $hari->addDay()->setTime(8, 0)],
                };

                $this->putarWaktu($mulai->subHours(2));
                $id = (int) $this->jalankan(AjukanIzinSantri::class, [
                    'santri_id' => $santri->id, 'jenis' => $jenis, 'keperluan' => $keperluan[$jenis][$i % count($keperluan[$jenis])],
                    'tujuan' => $jenis === 'keluar' ? 'Kota' : 'Rumah', 'penjemput' => $jenis === 'keluar' ? null : 'Orang tua',
                    'mulai' => $mulai->format('Y-m-d H:i'), 'rencana_kembali' => $kembali->format('Y-m-d H:i'),
                ], $pengaju)->data['id'];

                if ($i === 36) {
                    continue; // masih menunggu keputusan
                }

                if ($i === 10 || $i === 25) {
                    $this->jalankan(PutuskanIzinSantri::class, ['izin_id' => $id, 'keputusan' => 'tolak', 'alasan' => 'Tidak ada pendamping'], $pemutus);

                    continue;
                }

                $this->putarWaktu($mulai->subHour());
                $this->jalankan(PutuskanIzinSantri::class, ['izin_id' => $id, 'keputusan' => 'setujui'], $pemutus);

                if ($i === 37 || $mulai->greaterThan($sekarang)) {
                    continue; // disetujui, belum berangkat
                }

                $this->putarWaktu($mulai->addMinutes(5 + $i % 20));
                $this->jalankan(CatatGerbangIzin::class, ['izin_id' => $id, 'aksi' => 'keluar'], $pengaju);

                $tiba = $kembali->subMinutes(10 + $i % 30)->addMinutes($i % 6 === 2 ? 45 + $i : 0); // ±1 dari 6 terlambat
                if ($i >= 38 || $tiba->greaterThan($sekarang)) {
                    continue; // masih di luar
                }

                $this->putarWaktu($tiba);
                $this->jalankan(CatatGerbangIzin::class, ['izin_id' => $id, 'aksi' => 'kembali'], $pengaju);
            }
        } finally {
            $this->putarWaktu($jamDikunci ? $sekarang : null); // kembali ke jam sebelumnya supaya tes bisa mengunci tanggal
        }
    }

    private function putarWaktu(?CarbonImmutable $waktu): void
    {
        Carbon::setTestNow($waktu);
        CarbonImmutable::setTestNow($waktu);
    }

    /**
     * Absen harian & sesi + jurnal untuk semua kelas pada hari efektif.
     *
     * @param  EloquentCollection<int, Kelas>  $kelas
     * @param  EloquentCollection<int, Santri>  $anggota  santri aktif semua kelas
     * @param  array<int, string>  $rawan
     * @param  array<int|string, list<string>>  $hari
     * @return list<int> jadwal hari ini yang sengaja dibiarkan kosong
     */
    private function kehadiran(Collection $kelas, Collection $anggota, array $rawan, array $hari, CarbonImmutable $hariIni): array
    {
        $demoUstadz = Pegawai::query()->withoutGlobalScopes()->whereIn('user_id', array_filter([$this->akun['ustadz']?->id, $this->akun['wali-kelas']?->id]))->pluck('id')->all();
        $alpaRawan = $this->hariAlpaRawan($rawan, $hari, $anggota);
        $jadwal = Jadwal::query()->withoutGlobalScopes()->whereIn('kelas_id', $kelas->modelKeys())
            ->with(['jamPelajaran' => fn ($q) => $q->withoutGlobalScopes(), 'mapelKelas' => fn ($q) => $q->withoutGlobalScopes()])->get()->groupBy('kelas_id');
        $materi = ['Pembukaan bab baru dan tanya jawab', 'Latihan soal dan pembahasan', 'Hafalan dan setoran', 'Diskusi kelompok', 'Ulangan harian', 'Review materi pekan lalu', 'Praktik dan demonstrasi'];
        $izin = app(IzinBerjalan::class);
        $kosongHariIni = [];
        $jamSekarang = CarbonImmutable::now()->format('H:i:s');
        $sesiKe = 0;

        foreach ($kelas as $k) {
            $santri = $anggota->where('kelas_id', $k->id)->values();

            if ($santri->isEmpty()) {
                continue;
            }

            $ids = $santri->modelKeys();

            foreach ($hari[$k->unit_id] ?? [] as $tgl) {
                $t = CarbonImmutable::parse($tgl);
                $iniHari = $tgl === $hariIni->toDateString();
                $izinHarian = $izin->untukRentang($ids, $t->startOfDay(), $t->endOfDay(), harian: true);
                $harian = [];
                $izinHari = $izin->untukRentang($ids, $t->startOfDay(), $t->endOfDay(), harian: false);

                foreach ($santri as $s) {
                    $iz = $izinHarian->get($s->id);
                    $status = match (true) {
                        $iz !== null => $iz->jenis->statusKehadiran()->value,
                        isset($alpaRawan[$s->id][$tgl]) => 'alpa',
                        default => $this->statusAcak(),
                    };
                    $harian[$s->id] = ['santri_id' => $s->id, 'status' => $status, 'izin_santri_id' => $iz?->id, 'keterangan' => $status === 'sakit' && $iz === null ? 'Istirahat di asrama/UKS' : null];
                }

                // Hari ini: kelas perwalian akun demo wali kelas sengaja belum diabsen.
                if (! ($iniHari && $k->wali_kelas_id !== null && in_array($k->wali_kelas_id, $demoUstadz, true))) {
                    $this->jalankan(CatatAbsensiHarian::class, ['kelas_id' => $k->id, 'tanggal' => $tgl, 'entri' => array_values(array_map(fn (array $e): array => array_filter($e, fn ($v) => $v !== null), $harian))]);
                }

                foreach ($jadwal->get($k->id, collect())->where('hari', Hari::from($t->isoWeekday())) as $j) {
                    $sesiKe++;
                    $kosong = $sesiKe % 33 === 0; // ±3% sesi tanpa absen & jurnal (kelas kosong)

                    if ($iniHari) {
                        // Sesi yang belum mulai dibiarkan; sesi akun demo ustadz dibiarkan untuk dicoba; ±1 dari 15 jadi kelas kosong.
                        $belumMulai = $j->jamPelajaran->mulai > $jamSekarang;
                        $milikDemo = in_array($j->mapelKelas->pegawai_id, $demoUstadz, true);
                        $kosong = $belumMulai || $milikDemo || $sesiKe % 15 === 0;
                        if ($kosong && ! $milikDemo) {
                            $kosongHariIni[] = $j->id;
                        }
                    }

                    if ($kosong) {
                        continue;
                    }

                    $awalSesi = $t->setTimeFromTimeString($j->jamPelajaran->mulai);
                    $akhirSesi = $t->setTimeFromTimeString($j->jamPelajaran->selesai);
                    $izinSesi = $izinHari->filter(fn (IzinSantri $iz): bool => $iz->mulai->lessThan($akhirSesi) && ($iz->aktual_kembali ?? $iz->rencana_kembali)->greaterThan($awalSesi));
                    $sesi = [];

                    foreach ($harian as $id => $h) {
                        $iz = $izinSesi->get($id);
                        $status = match (true) {
                            $iz !== null => $iz->jenis->statusKehadiran()->value,
                            $h['status'] !== 'hadir' => $h['status'],
                            ($rawan[$id] ?? null) === 'sesi' && $sesiKe % 12 === 0 => 'alpa',
                            default => mt_rand(1, 1000) <= 2 ? 'alpa' : 'hadir',
                        };
                        $sesi[] = array_filter(['santri_id' => $id, 'status' => $status, 'izin_santri_id' => $iz->id ?? ($status === $h['status'] ? $h['izin_santri_id'] : null)], fn ($v) => $v !== null);
                    }

                    $this->jalankan(CatatAbsensiSesi::class, ['jadwal_id' => $j->id, 'tanggal' => $tgl, 'entri' => $sesi]);

                    if ($sesiKe % 9 !== 0) { // sebagian kecil lupa mengisi jurnal
                        $this->jalankan(IsiJurnalMengajar::class, ['jadwal_id' => $j->id, 'tanggal' => $tgl, 'materi' => $materi[$sesiKe % count($materi)]]);
                    }
                }
            }
        }

        return $kosongHariIni;
    }

    private function statusAcak(): string
    {
        $n = mt_rand(1, 1000);

        return match (true) {
            $n <= 955 => 'hadir',
            $n <= 975 => 'sakit',
            $n <= 988 => 'izin',
            $n <= 994 => 'dispensasi',
            default => 'alpa',
        };
    }

    /**
     * @param  array<int, string>  $rawan
     * @param  array<int|string, list<string>>  $hari
     * @param  EloquentCollection<int, Santri>  $anggota  santri aktif semua kelas
     * @return array<int, array<string, true>>
     */
    private function hariAlpaRawan(array $rawan, array $hari, Collection $anggota): array
    {
        $unit = $anggota->pluck('unit_id', 'id');
        $hasil = [];

        foreach ($rawan as $id => $pola) {
            $daftar = array_values(array_filter($hari[$unit[$id]] ?? [], fn (string $t): bool => $t < CarbonImmutable::today()->toDateString()));
            $n = count($daftar);

            if ($n < 6) {
                continue;
            }

            $pilih = match ($pola) {
                'tersebar' => [$daftar[2], $daftar[(int) ($n / 3)], $daftar[(int) ($n / 2)], $daftar[$n - 3]],
                'beruntun' => array_slice($daftar, $n - 4, 3),
                default => [],
            };

            foreach ($pilih as $t) {
                $hasil[$id][$t] = true;
            }
        }

        return $hasil;
    }

    private function verifikasiJurnal(CarbonImmutable $hariIni): void
    {
        $batas = $hariIni->subDays(7)->toDateString();
        $wakil = $this->akun['wakil-kurikulum'];
        $tmi = Unit::query()->where('kode', 'TMI')->value('id');

        JurnalMengajar::query()->withoutGlobalScopes()->whereNull('diverifikasi_pada')->whereDate('tanggal', '<', $batas)
            ->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()])->orderBy('id')->get()
            ->groupBy(fn (JurnalMengajar $j): string => $j->kelas->unit_id === $tmi ? 'tmi' : 'lain')
            ->each(function (Collection $jurnal, string $kelompok) use ($wakil): void {
                foreach ($jurnal->chunk(500) as $potong) {
                    $this->jalankan(VerifikasiJurnal::class, ['jurnal_ids' => $potong->modelKeys(), 'catatan' => 'Sesuai program semester'], $kelompok === 'tmi' ? $wakil : null);
                }
            });
    }

    /** @param list<int> $kosong */
    private function pengganti(CarbonImmutable $hariIni, array $kosong): void
    {
        $wakil = $this->akun['wakil-kurikulum'];
        $berhasil = 0;

        foreach (array_slice($kosong, 0, 6) as $jadwalId) {
            $jadwal = Jadwal::query()->withoutGlobalScopes()->with(['kelas' => fn ($q) => $q->withoutGlobalScopes(), 'mapelKelas' => fn ($q) => $q->withoutGlobalScopes()])->find($jadwalId);
            $calon = Pegawai::query()->withoutGlobalScopes()->where('unit_id', $jadwal?->kelas?->unit_id)->where('is_aktif', true)
                ->where('jenis', JenisPegawai::Ustadz->value)->where('id', '!=', $jadwal?->mapelKelas?->pegawai_id)->orderByDesc('id')->pluck('id');

            foreach ($calon as $pegawaiId) {
                try {
                    $this->jalankan(TugaskanPengganti::class, ['jadwal_id' => $jadwalId, 'tanggal' => $hariIni->toDateString(), 'pegawai_pengganti_id' => $pegawaiId, 'alasan' => 'Pengampu sakit'], $jadwal?->kelas?->unit?->kode === 'TMI' ? $wakil : null);
                    $berhasil++;

                    break;
                } catch (ValidationException) {
                    continue; // ustadz itu sedang mengajar di jam yang sama
                }
            }

            if ($berhasil >= 2) {
                return;
            }
        }
    }

    /**
     * @param  EloquentCollection<int, Kelas>  $kelas
     * @param  EloquentCollection<int, Santri>  $anggota  santri aktif semua kelas
     * @param  array<int, string>  $rawan
     * @param  array<int|string, list<string>>  $hari
     */
    private function keamanan(Collection $kelas, Collection $anggota, array $rawan, array $hari, CarbonImmutable $hariIni): void
    {
        $pelapor = $this->akun['ustadz'];
        $konselor = $this->akun['konselor'];
        $wakil = $this->akun['wakil-kesiswaan'];
        $tmi = Unit::query()->where('kode', 'TMI')->value('id');
        $kelasTmi = $kelas->where('unit_id', $tmi)->values();
        $tanggal = array_slice(array_values(array_filter($hari[$tmi] ?? [], fn (string $t): bool => $t < $hariIni->toDateString())), -10);

        foreach ($tanggal as $i => $tgl) {
            $k = $kelasTmi[$i % max(1, $kelasTmi->count())] ?? null;
            if ($k === null) {
                return;
            }

            $sesiRawan = $anggota->where('kelas_id', $k->id)->values()->filter(fn (Santri $s): bool => ($rawan[$s->id] ?? null) === 'sesi')->values();
            $pilih = $sesiRawan->isNotEmpty() ? $sesiRawan : $anggota->where('kelas_id', $k->id)->values()->slice(10 + $i, 1 + $i % 2);

            $id = (int) $this->jalankan(LaporKeamananKelas::class, [
                'kelas_id' => $k->id, 'tanggal' => $tgl, 'jam' => sprintf('%02d:%02d', 8 + $i % 3, 10 + $i * 3 % 40),
                'catatan' => $i % 2 === 0 ? 'Ditemukan di asrama saat jam pelajaran' : 'Berada di kantin saat jam pelajaran',
                'santri' => $pilih->map(fn (Santri $s): array => ['santri_id' => $s->id])->values()->all(),
            ], $pelapor)->data['id'];

            if ($i < 6) {
                $this->jalankan(TindakLanjutLaporanKeamanan::class, ['laporan_id' => $id, 'status' => 'diteruskan_bk'], $wakil);
            }

            if ($i < 4) {
                $this->jalankan(TindakLanjutLaporanKeamanan::class, ['laporan_id' => $id, 'status' => 'selesai', 'tindak_lanjut' => 'Konseling dan pemberitahuan ke wali'], $konselor);
            }
        }
    }

    /** @param array<int|string, list<string>> $hari */
    private function pegawai(array $hari, CarbonImmutable $hariIni): void
    {
        $pegawai = Pegawai::query()->withoutGlobalScopes()->where('is_aktif', true)->orderBy('id')->pluck('id');
        $tanggal = collect($hari)->flatten()->unique()->reject(fn (string $t): bool => $t === $hariIni->toDateString())->sort()->values();

        foreach ($tanggal as $tgl) {
            $entri = [];

            foreach ($pegawai as $id) {
                $n = mt_rand(1, 100);
                $status = match (true) {
                    $n <= 93 => 'hadir',
                    $n <= 95 => 'sakit',
                    $n <= 97 => 'izin',
                    $n <= 98 => 'cuti',
                    $n <= 99 => 'dinas_luar',
                    default => 'alpa',
                };
                $entri[] = array_filter([
                    'pegawai_id' => $id,
                    'status' => $status,
                    'jam_masuk' => $status === 'hadir' ? sprintf('06:%02d', 30 + mt_rand(0, 29)) : null,
                    'jam_pulang' => $status === 'hadir' ? sprintf('%02d:%02d', 13 + mt_rand(0, 1), mt_rand(0, 59)) : null,
                ], fn ($v) => $v !== null);
            }

            $this->jalankan(CatatAbsensiPegawai::class, ['tanggal' => $tgl, 'entri' => $entri]);
        }
    }
}
