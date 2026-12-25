<?php

use App\Actions\Koperasi\AjukanOpname;
use App\Actions\Koperasi\AjukanPo;
use App\Actions\Koperasi\BatalkanPo;
use App\Actions\Koperasi\BukaShift;
use App\Actions\Koperasi\CatatHitungan;
use App\Actions\Koperasi\CatatPenjualan;
use App\Actions\Koperasi\MulaiOpname;
use App\Actions\Koperasi\SahkanOpname;
use App\Actions\Koperasi\SimpanPo;
use App\Actions\Koperasi\SimpanProduk;
use App\Actions\Koperasi\TutupShift;
use App\Actions\Koperasi\VerifikasiShift;
use App\Models\AuditLog;
use App\Models\DokumenVerifikasi;
use App\Models\Vendor;
use App\Support\Koperasi\EksporKoperasi;
use OpenSpout\Reader\XLSX\Reader;

/** Tahap 12F-1 M6: PDF ber-QR, halaman verifikasi publik, dan ekspor Excel (D-211). */
beforeEach(fn () => hariUji('2026-12-10 08:00:00'));

/** @return array<string, mixed> toko dengan satu shift, PO, dan opname yang semuanya final */
function dokumenUji(): array
{
    $k = tokoUji();
    $k['shift'] = jalankan(BukaShift::class, $k['kasir'], ['outlet_id' => $k['toko'], 'modal_awal' => 50_000])->data['id'];
    jalankan(CatatPenjualan::class, $k['kasir'], ['outlet_id' => $k['toko'], 'metode' => 'tunai', 'item' => [['produk_id' => $k['roti'], 'qty' => 3]]]);
    jalankan(TutupShift::class, $k['kasir'], ['id' => $k['shift'], 'kas_fisik' => 64_000, 'pecahan' => [50_000 => 1, 2_000 => 7], 'setoran' => 0, 'catatan_kasir' => 'Salah kembalian']);
    jalankan(VerifikasiShift::class, $k['bendahara'], ['id' => $k['shift']]);

    $vendor = Vendor::query()->create(['kode' => 'V-UJI', 'nama' => '=Grosir Rahasia', 'is_aktif' => true])->id;
    $k['po'] = jalankan(SimpanPo::class, $k['kasir'], ['outlet_id' => $k['toko'], 'vendor_id' => $vendor, 'item' => [['produk_id' => $k['roti'], 'qty' => 10, 'harga' => 3_100]]])->data['id'];
    jalankan(AjukanPo::class, $k['kasir'], ['id' => $k['po']]);

    $k['opname'] = jalankan(MulaiOpname::class, $k['kasir'], ['outlet_id' => $k['toko']])->data['id'];
    jalankan(CatatHitungan::class, $k['kasir'], ['id' => $k['opname'], 'produk_id' => $k['roti'], 'stok_fisik' => 16]);
    jalankan(AjukanOpname::class, $k['kasir'], ['id' => $k['opname']]);
    jalankan(SahkanOpname::class, pengguna('mudir'), ['id' => $k['opname'], 'setujui' => true]);

    return $k;
}

it('mencetak PDF satu halaman, memakai kode yang sama, dan tidak membocorkan nominal atau vendor', function (string $jenis, string $prefiks) {
    $k = dokumenUji();
    masukSebagai($k['bendahara']);
    $url = "/admin/koperasi/dokumen/{$jenis}/{$k[$jenis]}";
    $isi = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    $this->get($url)->assertOk();

    $dok = DokumenVerifikasi::query()->withoutGlobalScopes()->sole();
    expect(halamanPdf((string) $isi))->toBe(1)->and($dok->kode)->toStartWith($prefiks.'.2026-1.')
        ->and(array_keys($dok->metadata_publik_json))->toEqualCanonicalizing(['lembaga', 'cakupan'])
        ->and(AuditLog::query()->where('after->format', 'pdf')->count())->toBe(2);

    $this->get('/verifikasi/dokumen/'.$dok->kode)->assertOk()->assertSee('SAH')->assertSee($dok->nomor_dokumen)->assertDontSee('Rahasia')->assertDontSeeText('Rp'); // teks saja: nonce CSP acak bisa memuat "Rp"

    masukSebagai(pengguna('kasir_koperasi', [unit('SMP', 'smp')]));
    $this->get($url)->assertForbidden();
})->with([['shift', 'SHF'], ['po', 'PO'], ['opname', 'SO']]);

it('menolak dokumen yang belum final dan mencabut QR pesanan yang dibatalkan', function () {
    $k = dokumenUji();
    masukSebagai($k['bendahara']);
    $draf = jalankan(MulaiOpname::class, $k['kasir'], ['outlet_id' => $k['toko']])->data['id'];
    $this->get("/admin/koperasi/dokumen/opname/{$draf}")->assertNotFound();

    $this->get("/admin/koperasi/dokumen/po/{$k['po']}")->assertOk();
    jalankan(BatalkanPo::class, $k['kasir'], ['id' => $k['po'], 'alasan' => 'Vendor tutup']);
    $this->get('/verifikasi/dokumen/'.DokumenVerifikasi::query()->withoutGlobalScopes()->sole()->kode)->assertSee('DICABUT');
    $this->get("/admin/koperasi/dokumen/po/{$k['po']}")->assertNotFound();
});

it('mengekspor Excel yang aman dari formula dan terbatas pada unit pengguna', function () {
    $k = dokumenUji();
    jalankan(SimpanProduk::class, $k['bendahara'], ['id' => $k['roti'], 'outlet_id' => $k['toko'], 'kode' => 'RT', 'nama' => '=1+1', 'harga_jual' => 5_000]);
    $baca = function (string $jenis): array {
        $path = EksporKoperasi::buat($jenis, '2026-12-01', '2026-12-31');
        $r = new Reader;
        $r->open($path);
        $hasil = [];

        foreach ($r->getSheetIterator() as $lembar) {
            foreach ($lembar->getRowIterator() as $b) {
                $hasil[] = $b->toArray();
            }
        }

        $r->close();
        unlink($path);

        return $hasil;
    };

    masukSebagai($k['bendahara']);
    expect($baca('po')[1][3])->toBe("'=Grosir Rahasia")->and($baca('opname')[1][5])->toBe("'=1+1")->and($baca('opname')[1][9])->toBe(-3_000)
        ->and($baca('shift')[1][8])->toBe(-1_000);

    $this->get('/admin/koperasi/ekspor/shift?dari=2026-12-01&sampai=2026-12-31')->assertOk()->assertDownload();
    $this->get('/admin/koperasi/ekspor/shift?dari=2020-01-01&sampai=2026-12-31')->assertSessionHasErrors('sampai');

    masukSebagai(pengguna('kasir_koperasi', [unit('SMP', 'smp')]));
    expect($baca('po'))->toHaveCount(1)->and($baca('shift'))->toHaveCount(1);
});
