<?php

namespace Database\Seeders;

use App\Actions\Action;
use App\Actions\Akun\BuatAkun;
use App\Actions\Bk\CatatPrestasi;
use App\Actions\Kepribadian\SimpanLaporanKepribadian;
use App\Actions\Kepribadian\TerbitkanLaporanKepribadian;
use App\Actions\Tahfidz\SimpanAudioSetoran;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\Semester;
use App\Models\Alumni;
use App\Models\DokumenVerifikasi;
use App\Models\LaporanKepribadian;
use App\Models\PotensiProfil;
use App\Models\Santri;
use App\Models\SetoranHafalan;
use App\Models\User;
use App\Support\Tahfidz\BerkasAudio;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data demo Tahap 12E-3: tiga rekaman setoran (nada WAV buatan, bukan suara orang), satu Laporan Kepribadian terbit dengan KM, EQ, dan SQ,
 * satu draf, dan satu laporan lama milik lulusan yang diunduh dari Brankas (akun alumni-tmi@nuqth.test). Semua data fiktif. Idempoten: berhenti bila laporan sudah ada.
 */
class Demo12e3Seeder extends Seeder
{
    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;
        // Dua profil yang disetujui BK oleh Demo12e2Seeder; yang pertama anak kedua akun wali-santri@nuqth.test.
        $santri = Santri::query()->withoutGlobalScopes()->whereIn('id', PotensiProfil::query()->withoutGlobalScopes()->where('status', 'DISETUJUI_BK')->select('santri_id'))->orderBy('id')->limit(2)->get();

        if ($santri->count() < 2 || LaporanKepribadian::query()->withoutGlobalScopes()->exists()) {
            return;
        }

        DB::transaction(function () use ($santri): void {
            [$terbit, $draf] = [$santri[0], $santri[1]];

            foreach (SetoranHafalan::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('santri_id', $terbit->id)->latest('tanggal')->latest('id')->limit(2)->get()
                ->concat(SetoranHafalan::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('santri_id', $draf->id)->latest('tanggal')->latest('id')->limit(1)->get()) as $i => $s) {
                $path = BerkasAudio::FOLDER.'/demo-'.Str::random(16);
                Storage::disk('local')->put($path, self::wav(3 + $i, [440, 523, 587][$i]));
                $this->jalankan(SimpanAudioSetoran::class, ['setoran_id' => $s->id, 'path' => $path, 'durasi_detik' => 3 + $i]);
            }

            foreach ([
                ['judul' => 'Musabaqah Hifzhil Qur\'an 1 Juz', 'bidang' => 'tahfidz', 'tingkat' => 'kabupaten', 'peringkat' => 'Juara 2', 'penyelenggara' => 'LPTQ Kabupaten (demo)', 'tanggal' => today()->subDays(45)->toDateString()],
                ['judul' => 'Lomba Pidato Bahasa Arab Antarkelas', 'bidang' => 'bahasa', 'tingkat' => 'pondok', 'peringkat' => 'Juara 1', 'penyelenggara' => 'Bagian Bahasa', 'tanggal' => today()->subDays(20)->toDateString()],
            ] as $p) {
                $this->jalankan(CatatPrestasi::class, ['santri_id' => $terbit->id, ...$p]);
            }

            $kunci = ['kelas_id' => $terbit->kelas_id, 'semester' => Semester::Ganjil->value];
            $this->jalankan(SimpanLaporanKepribadian::class, [...$kunci, 'santri_id' => $terbit->id,
                'catatan_musyrif' => 'Ananda bangun sebelum subuh tanpa dibangunkan, menjaga kebersihan kamar, dan ringan membantu temannya.',
                'catatan_wali_kelas' => 'Ananda tekun dan santun. Semester depan, beranikan diri bertanya ketika pelajaran belum jelas.',
                'amanah' => 'Anggota bagian bahasa; piket kebersihan kamar.', 'catatan_talenta' => 'Berbakat berbicara di depan umum. Disarankan ikut latihan pidato tiga bahasa.']);
            $this->jalankan(TerbitkanLaporanKepribadian::class, [...$kunci, 'santri_id' => $terbit->id]);
            $this->jalankan(SimpanLaporanKepribadian::class, [...$kunci, 'santri_id' => $draf->id, 'catatan_musyrif' => 'Ananda mudah bergaul. Perlu diingatkan soal waktu tidur.']);
            $this->alumni();
        });

