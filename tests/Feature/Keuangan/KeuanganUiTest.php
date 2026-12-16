<?php

use App\Actions\Keuangan\AjukanPembatalan;
use App\Actions\Keuangan\CatatBuktiTransfer;
use App\Actions\Keuangan\CatatKasTransaksi;
use App\Actions\Keuangan\CatatOpnameKas;
use App\Actions\Keuangan\SimpanRekonsiliasiBank;
use App\Actions\Keuangan\SimpanSaldoAwal;
use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Actions\Keuangan\TerimaPembayaran;
use App\Filament\Resources\Pembayaran\Pages\ManagePembayaran;
use App\Filament\Resources\Tagihan\Pages\ManageTagihan;
use App\Models\AuditLog;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Support\Keuangan\DokumenKeuangan;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** Data keuangan kecil yang mengisi semua layar (tagihan, pembayaran, bukti, kas, persetujuan, opname, rekonsiliasi). */
function dataKeuanganUi(): array
{
    hariUji('2026-12-14 09:00:00');
    coaUji();
    $unit = unit();
    $kelas = kelasUji($unit);
    $s1 = santriUji($unit, $kelas, ['nama' => 'Ahmad Uji', 'kode_unik_bayar' => 37]);
    $s2 = santriUji($unit, $kelas, ['nama' => 'Bilal Uji', 'kode_unik_bayar' => 52]);
    $bendahara = pengguna('bendahara', [$unit]);
    $spp = jenisTagihanUji();

    jalankan(SimpanSaldoAwal::class, $bendahara, ['tanggal' => '2026-12-01', 'baris' => [['akun_id' => akunUji('1101')->id, 'saldo' => 3_000_000], ['akun_id' => akunUji('1111')->id, 'saldo' => 9_000_000]], 'seimbangkan' => true]);
    jalankan(TerbitkanTagihanMassal::class, $bendahara, ['unit_id' => $unit->id, 'tagihan_jenis_id' => $spp->id, 'periode' => '2026-12']);
    $bayar = jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $s1->id, 'jumlah' => 200_000, 'metode' => 'tunai']);
    jalankan(CatatBuktiTransfer::class, $bendahara, ['santri_id' => $s2->id, 'tanggal_transfer' => '2026-12-14', 'jumlah_transfer' => 500_052]);
    jalankan(CatatKasTransaksi::class, $bendahara, ['jenis' => 'keluar', 'unit_id' => $unit->id, 'akun_kas_id' => akunUji('1101')->id, 'akun_lawan_id' => akunUji('5202')->id, 'jumlah' => 150_000, 'keterangan' => 'Listrik']);
    jalankan(CatatKasTransaksi::class, $bendahara, ['jenis' => 'keluar', 'unit_id' => $unit->id, 'akun_kas_id' => akunUji('1111')->id, 'akun_lawan_id' => akunUji('1504')->id, 'jumlah' => 6_000_000, 'keterangan' => 'Laptop']);
    jalankan(CatatOpnameKas::class, $bendahara, ['akun_kas_id' => akunUji('1101')->id, 'saldo_fisik' => 3_050_000]);
    jalankan(SimpanRekonsiliasiBank::class, $bendahara, ['akun_kas_id' => akunUji('1111')->id, 'tahun' => 2026, 'bulan' => 11, 'saldo_rekening_koran' => 0]);
    jalankan(AjukanPembatalan::class, $bendahara, ['subjek_type' => 'pembayaran', 'subjek_id' => $bayar->data['id'], 'alasan' => 'Salah pilih santri saat input']);

    return ['unit' => $unit, 'bendahara' => $bendahara, 's1' => $s1, 's2' => $s2, 'spp' => $spp, 'pembayaran_id' => $bayar->data['id']];
}

dataset('halaman_keuangan', [
    'papan kendali' => ['/admin/keuangan/papan-kendali'],
    'tagihan' => ['/admin/keuangan/tagihan'],
    'jenis tagihan' => ['/admin/keuangan/jenis-tagihan'],
    'pembayaran' => ['/admin/keuangan/pembayaran'],
    'bukti transfer' => ['/admin/keuangan/bukti-transfer'],
    'kas bank' => ['/admin/keuangan/kas-bank'],
    'opname' => ['/admin/keuangan/opname-kas'],
    'rekonsiliasi' => ['/admin/keuangan/rekonsiliasi-bank'],
    'jurnal' => ['/admin/keuangan/jurnal'],
    'persetujuan' => ['/admin/keuangan/persetujuan'],
    'tutup buku' => ['/admin/keuangan/tutup-buku'],
    'laporan' => ['/admin/keuangan/laporan'],
    'bagan akun' => ['/admin/keuangan/bagan-akun'],
    'vendor' => ['/admin/keuangan/vendor'],
]);

it('halaman keuangan terbuka untuk bendahara dengan data berisi', function (string $url) {
    $d = dataKeuanganUi();
    masukSebagai($d['bendahara']);

    $this->get($url)->assertOk();
})->with('halaman_keuangan');

