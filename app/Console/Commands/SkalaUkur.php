<?php

namespace App\Console\Commands;

use App\Actions\Akademik\Rapor\CetakRaporKelas;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\StatusCetak;
use App\Models\RaporCetak;
use App\Models\User;
use App\Support\Skala\PenjagaSkala;
use App\Support\Skala\SkenarioSkala;
use Filament\Tables\Table;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Ukur waktu, jumlah kueri, dan memori halaman utama pada data skala (D-245). Permintaan lewat kernel HTTP di proses
 * yang sama, jadi waktu boot PHP dan jaringan tidak ikut terhitung; angka ujung ke ujung ada di docs/PERFORMA.md.
 */
class SkalaUkur extends Command
{
    /** Halaman yang sangat lambat berhenti lebih cepat (minimal 3 ulangan) supaya seluruh pengukuran tetap ±1 menit. */
    private const ANGGARAN_MS = 6000;

    protected $signature = 'skala:ukur {--ulang=20 : Ulangan per halaman setelah satu pemanasan} {--hanya= : Kunci skenario, pisahkan dengan koma} {--json= : Simpan hasil dan kueri terlambat ke berkas}';

    protected $description = 'Ukur p50/p95, jumlah kueri, dan memori pada nuqth_bench';

    /** @var list<array{sql: string, ms: float}> */
    private array $kueri = [];

    private int $baris = 0;

