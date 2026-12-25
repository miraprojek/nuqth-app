<?php

namespace App\Console\Commands;

use App\Integrations\Ai\PabrikPenyedia;
use App\Models\User;
use App\Support\Cadangan\ArsipCadangan;
use App\Support\Peran;
use App\Support\Sistem\Detak;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pemeriksaan kesiapan production (D-241). Hanya membaca. Keluar dengan kode 1 bila ada syarat wajib yang gagal,
 * sehingga skrip deploy bisa berhenti.
 */
final class PondokPeriksa extends Command
{
    private const LULUS = 'lulus';

    private const GAGAL = 'gagal';

    private const PERINGATAN = 'peringatan';

    protected $signature = 'pondok:periksa';

    protected $description = 'Periksa kesiapan konfigurasi production (kode keluar 1 bila ada yang gagal)';

    /** @var list<array{string, string, string}> */
    private array $hasil = [];

    public function handle(): int
    {
        $this->wajib('Lingkungan', app()->isProduction(), 'APP_ENV harus production.');
        $this->wajib('Mode debug', ! config('app.debug'), 'APP_DEBUG harus false; halaman galat bisa membocorkan rahasia.');
        $this->wajib('Kunci aplikasi', filled(config('app.key')), 'APP_KEY kosong. Jalankan php artisan key:generate, lalu simpan salinannya di luar server.');
        $this->wajib('Alamat HTTPS', str_starts_with((string) config('app.url'), 'https://'), 'APP_URL harus diawali https://.');
        $this->wajib('Cookie sesi', config('session.secure') === true, 'SESSION_SECURE_COOKIE harus true.');
        $this->wajib('Antrean', config('queue.default') !== 'sync', 'QUEUE_CONNECTION tidak boleh sync.');

        $db = $this->coba(fn (): bool => DB::connection()->getPdo() !== null);
        $this->wajib('Basis data', $db, 'Tidak bisa tersambung. Periksa DB_* di .env.');

        // Pengaturan AI dan akun dibaca dari basis data.
        if ($db) {
            $this->wajib('Penyedia AI', ! $this->coba(fn (): bool => in_array('fake', PabrikPenyedia::urutan(), true), true),
                'Penyedia `fake` masih dipakai. Ubah AI_URUTAN di .env dan urutan penyedia di Pengaturan AI.');
            $this->saran('2FA Super Admin', $this->coba(fn (): bool => User::role(Peran::SUPER_ADMIN)->where('status', User::STATUS_AKTIF)->whereNull('app_authentication_secret')->doesntExist()),
                'Ada Super Admin aktif yang belum memasang verifikasi dua langkah.');
        }

        $this->detak('Penjadwal', Detak::PENJADWAL, 5, 'Pasang cron `php artisan schedule:run` tiap menit.');
        $this->detak('Pekerja antrean', Detak::ANTREAN, 15, 'Periksa Supervisor (`queue:work`). Setelah deploy, tunggu sampai 5 menit.');

        foreach (['storage/app/private', 'storage/app/public', 'storage/framework', 'storage/logs', 'bootstrap/cache'] as $folder) {
            $this->wajib("Tulis {$folder}", is_writable(base_path($folder)), 'Folder tidak ada atau tidak bisa ditulis oleh pengguna PHP.');
        }

        $backup = ArsipCadangan::terbaru();
        $this->saran('Backup', $backup !== null && $backup > now()->subHours(26)->getTimestamp(), 'Belum ada backup dalam 26 jam terakhir. Jalankan php artisan cadangan:buat.');
        $this->saran('Salinan backup luar', filled(config('nuqth_cadangan.folder_luar')), 'CADANGAN_FOLDER_LUAR kosong; backup hanya ada di server ini.');
        $this->saran('Tautan berkas publik', file_exists(public_path('storage')), 'Jalankan php artisan storage:link.');
        $this->saran('Pengiriman email', ! in_array(config('mail.default'), ['log', 'array'], true), 'MAIL_MAILER belum mengirim email; kode masuk dan lupa sandi tidak akan sampai.');

        $this->table(['Pemeriksaan', 'Hasil', 'Keterangan'], array_map(fn (array $h): array => [
            $h[0], ['lulus' => '✓ lulus', 'gagal' => '✗ GAGAL', 'peringatan' => '! peringatan'][$h[1]], $h[2],
        ], $this->hasil));

        $gagal = count(array_filter($this->hasil, fn (array $h): bool => $h[1] === self::GAGAL));

        if ($gagal > 0) {
            $this->error("{$gagal} pemeriksaan gagal. Aplikasi belum siap untuk production.");

            return self::FAILURE;
        }

        $this->info('Semua pemeriksaan wajib lulus.');

        return self::SUCCESS;
    }

    private function wajib(string $nama, bool $lulus, string $solusi): void
    {
        $this->hasil[] = [$nama, $lulus ? self::LULUS : self::GAGAL, $lulus ? '' : $solusi];
    }

    private function saran(string $nama, bool $lulus, string $solusi): void
    {
        $this->hasil[] = [$nama, $lulus ? self::LULUS : self::PERINGATAN, $lulus ? '' : $solusi];
    }

    private function detak(string $nama, string $kunci, int $maksMenit, string $solusi): void
    {
        $terakhir = null;
        $this->coba(function () use (&$terakhir, $kunci): bool {
            $terakhir = Detak::terakhir($kunci);

            return true;
        });

        $this->wajib($nama, $terakhir !== null && $terakhir->gt(now()->subMinutes($maksMenit)),
            ($terakhir === null ? 'Belum pernah terdeteksi. ' : 'Terakhir hidup '.$terakhir->format('d/m/Y H:i').'. ').$solusi);
    }

    /** Tabel yang belum ada atau koneksi putus dianggap `$bilaGalat`, bukan menghentikan pemeriksaan lain. */
    private function coba(callable $periksa, bool $bilaGalat = false): bool
    {
        try {
            return $periksa();
        } catch (Throwable) {
            return $bilaGalat;
        }
    }
}