        $this->command?->info('Contoh QR KPR.: '.DokumenVerifikasi::query()->withoutGlobalScopes()->where('kode', 'like', 'KPR.%')->orderBy('id')->value('kode'));
    }

    /** Lulusan dengan akun Portal dan satu laporan semester terakhirnya. */
    private function alumni(): void
    {
        $a = Alumni::query()->whereNotNull('santri_id')->whereNull('user_id')->orderBy('id')->first();
        $riwayat = $a === null ? null : DB::table('kelas_santri as ks')->join('kelas as k', 'k.id', '=', 'ks.kelas_id')->join('santri as s', 's.id', '=', 'ks.santri_id')
            ->whereColumn('k.unit_id', 's.unit_id')->where('ks.santri_id', $a->santri_id)->orderByDesc('ks.mulai')->first(['k.id', 'k.unit_id', 'k.tahun_ajaran_id']);

        if ($a === null || $riwayat === null) {
            return;
        }

        $this->jalankan(BuatAkun::class, ['name' => $a->nama, 'email' => 'alumni-tmi@nuqth.test', 'password' => (string) config('nuqth.demo.admin_password'), 'roles' => ['alumni'], 'units' => [$riwayat->unit_id], 'wajib_ganti_sandi' => false]);
        $akun = ['user_id' => User::query()->where('email', 'alumni-tmi@nuqth.test')->sole()->id];
        // Sama seperti AktifkanAkunAlumni: akun ditautkan ke data alumni dan data santrinya, supaya Brankas terisi.
        $a->forceFill($akun)->save();
        Santri::query()->withoutGlobalScopes()->whereKey($a->santri_id)->update($akun);
        // Lulusan bukan anggota rombel aktif, jadi barisnya dibuat langsung, bukan lewat SimpanLaporanKepribadian.
        LaporanKepribadian::query()->create(['unit_id' => $riwayat->unit_id, 'santri_id' => $a->santri_id, 'tahun_ajaran_id' => $riwayat->tahun_ajaran_id, 'semester' => Semester::Genap, 'kelas_id' => $riwayat->id,
            'catatan_wali_kelas' => 'Ananda menutup masa belajarnya dengan baik. Teruslah menjaga hafalan dan adab.', 'amanah' => 'Ketua bagian pengajaran.']);
        $this->jalankan(TerbitkanLaporanKepribadian::class, ['kelas_id' => $riwayat->id, 'semester' => Semester::Genap->value, 'santri_id' => $a->santri_id]);
    }

    /** Nada sinus PCM 8-bit mono 8 kHz. */
    private static function wav(int $detik, int $hertz): string
    {
        $n = 8000 * $detik;
        $isi = '';

        for ($i = 0; $i < $n; $i++) {
            $isi .= chr(128 + (int) round(40 * sin(2 * M_PI * $hertz * $i / 8000)));
        }

        return 'RIFF'.pack('V', 36 + $n).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8).'data'.pack('V', $n).$isi;
    }

    /**
     * @param  class-string<Action>  $aksi
     * @param  array<string, mixed>  $input
     */
    private function jalankan(string $aksi, array $input): ActionResult
    {
        $r = $this->runner->run(app($aksi), Actor::system(), $input);

        return $r->isOk() ? $r : throw new RuntimeException("Data demo laporan kepribadian gagal: {$r->message}");
    }
}
