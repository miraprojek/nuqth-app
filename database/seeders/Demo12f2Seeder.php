<?php

namespace Database\Seeders;

use App\Actions\Action;
use App\Actions\Keuangan\AjukanTutupBuku;
use App\Actions\Keuangan\PutuskanPersetujuan;
use App\Actions\Koperasi\BeliStok;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\SahkanShu;
use App\Actions\Koperasi\SusunShu;
use App\Actions\Reward\AjukanReward;
use App\Actions\Reward\AturPinPegawai;
use App\Actions\Reward\SetujuiReward;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Models\KoperasiShu;
use App\Models\Outlet;
use App\Models\Pegawai;
use App\Models\Produk;
use App\Models\User;
use App\Support\Koperasi\AlokasiShu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data demo Tahap 12F-2: penjualan koperasi Desember tahun buku lalu, tutup buku, SHU disahkan, reward kinerja dan reward insentif SHU,
 * satu reward menunggu, lalu belanja dengan saldo pegawai. Dijalankan sebelum Demo12fSeeder karena seeder itu membuka shift kasir.
 * Semua lewat ActionRunner. Idempoten: berhenti bila SHU sudah ada.
 */
class Demo12f2Seeder extends Seeder
{
    /** PIN belanja pegawai demo; bukan rahasia, hanya untuk mencoba kasir. */
    public const PIN = '739154';

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;
        $toko = Outlet::query()->withoutGlobalScopes()->where('kode', 'KOP')->first();
        [$kasir, $bendahara, $mudir, $ustadz] = array_map($this->aktor(...), ['kasir-koperasi', 'bendahara', 'mudir', 'ustadz']);
        $penerima = $ustadz === null ? null : Pegawai::query()->withoutGlobalScopes()->where('user_id', $ustadz->userId)->first();

        if ($toko?->unit_id === null || $kasir === null || $bendahara === null || $mudir === null || $ustadz === null || $penerima === null
            || KoperasiShu::query()->withoutGlobalScopes()->exists() || DB::table('koperasi_shift')->exists()) {
            return;
        }

        // Data keuangan demo menutup bulan lalu, jadi tahun bukunya dihitung dari bulan itu supaya Desembernya masih terbuka.
        $tahun = Carbon::today()->subMonthNoOverflow()->year - 1;
        $semula = Carbon::getTestNow();

        DB::transaction(function () use ($toko, $tahun, $semula, $kasir, $bendahara, $mudir, $ustadz, $penerima): void {
            $barang = Produk::query()->withoutGlobalScopes()->where('outlet_id', $toko->id)->orderBy('id')->get();
            Carbon::setTestNow(Carbon::create($tahun, 12, 10, 9));

            try {
                foreach ($barang as $i => $p) {
                    $qty = [600, 900, 300][$i] ?? 100;
                    $this->jalankan(BeliStok::class, ['produk_id' => $p->id, 'qty' => $qty, 'harga_satuan' => $p->harga_pokok, 'keterangan' => 'Belanja Desember (demo)'], $bendahara);
                    $this->jalankan(CatatPenjualan::class, ['outlet_id' => $toko->id, 'metode' => 'tunai', 'item' => [['produk_id' => $p->id, 'qty' => $qty]]], $kasir);
                }
            } finally {
                Carbon::setTestNow($semula);
            }

            $tutup = $this->jalankan(AjukanTutupBuku::class, ['tahun' => $tahun, 'bulan' => 12, 'alasan' => 'Penutupan tahun buku (demo).'], $bendahara);
            $this->jalankan(PutuskanPersetujuan::class, ['id' => $tutup->data['persetujuan_id'], 'keputusan' => 'setujui', 'catatan' => 'Sudah diperiksa.'], $mudir);

            $shu = $this->jalankan(SusunShu::class, ['unit_id' => $toko->unit_id, 'tahun' => $tahun, 'alokasi' => AlokasiShu::bawaan(), 'catatan' => 'Dibahas dalam rapat akhir tahun'], $bendahara)->data;
            $this->jalankan(SahkanShu::class, ['id' => $shu['id'], 'setujui' => true], $mudir);

            $lain = Pegawai::query()->withoutGlobalScopes()->where('is_aktif', true)->where('unit_id', $toko->unit_id)->whereNotIn('user_id', [$mudir->userId, $bendahara->userId])->whereKeyNot($penerima->id)->orderBy('id')->limit(2)->pluck('id')->all();
            $this->reward($toko->unit_id, 'Pembimbing lomba pidato bahasa Arab', [$penerima->id => 150_000] + array_fill_keys($lain, 100_000), $bendahara, $mudir);
            $this->reward($toko->unit_id, 'Insentif SHU koperasi untuk guru piket', [$penerima->id => 50_000], $bendahara, $mudir, $shu['id']);
            $this->reward($toko->unit_id, 'Kehadiran penuh satu semester', [$penerima->id => 75_000], $bendahara, null);

            $this->jalankan(AturPinPegawai::class, ['pin_baru' => self::PIN, 'pin_baru_confirmation' => self::PIN], $ustadz);

            if ($penerima->niy !== null) {
                $this->jalankan(CatatPenjualan::class, ['outlet_id' => $toko->id, 'metode' => 'saldo_pegawai', 'kode_kartu' => $penerima->niy, 'pin_belanja' => self::PIN,
                    'item' => [['produk_id' => $barang[0]->id, 'qty' => 2], ['produk_id' => $barang[1]->id, 'qty' => 1]]], $kasir);
            }
        });
    }

    /** @param  array<int, int>  $penerima  pegawai_id → jumlah; tanpa pemutus = dibiarkan menunggu */
    private function reward(int $unitId, string $alasan, array $penerima, Actor $pengaju, ?Actor $pemutus, ?int $shuId = null): void
    {
        $id = $this->jalankan(AjukanReward::class, ['unit_id' => $unitId, 'sumber' => $shuId === null ? 'kinerja' : 'shu', 'koperasi_shu_id' => $shuId, 'alasan' => $alasan,
            'item' => array_map(fn (int $pegawai, int $jumlah): array => ['pegawai_id' => $pegawai, 'jumlah' => $jumlah], array_keys($penerima), $penerima)], $pengaju)->data['id'];

        if ($pemutus !== null) {
            $this->jalankan(SetujuiReward::class, ['id' => $id, 'setujui' => true], $pemutus);
        }
    }

    private function aktor(string $peran): ?Actor
    {
        $u = User::query()->where('email', $peran.'@nuqth.test')->first();

        return $u === null ? null : Actor::fromUser($u);
    }

    /**
     * @param  class-string<Action>  $aksi
     * @param  array<string, mixed>  $input
     */
    private function jalankan(string $aksi, array $input, Actor $actor): ActionResult
    {
        $r = $this->runner->run(app($aksi), $actor, $input);

        return $r->isOk() ? $r : throw new RuntimeException("Data demo SHU dan reward gagal: {$r->message}");
    }
}