    public function handle(): int
    {
        try {
            PenjagaSkala::pastikan();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        DB::listen(function ($q): void {
            $this->kueri[] = ['sql' => $q->toRawSql(), 'ms' => (float) $q->time];
        });

        $hanya = array_filter(explode(',', (string) $this->option('hanya')));
        $ulang = max(1, (int) $this->option('ulang'));
        $hasil = [];

        foreach (SkenarioSkala::semua() as $kunci => $s) {
            if ($hanya === [] || in_array($kunci, $hanya, true)) {
                $hasil[$kunci] = $this->ukur($s, $ulang);
            }
        }

        if ($hanya === [] || in_array('rapor', $hanya, true)) {
            $hasil['rapor'] = $this->rapor();
        }

        $this->table(['Halaman', 'p50', 'p95', 'Target', 'Ulangan', 'Kueri', 'Memori', 'Status'], array_map(fn (array $h): array => [
            $h['judul'], $this->ms($h['p50']), $this->ms($h['p95']), $this->ms($h['target']), $h['ulangan'], $h['kueri'], $h['memori'].' MB', $h['lolos'] ? 'lolos' : 'TERLEWATI',
        ], $hasil));

        if (filled($this->option('json'))) {
            file_put_contents((string) $this->option('json'), json_encode($hasil, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return in_array(false, array_column($hasil, 'lolos'), true) ? self::FAILURE : self::SUCCESS;
    }

    private function ms(float|int $ms): string
    {
        return number_format($ms, 0, ',', '.').' ms';
    }

    /**
     * @param  array{judul: string, email: string, url: string, target: int, dingin?: bool, daftar?: bool}  $s
     * @return array<string, mixed>
     */
    private function ukur(array $s, int $ulang): array
    {
        $user = User::query()->where('email', $s['email'])->firstOrFail();
        $dingin = $s['dingin'] ?? false;
        $this->minta($user, $s['url'], $dingin); // pemanasan: kompilasi view dan cache

        $waktu = [];
        memory_reset_peak_usage();

        for ($i = 0; $i < $ulang && ($i < 3 || array_sum($waktu) < self::ANGGARAN_MS); $i++) {
            $waktu[] = $this->minta($user, $s['url'], $dingin);
        }

        $memori = memory_get_peak_usage();
        $kueri = $this->kueri;
        $jumlah = (string) count($kueri);
        $tetap = true;

        if ($s['daftar'] ?? false) {
            [[$sepuluh, $sedikit], [$limaPuluh, $banyak]] = array_map(fn (int $n): array => $this->kueriPer($user, $s['url'], $n), [10, 50]);
            $tetap = $sepuluh === $limaPuluh;

            // Tanpa ini tabel yang kosong atau dimuat belakangan akan terlihat "cepat" dan "tetap".
            if ($banyak - $sedikit !== 40) {
                throw new RuntimeException("{$s['judul']}: tabel merender {$sedikit} lalu {$banyak} baris, seharusnya bertambah 40.");
            }
            $jumlah = "{$sepuluh}/{$limaPuluh}";
        }

        usort($kueri, fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);
        $p95 = SkenarioSkala::persentil($waktu, 95);

        return ['judul' => $s['judul'], 'p50' => round(SkenarioSkala::persentil($waktu, 50)), 'p95' => round($p95), 'target' => $s['target'], 'kueri' => $jumlah,
            'memori' => (int) round($memori / 1048576), 'ulangan' => count($waktu), 'lolos' => $p95 <= $s['target'] && $tetap,
            'ms_kueri' => round(array_sum(array_column($kueri, 'ms'))), 'terlambat' => array_slice($kueri, 0, 5)];
    }

    /** @return array{int, int} jumlah kueri dan baris tabel bila halaman menampilkan n baris */
    private function kueriPer(User $user, string $url, int $n): array
    {
        $this->minta($user, $url, false, $n);

        return [count($this->kueri), $this->baris];
    }

    private function minta(User $user, string $url, bool $dingin, ?int $baris = null): float
    {
        if ($dingin) {
            Cache::flush();
        }

        // Setiap permintaan mulai seperti proses baru: layanan ber-scope, sesi, dan pengguna tidak terbawa dari ulangan sebelumnya.
        app()->forgetScopedInstances();
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');

        if ($baris !== null) {
            Table::configureUsing(fn (Table $t): Table => $t->paginationPageOptions([$baris])->defaultPaginationPageOption($baris));
        }

        Auth::forgetGuards();
        // Peran wajib 2FA dialihkan ke penyiapan TOTP; rahasia ini hanya di memori, supaya middleware-nya tetap ikut terukur.
        Auth::guard('web')->setUser(User::query()->findOrFail($user->id)->forceFill(['app_authentication_secret' => 'UKURSKALAUKURSKA']));
        $permintaan = Request::create($url);
        $this->kueri = [];
        $mulai = hrtime(true);
        $jawaban = app(Kernel::class)->handle($permintaan);
        $lama = (hrtime(true) - $mulai) / 1e6;

        if ($jawaban->getStatusCode() !== 200) {
            throw new RuntimeException("{$url} menjawab {$jawaban->getStatusCode()} {$jawaban->headers->get('Location')} untuk {$user->email}.");
        }

        $this->baris = substr_count((string) $jawaban->getContent(), '<tr');
        app(Kernel::class)->terminate($permintaan, $jawaban);

        return $lama;
    }

    /**
     * Cetak rapor satu kelas lewat Action dan antrean yang sama dengan pengguna (target SPEC §17: 60 detik).
     *
     * @return array<string, mixed>
     */
    private function rapor(): array
    {
        $kelas = DB::table('rapor')->join('kelas', 'kelas.id', '=', 'rapor.kelas_id')->join('tahun_ajaran as t', 't.id', '=', 'kelas.tahun_ajaran_id')
            ->where('t.is_aktif', true)->where('rapor.status', 'terbit')->groupBy('rapor.kelas_id')->orderByRaw('COUNT(*) DESC')->value('rapor.kelas_id');
        // Sisa antrean data demo (outbox) tidak ikut terukur; basis datanya sudah dipastikan nuqth_bench.
        DB::table('jobs')->delete();
        DB::table('rapor_cetak')->where('status', 'antre')->delete();
        $cetak = app(ActionRunner::class)->run(app(CetakRaporKelas::class), Actor::system(), ['kelas_id' => $kelas, 'semester' => 1]);

        if (! $cetak->isOk()) {
            throw new RuntimeException("Cetak rapor gagal: {$cetak->message}");
        }

        memory_reset_peak_usage();
        $this->kueri = [];
        Artisan::call('queue:work', ['--once' => true, '--memory' => 1024, '--quiet' => true]);
        $r = RaporCetak::query()->findOrFail($cetak->data['rapor_cetak_id']);

        if ($r->status !== StatusCetak::Selesai) {
            throw new RuntimeException('Cetak rapor tidak selesai: '.$r->galat);
        }

        return ['judul' => "Rapor satu kelas ({$r->jumlah} santri, antrean)", 'p50' => $r->durasi_ms, 'p95' => $r->durasi_ms, 'target' => 60000, 'ulangan' => 1, 'kueri' => (string) count($this->kueri),
            'memori' => (int) round(memory_get_peak_usage() / 1048576), 'lolos' => $r->durasi_ms < 60000];
    }
}
