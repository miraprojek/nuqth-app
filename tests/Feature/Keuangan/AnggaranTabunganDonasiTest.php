<?php

use App\Actions\Keuangan\AjukanPembatalan;
use App\Actions\Keuangan\BayarUtang;
use App\Actions\Keuangan\CatatDonasi;
use App\Actions\Keuangan\CatatRealisasiBos;
use App\Actions\Keuangan\CatatUtang;
use App\Actions\Keuangan\MutasiTabunganSantri;
use App\Actions\Keuangan\PutuskanPersetujuan;
use App\Actions\Keuangan\SahkanAnggaran;
use App\Actions\Keuangan\SetorPajak;
use App\Actions\Keuangan\SimpanAnggaran;
use App\Actions\Keuangan\SimpanKampanyeDonasi;
use App\Enums\StatusDokumen;
use App\Models\Anggaran;
use App\Models\AnggaranBaris;
use App\Models\BuktiPotong;
use App\Models\TabunganRekening;
use App\Models\Vendor;
use App\Queries\Keuangan\BukuKas;
use App\Queries\Keuangan\SaldoAkun;
use App\Support\FeatureFlags;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Fase 7: anggaran & Dana BOS (D-088), pusat pajak (D-089), tabungan santri & donasi (D-090).
 */
function rkasBos($bendahara, int $pagu = 100_000_000, int $honor = 30_000_000): array
{
    return [
        'tahun' => 2026, 'jenis' => 'rkas_bos', 'nama' => 'RKAS BOS 2026', 'pagu_pendapatan' => $pagu,
        'baris' => [
            ['akun_id' => akunUji('5101')->id, 'uraian' => 'Honor GTT', 'komponen_bos' => 'honor', 'jumlah' => $honor],
            ['akun_id' => akunUji('5203')->id, 'uraian' => 'Pemeliharaan kelas', 'komponen_bos' => 'pemeliharaan', 'jumlah' => 20_000_000],
        ],
    ];
}

it('menegakkan flag bos, batas honor swasta 40%, pengesahan oleh pejabat lain, dan sisa pagu baris', function () {
    hariUji('2026-11-10 08:00:00');
    coaUji();
    $bendahara = pengguna('bendahara');

    expect(jalankan(SimpanAnggaran::class, $bendahara, rkasBos($bendahara))->isOk())->toBeFalse(); // flag bos mati (bawaan)
    app(FeatureFlags::class)->set('bos', true);

    expect(fn () => jalankan(SimpanAnggaran::class, $bendahara, rkasBos($bendahara, honor: 45_000_000)))->toThrow(ValidationException::class);

    $id = jalankan(SimpanAnggaran::class, $bendahara, rkasBos($bendahara))->data['id'];
    $honor = AnggaranBaris::query()->where('anggaran_id', $id)->where('komponen_bos', 'honor')->sole();

    expect(jalankan(CatatRealisasiBos::class, $bendahara, ['anggaran_baris_id' => $honor->id, 'uraian' => 'Honor Nov', 'jumlah' => 1_000_000])->isOk())->toBeFalse(); // belum disahkan
    expect(fn () => jalankan(SahkanAnggaran::class, $bendahara, ['id' => $id]))->toThrow(AuthorizationException::class); // penyusun tak berizin mengesahkan
    expect(jalankan(SahkanAnggaran::class, pengguna('mudir'), ['id' => $id])->isOk())->toBeTrue();

    $r = jalankan(CatatRealisasiBos::class, $bendahara, ['anggaran_baris_id' => $honor->id, 'uraian' => 'Honor GTT November', 'jumlah' => 25_000_000, 'akun_kas_id' => akunUji('1112')->id]);
    expect($r->data['sisa_baris'])->toBe(5_000_000)
        ->and(SaldoAkun::saldo(akunUji('5101'), dana: 'dengan_pembatasan'))->toBe(25_000_000)
        ->and(jurnalSemuaSeimbang())->toBeTrue();

    expect(fn () => jalankan(CatatRealisasiBos::class, $bendahara, ['anggaran_baris_id' => $honor->id, 'uraian' => 'Honor Desember', 'jumlah' => 6_000_000]))
        ->toThrow(ValidationException::class);

    app(FeatureFlags::class)->set('bos', false);
    expect(jalankan(CatatRealisasiBos::class, $bendahara, ['anggaran_baris_id' => $honor->id, 'uraian' => 'Honor lagi', 'jumlah' => 1_000])->isOk())->toBeFalse();
});

it('menyetor PPh 23 satu masa dan menandai bukti potong disetor', function () {
    hariUji('2026-11-05 08:00:00');
    coaUji();
    $bendahara = pengguna('bendahara');
    $vendor = Vendor::query()->create(['kode' => 'V01', 'nama' => 'CV Servis', 'is_aktif' => true]);
    $u = jalankan(CatatUtang::class, $bendahara, ['vendor_id' => $vendor->id, 'tanggal' => '2026-11-05', 'jatuh_tempo' => '2026-11-30', 'keterangan' => 'Servis genset',
        'akun_debit_id' => akunUji('5203')->id, 'jumlah' => 2_000_000, 'kena_pph23' => true]);
    jalankan(BayarUtang::class, $bendahara, ['utang_id' => $u->data['id'], 'jumlah' => 2_000_000, 'akun_kas_id' => akunUji('1111')->id]);

    hariUji('2026-12-10 08:00:00');
    $s = jalankan(SetorPajak::class, $bendahara, ['jenis' => 'pph23', 'tahun' => 2026, 'bulan' => 11, 'ntpn' => 'ABC123', 'akun_kas_id' => akunUji('1111')->id]);

    expect($s->data['jumlah'])->toBe(40_000)
        ->and(SaldoAkun::saldo(akunUji('2105')))->toBe(0)
        ->and(BuktiPotong::query()->sole()->status)->toBe(StatusDokumen::Disetor)
        ->and(jalankan(SetorPajak::class, $bendahara, ['jenis' => 'pph23', 'tahun' => 2026, 'bulan' => 11])->isOk())->toBeFalse()
        ->and(jurnalSemuaSeimbang())->toBeTrue();
});

