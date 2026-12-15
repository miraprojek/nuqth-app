<?php

namespace Database\Seeders;

use App\Actions\Absensi\AbsenWajahMandiri;
use App\Actions\Absensi\BuatPerangkat;
use App\Actions\Absensi\CatatKedatanganSantri;
use App\Actions\Absensi\CatatPersetujuanData;
use App\Actions\Absensi\DaftarkanKartuRfid;
use App\Actions\Absensi\DaftarkanWajah;
use App\Actions\Absensi\PutuskanAbsenLokasi;
use App\Actions\Absensi\UbahStatusKartuRfid;
use App\Actions\Akademik\BuatAgendaKalender;
use App\Actions\Sistem\UbahPengaturan;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\HasilPerangkat;
use App\Enums\ModePerangkat;
use App\Enums\StatusSantri;
use App\Models\AbsensiPegawai;
use App\Models\AbsensiWajah;
use App\Models\KalenderEvent;
use App\Models\KartuRfid;
use App\Models\Pegawai;
use App\Models\PerangkatAbsen;
use App\Models\Santri;
use App\Models\TempelRfid;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Data demo Fase 3B: geofence pondok, 2 perangkat (kiosk gerbang mode kedatangan, pembaca RFID pegawai),
 * kartu RFID (±60 santri + semua pegawai) dengan riwayat tempel 7 hari, persetujuan wali ±70% santri,
 * embedding wajah SINTETIS (angka acak, bukan wajah orang), satu libur pulang + kedatangan (datang/terlambat/belum),
 * dan 6 absen lokasi menunggu persetujuan (2 curiga fake GPS). Deterministik & idempoten.
 *
 * Token perangkat demo tidak ditampilkan: buat ulang lewat Perangkat Absen → Ganti token / Tautan aktivasi baru.
 */
class DemoWajahLokasiSeeder extends Seeder
{
    /** Titik pusat pondok demo. */
    private const LAT = -7.8687;

    private const LNG = 111.4621;

    private const JUDUL_LIBUR = 'Libur pulang akhir semester (demo)';

    /** Foto bukti contoh (JPEG 48×36), pengganti jepretan kamera HP. */
    public const FOTO = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2ODApLCBxdWFsaXR5ID0gNjAK/9sAQwANCQoLCggNCwoLDg4NDxMgFRMSEhMnHB4XIC4pMTAuKS0sMzpKPjM2RjcsLUBXQUZMTlJTUjI+WmFaUGBKUVJP/9sAQwEODg4TERMmFRUmTzUtNU9PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09P/8AAEQgAJAAwAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8Av0UUV3nEPjjeV9sa7jSywyQkCRduela9tAsEQUD5j94+pp8sSTRlHGQf0rjeL97bQ61hvd31MGinOpR2Q9VODim12HIFFFFAG7DKs0Qde/Ueh9Kc7qiFnOFHU1iwTvA+5D16g9DTri5kuMb8ADsOlcLwj5tNjsWJXL5kUjb5GfGNxJxTaKK7krHG9QooooAKKKKACiiigD//2Q==';

    private ActionRunner $runner;

    /** @var array<int, list<float>> pegawai_id → vektor dasar sintetis */
    private array $vektorPegawai = [];

