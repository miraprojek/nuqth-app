<?php

namespace Database\Seeders;

use App\Actions\Lisan\AturUjianLisan;
use App\Actions\Lisan\PutarTokenLayar;
use App\Actions\Lisan\SimpanNilaiLisan;
use App\Actions\Lisan\SimpanPenguji;
use App\Actions\Lisan\SimpanPosLisan;
use App\Actions\Lisan\SimpanTemplateLisan;
use App\Actions\Lisan\SusunKelompok;
use App\Actions\Lisan\SusunPengujiOtomatis;
use App\Actions\Lisan\SusunRotasi;
use App\Actions\Lisan\UbahGiliran;
use App\Actions\Ujian\AturHonor;
use App\Actions\Ujian\AturRuangEvent;
use App\Actions\Ujian\AturUjianTulis;
use App\Actions\Ujian\CatatInsiden;
use App\Actions\Ujian\CatatPresensiTulis;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\IsiTugasOtomatis;
use App\Actions\Ujian\SiapkanAmplop;
use App\Actions\Ujian\SimpanEvent;
use App\Actions\Ujian\SimpanKepanitiaan;
use App\Actions\Ujian\SimpanNilaiTulis;
use App\Actions\Ujian\SimpanPengawas;
use App\Actions\Ujian\SimpanTugas;
use App\Actions\Ujian\SusunJadwalOtomatis;
use App\Actions\Ujian\SusunPengawasOtomatis;
use App\Actions\Ujian\TempatkanPeserta;
use App\Actions\Ujian\UbahStatusEvent;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Pegawai;
use App\Models\Ruang;
use App\Models\UjianEvent;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPenguji;
use App\Models\UjianLisanPos;
use App\Models\UjianRuangSesi;
use App\Models\UjianTulisJadwal;
use App\Models\Unit;
use App\Queries\Ujian\PetugasUjian;
use App\Queries\Ujian\RosterRuang;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data demo ujian tulis & lisan (Tahap 12C-2): event Tahriri kelas 2 yang sedang berlangsung (jadwal & pengawas hasil
 * generator, kursi, amplop, panitia, presensi + nilai hari pertama, satu insiden) dan event Syafahi kelas 3 (template
 * berbahasa Arab, pos putra/putri, kelompok, rotasi, penguji, layar ruang tunggu, sebagian giliran sudah dinilai),
 * ditambah pembagian tugas dan tarif honor. Waktu relatif terhadap saat seeder dijalankan. Lewat Action; idempoten.
 */
class DemoUjianSeeder extends Seeder
{
    public const TULIS = 'PAS Tahriri Ganjil 2026/2027';

    public const LISAN = 'Ujian Syafahi Ganjil 2026/2027';

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;

        if (UjianEvent::query()->withoutGlobalScopes()->where('nama', self::TULIS)->exists()) {
            $this->command?->info('Data demo ujian tulis & lisan sudah ada, dilewati.');

            return;
        }

