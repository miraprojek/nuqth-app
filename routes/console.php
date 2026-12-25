<?php

use App\Actions\Absensi\HapusFotoBuktiKedaluwarsa;
use App\Actions\Akademik\Ujian\SelesaikanUjian;
use App\Actions\Cbt\KumpulkanUjian;
use App\Actions\Keuangan\SusutkanAsetBulanan;
use App\Actions\Mutu\PerbaruiRaporPondok;
use App\Actions\Sarpras\Bel\ProsesBelTerjadwal;
use App\Actions\Sistem\KirimPengingatTagihan;
use App\Actions\Sistem\KirimRingkasanKebiasaan;
use App\Actions\Sistem\TayangkanPengumumanTerjadwal;
use App\Actions\Ujian\IngatkanTenggatNaskah;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Jobs\DetakAntrean;
use App\Jobs\KirimWebhook;
use App\Models\AgentAksi;
use App\Models\AgentIdempotensi;
use App\Models\AgentLogSesi;
use App\Models\TokenApi;
use App\Models\WebhookKiriman;
use App\Support\Notifikasi\PengirimOutbox;
use App\Support\Notifikasi\WebPush;
use App\Support\Publik\Demo\PembuatAsetDemo;
use App\Support\Sistem\Detak;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Fase 3B: hapus foto bukti absen lokasi setelah masa retensi (minimisasi data, UU PDP).
Artisan::command('absensi:hapus-foto-bukti', function () {
    $hasil = app(ActionRunner::class)->run(app(HapusFotoBuktiKedaluwarsa::class), Actor::system());
    $this->info((string) $hasil->message);
})->purpose('Hapus berkas foto bukti absen lokasi yang melewati masa retensi');

Schedule::command('absensi:hapus-foto-bukti')->dailyAt('02:30');

// Fase 4: kumpulkan otomatis jawaban CBT peserta yang waktunya habis tetapi tidak menekan "Selesai".
Artisan::command('cbt:kumpulkan-kedaluwarsa', function () {
    $runner = app(ActionRunner::class);
    $jumlah = 0;

    foreach (SelesaikanUjian::kedaluwarsa() as $id) {
        $hasil = $runner->run(app(SelesaikanUjian::class), Actor::system(), ['peserta_id' => $id, 'alasan' => 'waktu_habis']);
        $jumlah += $hasil->isOk() ? 1 : 0;
    }

    $this->info("{$jumlah} pengerjaan CBT dikumpulkan otomatis.");
})->purpose('Kumpulkan & nilai otomatis pengerjaan CBT yang melewati batas waktu');

Schedule::command('cbt:kumpulkan-kedaluwarsa')->everyMinute()->withoutOverlapping();

// Tahap 12C-1: tutup & nilai sesi CBT mesin baru yang lewat deadline + 120 detik.
Artisan::command('cbt:tutup-sesi', function () {
    $runner = app(ActionRunner::class);
    $ids = KumpulkanUjian::kedaluwarsa();

    foreach ($ids as $id) {
        $runner->run(app(KumpulkanUjian::class), Actor::system(), ['peserta_id' => $id]);
    }

    $this->info("{$ids->count()} sesi CBT ditutup otomatis.");
})->purpose('Tutup & nilai sesi CBT yang melewati batas waktu + masa tenggang');

Schedule::command('cbt:tutup-sesi')->everyFiveMinutes()->withoutOverlapping();

// Fase 7: penyusutan aset tetap otomatis (D-086) — tanggal 1 untuk bulan sebelumnya, sebelum tutup buku.
Artisan::command('keuangan:susutkan {tahun?} {bulan?}', function (?string $tahun = null, ?string $bulan = null) {
    $hasil = app(ActionRunner::class)->run(app(SusutkanAsetBulanan::class), Actor::system(), array_filter(['tahun' => $tahun, 'bulan' => $bulan]));
    $this->info((string) $hasil->message);
})->purpose('Susutkan aset tetap untuk satu bulan (bawaan: bulan lalu)');