    public function run(ActionRunner $runner): void
    {
        if (PerangkatAbsen::query()->withoutGlobalScopes()->exists()) {
            $this->command?->info('Data wajah & lokasi demo sudah ada — dilewati.');

            return;
        }

        $this->runner = $runner;
        $mulai = microtime(true);
        mt_srand(3032);

        $santri = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('status', StatusSantri::Aktif->value)
            ->orderBy('id')->get(['id', 'nama', 'unit_id', 'kelas_id']);
        $pegawai = Pegawai::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('is_aktif', true)
            ->with('user')->orderBy('id')->get();

        $this->pengaturan();
        $perangkat = $this->perangkat();
        $berizin = $this->tahap('persetujuan', fn (): array => $this->persetujuan($santri));
        $this->tahap('wajah', fn () => $this->wajah($santri->whereIn('id', $berizin)->take(60), $pegawai));
        $kartu = $this->tahap('kartu', fn (): array => $this->kartu($santri, $pegawai));
        $this->tahap('tempel', fn () => $this->riwayatTempel($perangkat['pegawai'], $kartu));
        $this->tahap('kedatangan', fn () => $this->kedatangan($santri));
        $this->tahap('lokasi', fn () => $this->absenLokasi($pegawai));

        $this->command?->info(sprintf('Data wajah & lokasi demo siap dalam %.1f detik.', microtime(true) - $mulai));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $f
     * @return T
     */
    private function tahap(string $nama, callable $f): mixed
    {
        $t = microtime(true);
        $hasil = $f();
        $this->command?->line(sprintf('  · %s %.1f dtk', $nama, microtime(true) - $t));

        return $hasil;
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(string $action, array $input, ?User $sebagai = null): ActionResult
    {
        $actor = $sebagai !== null ? Actor::fromUser($sebagai, Channel::System) : Actor::system();
        $result = $this->runner->run(app($action), $actor, $input);

        if (! $result->isOk()) {
            throw new RuntimeException("DemoWajahLokasiSeeder: {$action} gagal — {$result->message}");
        }

        return $result;
    }

    private function pengaturan(): void
    {
        $this->jalankan(UbahPengaturan::class, ['values' => ['absensi' => [
            'geofence' => [
                ['nama' => 'Kompleks pondok', 'lat' => self::LAT, 'lng' => self::LNG, 'radius_m' => 300],
                ['nama' => 'Kebun & lapangan', 'lat' => -7.8662, 'lng' => 111.4668, 'radius_m' => 150],
            ],
        ]]]);
    }

    /** @return array{kiosk: PerangkatAbsen, pegawai: PerangkatAbsen} */
    private function perangkat(): array
    {
        $kiosk = $this->jalankan(BuatPerangkat::class, ['nama' => 'Kiosk gerbang utama', 'jenis' => 'kiosk', 'mode' => ModePerangkat::Kedatangan->value, 'keterangan' => 'Tablet di pos gerbang (demo).']);
        $pembaca = $this->jalankan(BuatPerangkat::class, ['nama' => 'Pembaca kartu kantor', 'jenis' => 'pembaca_rfid', 'mode' => ModePerangkat::Pegawai->value, 'keterangan' => 'Pembaca RFID di ruang guru (demo).']);

        return [
            'kiosk' => PerangkatAbsen::query()->withoutGlobalScopes()->findOrFail($kiosk->data['id']),
            'pegawai' => PerangkatAbsen::query()->withoutGlobalScopes()->findOrFail($pembaca->data['id']),
        ];
    }

    /**
     * ±70% santri: wali memberi izin GPS & wajah (formulir kertas). Satu santri contoh mencabut izin wajah.
     *
     * @param  Collection<int, Santri>  $santri
     * @return list<int> santri yang berizin wajah
     */
    private function persetujuan(Collection $santri): array
    {
        $berizin = [];
        $tanggal = CarbonImmutable::today()->subDays(45)->toDateString();

        foreach ($santri as $i => $s) {
            if ($i % 10 >= 7) {
                continue;
            }

            foreach (['gps', 'wajah'] as $jenis) {
                $this->jalankan(CatatPersetujuanData::class, ['santri_id' => $s->id, 'jenis' => $jenis, 'status' => 'diberikan', 'cara' => 'formulir_kertas', 'berlaku_pada' => $tanggal]);
            }
            $berizin[] = $s->id;
        }

        if (($cabut = array_pop($berizin)) !== null) {
            $this->jalankan(CatatPersetujuanData::class, ['santri_id' => $cabut, 'jenis' => 'wajah', 'status' => 'dicabut', 'cara' => 'lisan_tercatat', 'catatan' => 'Wali meminta data wajah tidak dipakai (demo).']);
        }

        return $berizin;
    }

    /**
     * Embedding SINTETIS: vektor acak ternormalisasi + sedikit derau per sampel. Bukan wajah sungguhan.
     *
     * @param  Collection<int, Santri>  $santri
     * @param  Collection<int, Pegawai>  $pegawai
     */
    private function wajah(Collection $santri, Collection $pegawai): void
    {
        foreach ($santri as $s) {
            $this->jalankan(DaftarkanWajah::class, ['person_type' => 'santri', 'person_id' => $s->id, 'sampel' => $this->sampel($this->vektorAcak())]);
        }

        foreach ($pegawai as $p) {
            $this->vektorPegawai[$p->id] = $this->vektorAcak();
            $this->jalankan(DaftarkanWajah::class, ['person_type' => 'pegawai', 'person_id' => $p->id, 'sampel' => $this->sampel($this->vektorPegawai[$p->id]), 'persetujuan_diri' => true]);
        }
    }

    /** @return list<float> */
    private function vektorAcak(): array
    {
        $v = [];
        for ($i = 0; $i < 128; $i++) {
            $v[] = (mt_rand() / mt_getrandmax()) * 2 - 1;
        }
        $norma = sqrt(array_sum(array_map(fn (float $x): float => $x * $x, $v)));

        return array_map(fn (float $x): float => round($x / $norma, 6), $v);
    }

    /**
     * @param  list<float>  $dasar
     * @return list<list<float>>
     */
    private function sampel(array $dasar, int $n = 3): array
    {
        return array_map(fn (): array => $this->derau($dasar), range(1, $n));
    }

    /**
     * @param  list<float>  $dasar
     * @return list<float>
     */
    private function derau(array $dasar): array
    {
        return array_map(fn (float $x): float => round($x + ((mt_rand() / mt_getrandmax()) - 0.5) * 0.02, 6), $dasar);
    }

    /**
     * Kartu untuk ±60 santri dan semua pegawai; satu kartu santri dilaporkan hilang.
     *
     * @param  Collection<int, Santri>  $santri
     * @param  Collection<int, Pegawai>  $pegawai
     * @return array<int, string> pegawai_id → uid
     */
    private function kartu(Collection $santri, Collection $pegawai): array
    {
        $tanggal = CarbonImmutable::today()->subDays(60)->toDateString();
        $hilang = null;

        foreach ($santri->take(60) as $s) {
            $hasil = $this->jalankan(DaftarkanKartuRfid::class, ['uid' => sprintf('%08X', crc32("santri-{$s->id}")), 'pemilik_type' => 'santri', 'pemilik_id' => $s->id, 'diberikan_pada' => $tanggal]);
            $hilang ??= (int) $hasil->data['id'];
        }

        if ($hilang !== null) {
            $this->jalankan(UbahStatusKartuRfid::class, ['rfid_card_id' => $hilang, 'status' => 'hilang', 'keterangan' => 'Dilaporkan hilang (demo).']);
        }

        $uid = [];
        foreach ($pegawai as $p) {
            $uid[$p->id] = sprintf('%08X', crc32("pegawai-{$p->id}"));
            $this->jalankan(DaftarkanKartuRfid::class, ['uid' => $uid[$p->id], 'pemilik_type' => 'pegawai', 'pemilik_id' => $p->id, 'diberikan_pada' => $tanggal]);
        }

        return $uid;
    }

    /**
     * Riwayat tempel 7 hari terakhir (sebelum hari ini) di pembaca kantor, mengikuti jam masuk/pulang
     * absensi pegawai yang sudah ada. Log perangkat ditulis langsung (perangkat tidak menulis audit, D-044).
     *
     * @param  array<int, string>  $uid
     */
    private function riwayatTempel(PerangkatAbsen $pembaca, array $uid): void
    {
        $kartu = KartuRfid::query()->withoutGlobalScopes()->whereIn('uid', array_values($uid))->get()->keyBy('uid');
        $hariIni = CarbonImmutable::today();

        $baris = AbsensiPegawai::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->whereIn('pegawai_id', array_keys($uid))
            ->whereBetween('tanggal', [$hariIni->subDays(7)->toDateString(), $hariIni->subDay()->toDateString()])
            ->orderBy('tanggal')->orderBy('pegawai_id')->get();

        foreach ($baris as $i => $a) {
            $k = $kartu->get($uid[$a->pegawai_id]);
            $tgl = CarbonImmutable::parse($a->tanggal->toDateString());

            foreach (['jam_masuk' => HasilPerangkat::PegawaiMasuk, 'jam_pulang' => HasilPerangkat::PegawaiPulang] as $kolom => $hasil) {
                if ($a->{$kolom} === null || $k === null) {
                    continue;
                }
                $waktu = CarbonImmutable::parse($tgl->toDateString().' '.$a->{$kolom});
                $this->tempel($pembaca, $k, $waktu, $hasil, null, $a);

                if ($i % 9 === 0 && $hasil === HasilPerangkat::PegawaiMasuk) {
                    $this->tempel($pembaca, $k, $waktu->addSeconds(20), HasilPerangkat::SudahTercatat, 'Tempel ganda dalam jeda.', $a);
                }
            }
        }

        // Kartu tak dikenal & kartu hilang ditempel: tercatat ditolak.
        $hilang = KartuRfid::query()->withoutGlobalScopes()->where('status', 'hilang')->first();
        for ($d = 1; $d <= 7; $d += 2) {
            $waktu = $hariIni->subDays($d)->setTime(7, 10 + $d);
            TempelRfid::query()->create([
                'perangkat_id' => $pembaca->id, 'uid' => sprintf('%08X', crc32("asing-{$d}")), 'unit_id' => $pembaca->unit_id,
                'waktu' => $waktu, 'hasil' => HasilPerangkat::Ditolak, 'alasan' => 'Kartu belum terdaftar.',
            ]);
            if ($hilang !== null) {
                $this->tempel($pembaca, $hilang, $waktu->addMinutes(3), HasilPerangkat::Ditolak, 'Kartu berstatus hilang.', null);
            }
        }
    }

    private function tempel(PerangkatAbsen $perangkat, KartuRfid $kartu, CarbonImmutable $waktu, HasilPerangkat $hasil, ?string $alasan, ?AbsensiPegawai $ref): void
    {
        TempelRfid::query()->create([
            'perangkat_id' => $perangkat->id,
            'rfid_card_id' => $kartu->id,
            'uid' => $kartu->uid,
            'pemilik_type' => $kartu->pemilik_type,
            'pemilik_id' => $kartu->pemilik_id,
            'unit_id' => $kartu->unit_id,
            'waktu' => $waktu,
            'hasil' => $hasil,
            'alasan' => $alasan,
            'ref_type' => $ref !== null ? AbsensiPegawai::class : null,
            'ref_id' => $ref?->id,
        ]);
    }

    /**
     * Libur pulang 7 hari yang berakhir 34 hari lalu (di luar rentang absen harian demo) + kedatangan:
     * ±75% tepat waktu, ±12% terlambat, sisanya belum tercatat.
     *
     * @param  Collection<int, Santri>  $santri
     */
    private function kedatangan(Collection $santri): void
    {
        $selesai = CarbonImmutable::today()->subDays(34);
        $libur = KalenderEvent::query()->withoutGlobalScopes()->where('judul', self::JUDUL_LIBUR)->first()
            ?? KalenderEvent::query()->withoutGlobalScopes()->findOrFail($this->jalankan(BuatAgendaKalender::class, [
                'judul' => self::JUDUL_LIBUR, 'jenis' => 'libur',
                'tanggal_mulai' => $selesai->subDays(6)->toDateString(), 'tanggal_selesai' => $selesai->toDateString(),
            ])->data['id'] ?? 0);

        foreach ($santri as $i => $s) {
            $r = $i % 8;
            if ($r === 7) {
                continue; // belum datang
            }
            $waktu = $r === 6
                ? $selesai->setTime(18 + $i % 3, ($i * 7) % 60)                       // terlambat
                : $selesai->subDays($i % 2)->setTime(9 + $i % 8, ($i * 11) % 60);       // tepat waktu
            $this->jalankan(CatatKedatanganSantri::class, ['santri_id' => $s->id, 'kalender_event_id' => $libur->id, 'waktu' => $waktu->format('Y-m-d H:i:s')]);
        }
    }

    /**
     * Absen wajah pegawai hari ini dari HP: 4 di luar area + 2 curiga fake GPS (menunggu), lalu 1 disetujui & 1 ditolak
     * oleh admin agar riwayat keputusan terlihat. Pegawai yang hari ini sudah tidak hadir dilewati.
     *
     * @param  Collection<int, Pegawai>  $pegawai
     */
    private function absenLokasi(Collection $pegawai): void
    {
        $skenario = [
            ['lat' => -7.8853, 'lng' => 111.4790, 'akurasi' => 12, 'mocked' => false, 'keterangan' => 'Mengantar santri sakit ke RSUD.'],
            ['lat' => -7.8571, 'lng' => 111.4935, 'akurasi' => 18, 'mocked' => false, 'keterangan' => 'Rapat KKG di kantor Kemenag kabupaten.'],
            ['lat' => -7.9104, 'lng' => 111.4502, 'akurasi' => 25, 'mocked' => false, 'keterangan' => 'Belanja kebutuhan dapur pondok.'],
            ['lat' => -7.8200, 'lng' => 111.5104, 'akurasi' => 30, 'mocked' => false, 'keterangan' => 'Survei lokasi ziarah.'],
            ['lat' => self::LAT + 0.0004, 'lng' => self::LNG - 0.0003, 'akurasi' => 0.5, 'mocked' => false, 'keterangan' => 'Sudah di pondok, GPS HP bermasalah.'],
            ['lat' => self::LAT - 0.0002, 'lng' => self::LNG + 0.0002, 'akurasi' => 8, 'mocked' => true, 'keterangan' => 'Absen dari pos satpam.'],
            ['lat' => -7.8790, 'lng' => 111.4400, 'akurasi' => 15, 'mocked' => false, 'keterangan' => 'Takziah wali santri.'],
            ['lat' => -7.8950, 'lng' => 111.4700, 'akurasi' => 20, 'mocked' => false, 'keterangan' => 'Izin urusan keluarga.'],
        ];

        $dibuat = [];
        foreach ($pegawai as $p) {
            if ($skenario === [] || ! isset($this->vektorPegawai[$p->id])) {
                continue;
            }
            $s = $skenario[0];

            try {
                $hasil = $this->runner->run(app(AbsenWajahMandiri::class), Actor::fromUser(User::query()->findOrFail($p->user_id), Channel::System), [
                    'embedding' => $this->derau($this->vektorPegawai[$p->id]),
                    'lat' => $s['lat'], 'lng' => $s['lng'], 'akurasi' => $s['akurasi'], 'mocked' => $s['mocked'],
                    'foto' => self::FOTO, 'keterangan' => $s['keterangan'],
                ]);
            } catch (ValidationException) {
                continue; // mis. hari ini sudah izin/sakit
            }

            if ($hasil->isOk() && ($hasil->data['status'] ?? null) === 'menunggu') {
                $dibuat[] = (int) $hasil->data['id'];
                array_shift($skenario);
            }
        }

        $admin = User::query()->where('email', 'admin-unit@nuqth.test')->first()
            ?? User::query()->orderBy('id')->first();
        $keputusan = array_slice($dibuat, 6);

        foreach ($keputusan as $j => $id) {
            if ($admin === null || AbsensiWajah::query()->withoutGlobalScopes()->find($id)?->pegawai?->user_id === $admin->id) {
                continue;
            }
            $this->jalankan(PutuskanAbsenLokasi::class, $j === 0
                ? ['absensi_wajah_id' => $id, 'keputusan' => 'setujui']
                : ['absensi_wajah_id' => $id, 'keputusan' => 'tolak', 'alasan' => 'Tidak ada surat tugas (demo).'], $admin);
        }
    }
}
