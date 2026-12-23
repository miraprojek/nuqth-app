<?php

namespace Database\Seeders;

use App\Actions\Action;
use App\Actions\Koperasi\AjukanOpname;
use App\Actions\Koperasi\AjukanPo;
use App\Actions\Koperasi\AturBatasWali;
use App\Actions\Koperasi\AturPinBelanja;
use App\Actions\Koperasi\BukaShift;
use App\Actions\Koperasi\CatatHitungan;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\MulaiOpname;
use App\Actions\Koperasi\SahkanOpname;
use App\Actions\Koperasi\SimpanPo;
use App\Actions\Koperasi\SimpanProduk;
use App\Actions\Koperasi\TerimaBarang;
use App\Actions\Koperasi\TutupShift;
use App\Actions\Koperasi\VerifikasiShift;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Models\Akun;
use App\Models\KoperasiPo;
use App\Models\KoperasiShift;
use App\Models\Outlet;
use App\Models\Produk;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data demo Tahap 12F-1: barcode produk, satu shift terverifikasi dengan selisih, satu shift terbuka, PO yang baru diterima sebagian,
 * satu stock opname disahkan, serta batas dan PIN belanja dari wali. Semua lewat ActionRunner. Idempoten: berhenti bila shift sudah ada.
 */
class Demo12fSeeder extends Seeder
{
    /** PIN belanja anak akun wali demo; bukan rahasia, hanya untuk mencoba kasir. */
    public const PIN = '482915';

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;
        $toko = Outlet::query()->withoutGlobalScopes()->where('kode', 'KOP')->first();
        [$kasir, $bendahara, $mudir, $wali] = array_map($this->aktor(...), ['kasir-koperasi', 'bendahara', 'mudir', 'wali-santri']);
        $vendor = Vendor::query()->orderBy('id')->value('id');

        if ($toko === null || $vendor === null || $kasir === null || $bendahara === null || $mudir === null || KoperasiShift::query()->withoutGlobalScopes()->exists()) {
            return;
        }

        DB::transaction(function () use ($toko, $vendor, $kasir, $bendahara, $mudir, $wali): void {
            $barang = [];

            foreach (['RT01' => '8990000000016', 'AM01' => '8990000000023', 'BT01' => '8990000000030'] as $kode => $barcode) {
                $p = Produk::query()->withoutGlobalScopes()->where('outlet_id', $toko->id)->where('kode', $kode)->sole();
                $this->jalankan(SimpanProduk::class, [...$p->only(['id', 'outlet_id', 'kode', 'nama', 'satuan', 'harga_jual']), 'barcode' => $barcode, 'stok_minimum' => 10], $bendahara);
                $barang[] = $p->id;
            }

            // Opname lebih dulu, sebelum kasir dibuka: roti kurang satu.
            $o = $this->jalankan(MulaiOpname::class, ['outlet_id' => $toko->id, 'catatan' => 'Opname awal bulan'], $kasir)->data['id'];

            foreach ($barang as $i => $id) {
                $stok = Produk::query()->withoutGlobalScopes()->whereKey($id)->sole()->stok;
                $this->jalankan(CatatHitungan::class, ['id' => $o, 'produk_id' => $id, 'stok_fisik' => $stok - ($i === 0 ? 1 : 0), 'catatan' => $i === 0 ? 'Satu bungkus rusak' : null], $kasir);
            }

            $this->jalankan(AjukanOpname::class, ['id' => $o], $kasir);
            $this->jalankan(SahkanOpname::class, ['id' => $o, 'setujui' => true], $mudir);

            // Shift pertama: 100.000 + 27.000 tunai, uang laci kurang 1.000.
            $s = $this->jalankan(BukaShift::class, ['outlet_id' => $toko->id, 'modal_awal' => 100_000], $kasir)->data['id'];
            $this->jual($toko->id, [[$barang[0], 3], [$barang[1], 3]], $kasir);
            $this->jalankan(TutupShift::class, ['id' => $s, 'pecahan' => [50_000 => 2, 20_000 => 1, 5_000 => 1, 1_000 => 1], 'kas_fisik' => 126_000, 'setoran' => 26_000, 'akun_setoran_id' => $this->akun('1111'),
                'catatan_kasir' => 'Kemungkinan salah memberi kembalian'], $kasir);
            $this->jalankan(VerifikasiShift::class, ['id' => $s, 'catatan_verifikasi' => 'Sudah dicocokkan dengan kasir'], $bendahara);

            // PO: roti datang sebagian, dibayar tempo.
            $po = $this->jalankan(SimpanPo::class, ['outlet_id' => $toko->id, 'vendor_id' => $vendor, 'perkiraan_datang' => Carbon::today()->addDays(3)->toDateString(), 'catatan' => 'Mohon dikirim sebelum jam sekolah',
                'item' => [['produk_id' => $barang[0], 'qty' => 40, 'harga' => 3_300], ['produk_id' => $barang[1], 'qty' => 48, 'harga' => 2_500], ['produk_id' => $barang[2], 'qty' => 20, 'harga' => 4_100]]], $kasir)->data['id'];
            $this->jalankan(AjukanPo::class, ['id' => $po], $kasir);
            $item = KoperasiPo::query()->withoutGlobalScopes()->findOrFail($po)->item;
            $this->jalankan(TerimaBarang::class, ['po_id' => $po, 'cara_bayar' => 'utang', 'jatuh_tempo' => Carbon::today()->addDays(14)->toDateString(), 'no_faktur' => 'F-DEMO-01',
                'item' => [['id' => $item[0]->id, 'qty' => 25], ['id' => $item[1]->id, 'qty' => 48]]], $bendahara);

            $this->jalankan(BukaShift::class, ['outlet_id' => $toko->id, 'modal_awal' => 100_000], $kasir);
            $this->jual($toko->id, [[$barang[2], 1]], $kasir);

            $anak = $wali === null ? null : DB::table('santri_wali as sw')->join('wali as w', 'w.id', '=', 'sw.wali_id')->join('santri as s', 's.id', '=', 'sw.santri_id')->where('w.user_id', $wali->userId)->orderBy('s.nama')->value('sw.santri_id');

            if ($wali !== null && $anak !== null) {
                $this->jalankan(AturBatasWali::class, ['santri_id' => $anak, 'batas_wali' => 20_000], $wali);
                $this->jalankan(AturPinBelanja::class, ['santri_id' => $anak, 'pin_baru' => self::PIN, 'pin_baru_confirmation' => self::PIN], $wali);
            }
        });
    }

    /** @param  list<array{int, int}>  $item */
    private function jual(int $outlet, array $item, Actor $kasir): void
    {
        $this->jalankan(CatatPenjualan::class, ['outlet_id' => $outlet, 'metode' => 'tunai', 'item' => array_map(fn (array $i): array => ['produk_id' => $i[0], 'qty' => $i[1]], $item)], $kasir);
    }

    private function akun(string $kode): int
    {
        return (int) Akun::query()->where('kode', $kode)->sole()->id;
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

        return $r->isOk() ? $r : throw new RuntimeException("Data demo koperasi gagal: {$r->message}");
    }
}