Schedule::command('keuangan:susutkan')->monthlyOn(1, '01:30');

// Fase 8: mesin notifikasi (D-093). Outbox dikirim setelah commit lewat job; penjadwal ini jaring pengaman
// untuk baris tertunda (jam tenang, retry eksponensial, rate limit perangkat).
Artisan::command('notifikasi:proses', function (PengirimOutbox $pengirim) {
    $h = $pengirim->proses();
    $this->info("Terkirim {$h['terkirim']}, gagal {$h['gagal']}, ditunda {$h['ditunda']}.");
})->purpose('Kirim antrean notifikasi (WA/Push/Email/In-App) yang jatuh tempo');

Schedule::command('notifikasi:proses')->everyMinute()->withoutOverlapping();

Artisan::command('notifikasi:vapid', function () {
    $kunci = WebPush::buatKunci();
    $this->line('Tambahkan ke .env (kunci privat jangan dibagikan):');
    $this->line('VAPID_PUBLIC_KEY='.$kunci['public']);
    $this->line('VAPID_PRIVATE_KEY='.$kunci['private']);
})->purpose('Buat pasangan kunci VAPID untuk Web Push');

Artisan::command('notifikasi:pengingat-tagihan {tanggal?}', function (?string $tanggal = null) {
    $hasil = app(ActionRunner::class)->run(app(KirimPengingatTagihan::class), Actor::system(), array_filter(['tanggal' => $tanggal]));
    $this->info((string) $hasil->message);
})->purpose('Pengingat tagihan H-3, jatuh tempo, dan H+7 ke wali');

Schedule::command('notifikasi:pengingat-tagihan')->dailyAt('08:00');

Artisan::command('ujian:pengingat-naskah {tanggal?}', function (?string $tanggal = null) {
    $hasil = app(ActionRunner::class)->run(app(IngatkanTenggatNaskah::class), Actor::system(), array_filter(['tanggal' => $tanggal]));
    $this->info((string) $hasil->message);
})->purpose('Pengingat tenggat naskah ujian H-3, H-1, dan sesudah lewat tenggat (Tahap 12C-2)');

Schedule::command('ujian:pengingat-naskah')->dailyAt('07:00');

Artisan::command('notifikasi:kebiasaan {tanggal?}', function (?string $tanggal = null) {
    $hasil = app(ActionRunner::class)->run(app(KirimRingkasanKebiasaan::class), Actor::system(), array_filter(['tanggal' => $tanggal]));
    $this->info((string) $hasil->message);
})->purpose('Ringkasan 7 kebiasaan harian ke wali');

Schedule::command('notifikasi:kebiasaan')->dailyAt('18:30');

Artisan::command('pengumuman:tayangkan', function () {
    $hasil = app(ActionRunner::class)->run(app(TayangkanPengumumanTerjadwal::class), Actor::system());
    $this->info((string) $hasil->message);
})->purpose('Tayangkan pengumuman terjadwal & turunkan yang kedaluwarsa');

Schedule::command('pengumuman:tayangkan')->everyMinute()->withoutOverlapping();

// Fase 8: bel digital — dicatat tiap menit; Layar Bel juga memicu saat polling (cadangan bila cron mati).
Artisan::command('bel:proses', function () {
    $hasil = app(ActionRunner::class)->run(app(ProsesBelTerjadwal::class), Actor::system());
    $this->info((string) $hasil->message);
})->purpose('Catat bel terjadwal yang jatuh tempo');

Schedule::command('bel:proses')->everyMinute()->withoutOverlapping();

// Fase 9: Rapor Pondok — hitung ulang & simpan snapshot harian (tren Evaluasi Mudir), cache untuk cakupan "semua".
Artisan::command('mutu:rapor-pondok', function () {
    $hasil = app(ActionRunner::class)->run(app(PerbaruiRaporPondok::class), Actor::system());
    $this->info((string) $hasil->message);
})->purpose('Hitung ulang Rapor Pondok & simpan snapshot harian');