it('setiap laporan ISAK 35 tampil di layar dan menandai keseimbangan', function () {
    $d = dataKeuanganUi();
    masukSebagai(pengguna('mudir', [$d['unit']]));

    foreach (array_keys(DokumenKeuangan::LAPORAN) as $jenis) {
        $this->get('/admin/keuangan/laporan?lap='.$jenis)->assertOk()->assertSee(DokumenKeuangan::LAPORAN[$jenis]);
    }

    $this->get('/admin/keuangan/laporan?lap=posisi')->assertSee('Total aset = total liabilitas + aset neto');
});

it('papan kendali menampilkan lampu beserta teks, bukan warna saja', function () {
    $d = dataKeuanganUi();
    masukSebagai($d['bendahara']);

    $this->get('/admin/keuangan/papan-kendali')->assertOk()
        // Lampu = lencana bersimbol tunggal (ikon CSS / simbol cadangan) + teks (D-115), bukan warna saja.
        ->assertSee('Setiap jurnal seimbang')
        ->assertSee('nq-l-hijau', false)->assertSee('aria-hidden="true">✓</span>Aman', false)
        ->assertSee('nq-l-kuning', false)->assertSee('aria-hidden="true">▲</span>Perlu perhatian', false)
        ->assertSee('Antrean persetujuan');
});

it('peran dibatasi: santri & wali tidak membuka keuangan; admin unit hanya melihat tagihan & pembayaran', function () {
    $d = dataKeuanganUi();

    foreach (['santri', 'wali_santri'] as $peran) {
        masukSebagai(pengguna($peran, [$d['unit']]));

        foreach (['/admin/keuangan/papan-kendali', '/admin/keuangan/tagihan', '/admin/keuangan/laporan', '/admin/keuangan/jurnal'] as $url) {
            expect($this->get($url)->status())->toBe(403, "{$peran} {$url}");
        }
    }

    masukSebagai(pengguna('admin_unit', [$d['unit']]));
    expect($this->get('/admin/keuangan/tagihan')->status())->toBe(200)
        ->and($this->get('/admin/keuangan/pembayaran')->status())->toBe(200)
        ->and($this->get('/admin/keuangan/jurnal')->status())->toBe(403)
        ->and($this->get('/admin/keuangan/laporan')->status())->toBe(403);
});

it('kwitansi & laporan PDF/Excel dapat diunduh dan unduhannya tercatat di audit', function () {
    $d = dataKeuanganUi();
    masukSebagai($d['bendahara']);

    $kw = $this->get(route('filament.admin.keuangan.kwitansi', $d['pembayaran_id']));
    $kw->assertOk();
    expect($kw->headers->get('content-type'))->toContain('application/pdf');

    foreach (['posisi', 'penghasilan', 'arus_kas', 'neraca_saldo', 'piutang'] as $jenis) {
        $pdf = $this->get(route('filament.admin.keuangan.laporan', ['jenis' => $jenis, 'format' => 'pdf', 'dari' => '2026-12-01', 'sampai' => '2026-12-14']));
        $pdf->assertOk();
        expect($pdf->headers->get('content-type'))->toContain('application/pdf');
    }

    $xlsx = $this->get(route('filament.admin.keuangan.laporan', ['jenis' => 'posisi', 'format' => 'xlsx', 'dana' => 'tanpa_pembatasan']));
    $xlsx->assertOk();
    expect($xlsx->headers->get('content-type'))->toContain('spreadsheetml')
        ->and(AuditLog::query()->where('action', 'like', '%catat_unduh_keuangan')->count())->toBe(7);

    $this->get(route('filament.admin.keuangan.laporan', ['jenis' => 'tidak-ada', 'format' => 'pdf']))->assertNotFound();

    masukSebagai(pengguna('santri', [$d['unit']]));
    $this->get(route('filament.admin.keuangan.kwitansi', $d['pembayaran_id']))->assertForbidden();
});

it('terbit tagihan massal dari layar menjalankan Action setelah langkah ringkasan dampak', function () {
    $d = dataKeuanganUi();
    $makan = jenisTagihanUji(null, 'MAKAN', 300_000, '4102');
    masukSebagai($d['bendahara']);

    Livewire::test(ManageTagihan::class)
        ->callAction(TestAction::make('terbitMassal')->table(), ['unit_id' => $d['unit']->id, 'tagihan_jenis_id' => $makan->id, 'periode' => '2026-12'])
        ->assertHasNoActionErrors();

    expect(Tagihan::query()->withoutGlobalScopes()->where('tagihan_jenis_id', $makan->id)->count())->toBe(2);
});

it('terima pembayaran dari layar membuat kwitansi bernomor dan jurnal', function () {
    $d = dataKeuanganUi();
    masukSebagai($d['bendahara']);

    Livewire::test(ManagePembayaran::class)
        ->callAction(TestAction::make('terima')->table(), ['santri_id' => $d['s2']->id, 'jumlah' => 250_000, 'metode' => 'tunai'])
        ->assertHasNoActionErrors();

    $p = Pembayaran::query()->withoutGlobalScopes()->where('santri_id', $d['s2']->id)->sole();
    expect($p->nomor)->toStartWith('KW-')->and($p->jurnal_id)->not->toBeNull();
});