it('mencatat setor/tarik tabungan santri, menolak saldo minus, dan pembatalan mengembalikan saldo', function () {
    hariUji('2026-11-10 08:00:00');
    coaUji();
    $bendahara = pengguna('bendahara');
    $santri = santriUji(unit('TMI', 'tmi'));

    expect(fn () => jalankan(MutasiTabunganSantri::class, $bendahara, ['santri_id' => $santri->id, 'jenis' => 'tarik', 'jumlah' => 5_000]))->toThrow(ValidationException::class);

    jalankan(MutasiTabunganSantri::class, $bendahara, ['santri_id' => $santri->id, 'jenis' => 'setor', 'jumlah' => 100_000]);
    $t = jalankan(MutasiTabunganSantri::class, $bendahara, ['santri_id' => $santri->id, 'jenis' => 'tarik', 'jumlah' => 30_000]);
    expect($t->data['saldo'])->toBe(70_000)->and(SaldoAkun::saldo(akunUji('2106')))->toBe(70_000);

    expect(fn () => jalankan(MutasiTabunganSantri::class, $bendahara, ['santri_id' => $santri->id, 'jenis' => 'tarik', 'jumlah' => 80_000]))->toThrow(ValidationException::class);

    $pid = jalankan(AjukanPembatalan::class, $bendahara, ['subjek_type' => 'tabungan_mutasi', 'subjek_id' => $t->data['id'], 'alasan' => 'Penarikan salah input'])->data['persetujuan_id'];
    expect(TabunganRekening::query()->withoutGlobalScopes()->sole()->saldo)->toBe(70_000);
    jalankan(PutuskanPersetujuan::class, admin(), ['id' => $pid, 'keputusan' => 'setujui']);
    expect(TabunganRekening::query()->withoutGlobalScopes()->sole()->saldo)->toBe(100_000)
        ->and(SaldoAkun::saldo(akunUji('2106')))->toBe(100_000)
        ->and(jurnalSemuaSeimbang())->toBeTrue();
});

it('memisahkan donasi dengan & tanpa pembatasan serta menerbitkan kwitansi donasi', function () {
    hariUji('2026-11-10 08:00:00');
    coaUji();
    $bendahara = pengguna('bendahara');
    $k = jalankan(SimpanKampanyeDonasi::class, $bendahara, ['kode' => 'MASJID', 'nama' => 'Renovasi Masjid', 'target' => 50_000_000,
        'dana' => 'dengan_pembatasan', 'mulai' => '2026-11-01'])->data['id'];

    $d1 = jalankan(CatatDonasi::class, $bendahara, ['nama_donatur' => 'H. Ahmad', 'jumlah' => 5_000_000, 'kampanye_donasi_id' => $k, 'akun_kas_id' => akunUji('1112')->id]);
    jalankan(CatatDonasi::class, $bendahara, ['nama_donatur' => 'Fulan', 'anonim' => true, 'jumlah' => 250_000]);
    $d3 = jalankan(CatatDonasi::class, $bendahara, ['nama_donatur' => 'Ibu Siti', 'jenis' => 'wakaf', 'jumlah' => 1_000_000]);

    expect($d1->data['dana'])->toBe('dengan_pembatasan')->and($d3->data['dana'])->toBe('dengan_pembatasan')
        ->and(SaldoAkun::saldo(akunUji('4201'), dana: 'tanpa_pembatasan'))->toBe(250_000)
        ->and(SaldoAkun::saldo(akunUji('4202'), dana: 'dengan_pembatasan'))->toBe(6_000_000)
        ->and(jurnalSemuaSeimbang())->toBeTrue();

    masukSebagai($bendahara);
    $this->get(route('filament.admin.keuangan.kwitansi-donasi', $d1->data['id']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('menyusun BKU dengan saldo berjalan dan realisasi RAPBS dari jurnal', function () {
    hariUji('2026-11-10 08:00:00');
    coaUji();
    $bendahara = pengguna('bendahara');
    jalankan(CatatDonasi::class, $bendahara, ['nama_donatur' => 'A', 'jumlah' => 300_000, 'akun_kas_id' => akunUji('1111')->id, 'tanggal' => '2026-11-02']);
    jalankan(CatatDonasi::class, $bendahara, ['nama_donatur' => 'B', 'jumlah' => 200_000, 'akun_kas_id' => akunUji('1111')->id, 'tanggal' => '2026-11-05']);

    $bku = BukuKas::mutasi(akunUji('1111')->id, '2026-11-03', '2026-11-30');
    expect($bku['saldo_awal'])->toBe(300_000)->and($bku['baris'])->toHaveCount(1)->and($bku['saldo_akhir'])->toBe(500_000);

    $id = jalankan(SimpanAnggaran::class, $bendahara, ['tahun' => 2026, 'jenis' => 'rapbs', 'nama' => 'RAPBS 2026',
        'baris' => [['akun_id' => akunUji('4201')->id, 'uraian' => 'Infak umum', 'jumlah' => 1_000_000]]])->data['id'];
    $real = BukuKas::realisasiAnggaran(Anggaran::query()->findOrFail($id));
    expect($real[0]['realisasi'])->toBe(500_000)->and($real[0]['persen'])->toBe(50);
});