Schedule::command('mutu:rapor-pondok')->dailyAt('05:00');

// Fase 10: aset lokal Portal Publik (foto pemilik di resources/aset-publik/sumber/ atau ilustrasi GD sementara, awan, ikon PWA).
Artisan::command('publik:aset-demo {--paksa : Buat ulang semua berkas walau sudah ada}', function () {
    $pembuat = PembuatAsetDemo::bawaan();
    $hasil = $pembuat->jalankan((bool) $this->option('paksa'));
    foreach ($pembuat->log as $baris) {
        $this->line('  '.$baris);
    }
    $this->info(count($hasil['foto']).' foto & '.count($hasil['awan']).' lapis awan siap di public/images/publik/.');
})->purpose('Siapkan aset demo/cadangan Portal Publik (tanpa URL eksternal)');

Artisan::command('webhook:proses', function () {
    $ids = WebhookKiriman::query()->where('status', WebhookKiriman::MENUNGGU)
        ->where('jadwal_kirim', '<=', now())->orderBy('id')->limit(200)->pluck('id');
    foreach ($ids as $id) {
        KirimWebhook::dispatch((int) $id);
    }
    $this->info($ids->count().' kiriman webhook diproses.');
})->purpose('Kirim/coba ulang webhook keluar yang jatuh waktu (D-123)');

Schedule::command('webhook:proses')->everyMinute()->withoutOverlapping();

Artisan::command('api:bersihkan', function () {
    $idem = DB::table('api_idempotensi')->where('kedaluwarsa_pada', '<', now())->delete();
    $kiriman = WebhookKiriman::query()->where('status', '!=', WebhookKiriman::MENUNGGU)
        ->where('created_at', '<', now()->subDays(30))->delete();
    $token = TokenApi::query()->where('expires_at', '<', now()->subDays(30))->delete();
    $this->info("Idempotensi {$idem}, kiriman webhook {$kiriman}, token kedaluwarsa > 30 hari {$token} dibersihkan.");
})->purpose('Hapus kunci idempotensi kedaluwarsa, riwayat webhook > 30 hari, token kedaluwarsa > 30 hari');

Schedule::command('api:bersihkan')->dailyAt('03:15');

Artisan::command('agent:kedaluwarsa', function () {
    $n = AgentAksi::query()->where('status', AgentAksi::MENUNGGU)->where('kedaluwarsa_pada', '<', now())->update(['status' => AgentAksi::KEDALUWARSA]);
    $this->info("{$n} pengajuan AI agent kedaluwarsa.");
})->purpose('Tandai pengajuan R2 AI agent yang melewati 72 jam sebagai kedaluwarsa (D-127)');

Schedule::command('agent:kedaluwarsa')->hourly();

Artisan::command('agent:bersihkan', function () {
    $idem = AgentIdempotensi::query()->where('kedaluwarsa_pada', '<', now())->delete();
    $log = AgentLogSesi::query()->where('created_at', '<', now()->subYear())->delete();
    $this->info("Idempotensi agent {$idem}, log sesi > 1 tahun {$log} dibersihkan.");
})->purpose('Hapus kunci idempotensi agent kedaluwarsa dan log sesi agent > 1 tahun');

Schedule::command('agent:bersihkan')->dailyAt('03:20');

// Tahap 13B: tanda hidup untuk `pondok:periksa` (D-241).
Schedule::call(fn () => Detak::catat(Detak::PENJADWAL))->everyMinute()->name('detak-penjadwal');
Schedule::job(new DetakAntrean)->everyFiveMinutes();

// Tahap 13B: backup terenkripsi (D-243). Hanya di production supaya laptop pengembang tidak menumpuk arsip.
Schedule::command('cadangan:buat --jenis=harian')->dailyAt('01:00')->environments(['production'])->withoutOverlapping();
Schedule::command('cadangan:buat --jenis=mingguan')->weeklyOn(0, '02:00')->environments(['production'])->withoutOverlapping();