        $mulai = microtime(true);
        DB::transaction(function (): void {
            $tmi = Unit::query()->where('kode', 'TMI')->firstOrFail();
            $kini = CarbonImmutable::now()->startOfMinute();
            // Lisan lebih dulu supaya pembagi pengawas tulis menghindari penguji yang sedang menguji.
            $this->lisan($tmi, $kini);
            $this->tulis($tmi, $kini);
        });
        $this->command?->info(sprintf('Data demo ujian tulis & lisan siap dalam %.1f detik.', microtime(true) - $mulai));
    }

    private function tulis(Unit $tmi, CarbonImmutable $kini): void
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->where('unit_id', $tmi->id)->whereIn('nama', ['2A', '2B'])->orderBy('nama')->get();
        $e = $this->event($tmi, $kelas, self::TULIS, 'tulis', $kini->subDay(), $kini->addDays(5));
        $this->jalankan(AturUjianTulis::class, ['ujian_event_id' => $e, 'slot' => [['mulai' => '07:30', 'selesai' => '09:00'], ['mulai' => '10:00', 'selesai' => '11:30']],
            'maks_sesi_hari' => 2, 'pengawas_per_ruang' => 1, 'cadangan_per_sesi' => 1, 'mapel_nonaktif' => [], 'pola_kursi' => 'silang_kelas']);
        $ruang = Ruang::query()->withoutGlobalScopes()->whereIn('nama', ['Ruang TMI 2A', 'Ruang TMI 2B', 'Ruang TMI 3A'])->orderBy('nama')->pluck('id');
        $this->jalankan(AturRuangEvent::class, ['ujian_event_id' => $e, 'ruang' => $ruang->map(fn (int $r): array => ['ruang_id' => $r, 'baris' => 5, 'kolom' => 4])->all()]);
        $this->jalankan(DaftarkanPesertaEvent::class, ['ujian_event_id' => $e]);
        $this->jalankan(TempatkanPeserta::class, ['ujian_event_id' => $e]);
        $this->jalankan(SusunJadwalOtomatis::class, ['ujian_event_id' => $e]);
        // Akun demo wali-kelas@ mengawas satu ruang hari ini (atau hari ujian berikutnya), supaya Mode Pengawas bisa dicoba.
        $wali = $this->pegawai('wali-kelas@nuqth.test');
        $hindari = SusunPengawasOtomatis::pengampuPerRuang(UjianEvent::query()->findOrFail($e));
        $rs = UjianRuangSesi::query()->where('ujian_event_id', $e)->whereDate('tanggal', '>=', $kini->toDateString())->orderBy('tanggal')->orderBy('sesi_ke')->orderBy('id')->get()
            ->first(fn (UjianRuangSesi $r): bool => ! in_array($wali, $hindari[$r->id] ?? [], true)
                && collect(PetugasUjian::sibuk($r->tanggal->toDateString(), $r->tanggal->toDateString()))
                    ->doesntContain(fn (array $x): bool => $x['orang'] === 'p'.$wali && $x['mulai'] < $r->selesai && $x['selesai'] > $r->mulai));
        if ($rs !== null) {
            $this->jalankan(SimpanPengawas::class, ['ujian_event_id' => $e, 'tanggal' => $rs->tanggal->toDateString(), 'sesi_ke' => $rs->sesi_ke,
                'ujian_ruang_sesi_id' => $rs->id, 'pegawai_ids' => [$wali]]);
        }
        $this->jalankan(SusunPengawasOtomatis::class, ['ujian_event_id' => $e]);
        $this->jalankan(SiapkanAmplop::class, ['ujian_event_id' => $e]);
        $this->jalankan(SimpanKepanitiaan::class, ['ujian_event_id' => $e, 'panitia' => [
            ['pegawai_id' => $this->pegawai('ustadz-04@nuqth.test'), 'jabatan' => 'Ketua', 'seksi' => 'Inti'],
            ['pegawai_id' => $this->pegawai('ustadz@nuqth.test'), 'jabatan' => 'Sekretaris', 'seksi' => 'Inti'],
            ['pegawai_id' => $this->pegawai('ustadz-03@nuqth.test'), 'jabatan' => 'Anggota', 'seksi' => 'Naskah & penggandaan'],
        ]]);
        $this->jalankan(UbahStatusEvent::class, ['ujian_event_id' => $e, 'status' => 'persiapan']);
        $this->jalankan(UbahStatusEvent::class, ['ujian_event_id' => $e, 'status' => 'berlangsung']);

        // Hari pertama (kemarin): presensi lengkap satu izin, lalu nilai mapel pertama diisi.
        $kemarin = UjianRuangSesi::query()->where('ujian_event_id', $e)->whereDate('tanggal', $kini->subDay()->toDateString())->with('ruang')->get();
        foreach ($kemarin as $i => $rs) {
            $this->jalankan(CatatPresensiTulis::class, ['ujian_ruang_sesi_id' => $rs->id, 'entri' => array_map(fn (array $p, int $n): array => [
                'klien_uuid' => (string) Str::uuid(), 'peserta_id' => $p['id'], 'kehadiran' => $i === 0 && $n === 0 ? 'izin' : 'hadir', 'pada' => $rs->mulai->copy()->subMinutes(10)->toDateTimeString(),
            ], RosterRuang::peserta($rs), array_keys(RosterRuang::peserta($rs)))]);
        }

        $jadwal = UjianTulisJadwal::query()->where('ujian_event_id', $e)->whereDate('tanggal', $kini->subDay()->toDateString())->orderBy('mulai')->with('hasil')->first();
        if ($jadwal !== null) {
            $this->jalankan(SimpanNilaiTulis::class, ['ujian_tulis_jadwal_id' => $jadwal->id, 'nilai' => $jadwal->hasil->where('kehadiran.value', 'hadir')
                ->values()->map(fn ($h, int $n): array => ['ujian_event_peserta_id' => $h->ujian_event_peserta_id, 'nilai' => 55 + ($n * 7) % 43])->all()]);
        }

        if ($rs = $kemarin->first()) {
            $this->jalankan(CatatInsiden::class, ['ujian_event_id' => $e, 'ujian_ruang_sesi_id' => $rs->id, 'jenis' => 'kesehatan', 'tingkat' => 'ringan',
                'kronologi' => 'Satu peserta pusing pada menit ke-40, diantar ke UKS lalu kembali melanjutkan.', 'tindakan' => 'Waktu pengerjaan diganti 10 menit.', 'selesai' => true]);
        }

        foreach ([['Konsumsi', 2], ['Keamanan & ketertiban', 1]] as [$nama, $n]) {
            $this->jalankan(SimpanTugas::class, ['ujian_event_id' => $e, 'nama' => $nama, 'kebutuhan' => [$kini->toDateString() => $n, $kini->addDay()->toDateString() => $n]]);
        }
        $this->jalankan(IsiTugasOtomatis::class, ['ujian_event_id' => $e]);
        $this->jalankan(AturHonor::class, ['ujian_event_id' => $e, 'tarif' => ['pengawas' => 40000, 'cadangan' => 20000, 'penyusun' => 75000, 'penelaah' => 50000,
            'korektor' => 1500, 'panitia' => 150000, 'petugas' => 25000], 'rab_lain' => [
                ['uraian' => 'Penggandaan naskah', 'volume' => 900, 'satuan' => 'lembar', 'harga' => 300],
                ['uraian' => 'Konsumsi panitia & pengawas', 'volume' => 60, 'satuan' => 'kotak', 'harga' => 15000],
            ]]);
    }

    private function lisan(Unit $tmi, CarbonImmutable $kini): void
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->where('unit_id', $tmi->id)->whereIn('nama', ['3A', '3B'])->orderBy('nama')->get();
        $e = $this->event($tmi, $kelas, self::LISAN, 'lisan', $kini, $kini->addDay());
        $this->jalankan(DaftarkanPesertaEvent::class, ['ujian_event_id' => $e]);
        $tpl = $this->jalankan(SimpanTemplateLisan::class, ['unit_id' => $tmi->id, 'nama' => 'Syafahi Bahasa Arab', 'bahasa' => 'ar', 'skala_min' => 3, 'skala_maks' => 8,
            'aspek' => [['kode' => 'fasahah', 'nama' => 'Kefasihan', 'nama_arab' => 'الفصاحة'], ['kode' => 'qawaid', 'nama' => 'Ketepatan kaidah', 'nama_arab' => 'القواعد'],
                ['kode' => 'fahm', 'nama' => 'Pemahaman', 'nama_arab' => 'الفهم']],
            'predikat' => [['min' => 0, 'nama' => 'Kurang', 'nama_arab' => 'ناقص'], ['min' => 5.5, 'nama' => 'Cukup', 'nama_arab' => 'مقبول'],
                ['min' => 6.5, 'nama' => 'Baik', 'nama_arab' => 'جيد'], ['min' => 7.5, 'nama' => 'Mumtaz', 'nama_arab' => 'ممتاز']]])->data['id'];
        $this->jalankan(AturUjianLisan::class, ['ujian_event_id' => $e, 'hari' => [$kini->toDateString(), $kini->addDay()->toDateString()], 'jeda_menit' => 5,
            'slot' => [['mulai' => '07:30', 'selesai' => '09:30'], ['mulai' => '10:00', 'selesai' => '12:00']]]);
        $ruang = Ruang::query()->withoutGlobalScopes()->whereIn('nama', ['Ruang TMI 3B', 'Ruang 3 Int A', 'Ruang 6 Int A', 'Ruang 1 Int A'])->orderBy('nama')->pluck('id')->all();
        $mapel = Mapel::query()->withoutGlobalScopes()->where('unit_id', $tmi->id)->whereNull('deleted_at')->whereIn('kode', ['ARB', 'HDS'])->pluck('id', 'kode');

        foreach (['ARB', 'HDS'] as $m => $kode) {
            foreach (['L', 'P'] as $j => $jk) {
                $this->jalankan(SimpanPosLisan::class, ['ujian_event_id' => $e, 'mapel_id' => $mapel[$kode], 'jk' => $jk, 'ruang_id' => $ruang[$m * 2 + $j] ?? null,
                    'maks_penguji' => 2, 'menit' => 8, 'per_giliran' => 1, 'ujian_lisan_template_id' => $tpl]);
            }
        }

        $this->jalankan(SusunKelompok::class, ['ujian_event_id' => $e, 'ukuran' => 10]);
        $this->jalankan(SusunRotasi::class, ['ujian_event_id' => $e]);
        // Akun demo ustadz@ menjadi ketua pos pertama pada hari lisan kedua (tanpa CBT), supaya Mode Penguji bisa dicoba.
        $posA = UjianLisanPos::query()->where('ujian_event_id', $e)->orderBy('kode')->firstOrFail();
        $this->jalankan(SimpanPenguji::class, ['ujian_event_id' => $e, 'ujian_lisan_pos_id' => $posA->id, 'tanggal' => $kini->addDay()->toDateString(),
            'peran' => 'ketua', 'pegawai_id' => $this->pegawai('ustadz@nuqth.test')]);
        $this->jalankan(SusunPengujiOtomatis::class, ['ujian_event_id' => $e]);
        $this->jalankan(UbahStatusEvent::class, ['ujian_event_id' => $e, 'status' => 'persiapan']);
        $this->jalankan(UbahStatusEvent::class, ['ujian_event_id' => $e, 'status' => 'berlangsung']);
        $this->jalankan(PutarTokenLayar::class, ['ujian_event_id' => $e]);

        // Majelis pertama hari ini: tiga giliran awal sudah dinilai ketua, sisanya menunggu.
        $majelis = UjianLisanMajelis::query()->where('ujian_event_id', $e)->whereDate('tanggal', $kini->toDateString())->orderBy('mulai')->orderBy('ujian_lisan_pos_id')
            ->with(['giliran' => fn ($q) => $q->orderBy('posisi')])->firstOrFail();
        $ketua = UjianLisanPenguji::query()->where('ujian_lisan_pos_id', $majelis->ujian_lisan_pos_id)->whereDate('tanggal', $kini->toDateString())
            ->where('peran', 'ketua')->with('pegawai.user')->firstOrFail();
        $penguji = Actor::fromUser($ketua->pegawai->user, Channel::System);

        foreach ($majelis->giliran->take(3) as $n => $g) {
            $this->jalankan(UbahGiliran::class, ['ujian_lisan_giliran_id' => $g->id, 'aksi' => 'masuk'], $penguji);
            $this->jalankan(SimpanNilaiLisan::class, ['ujian_lisan_giliran_id' => $g->id, 'nilai' => ['fasahah' => 6 + $n * 0.5, 'qawaid' => 7, 'fahm' => 5.5 + $n]], $penguji);
            $this->jalankan(UbahGiliran::class, ['ujian_lisan_giliran_id' => $g->id, 'aksi' => 'selesai'], $penguji);
        }
    }

    /** @param  Collection<int, Kelas>  $kelas */
    private function event(Unit $unit, $kelas, string $nama, string $moda, CarbonImmutable $mulai, CarbonImmutable $selesai): int
    {
        return $this->jalankan(SimpanEvent::class, [
            'unit_id' => $unit->id, 'tahun_ajaran_id' => $kelas->first()->tahun_ajaran_id, 'semester' => 1, 'jenis_ujian' => 'PAS', 'nama' => $nama, 'moda_utama' => $moda,
            'jalur' => 'pondok_tmi', 'termasuk_minggu' => true, 'tanggal_mulai' => $mulai->toDateString(), 'tanggal_selesai' => $selesai->toDateString(), 'kelas_ids' => $kelas->pluck('id')->all(),
        ])->data['id'];
    }

    private function pegawai(string $email): int
    {
        return (int) Pegawai::query()->withoutGlobalScopes()->whereHas('user', fn ($q) => $q->where('email', $email))->value('id');
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(string $action, array $input, ?Actor $sebagai = null): ActionResult
    {
        $hasil = $this->runner->run(app($action), $sebagai ?? Actor::system(), $input);

        return $hasil->isOk() ? $hasil : throw new RuntimeException("DemoUjianSeeder: {$action} gagal — {$hasil->message}");
    }
}
