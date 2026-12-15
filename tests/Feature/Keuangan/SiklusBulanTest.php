<?php

use App\Accounting\PetaAkun;
use App\Actions\Keuangan\AjukanPembatalan;
use App\Actions\Keuangan\AjukanTutupBuku;
use App\Actions\Keuangan\BeriPotongan;
use App\Actions\Keuangan\CatatBuktiTransfer;
use App\Actions\Keuangan\CatatKasTransaksi;
use App\Actions\Keuangan\CatatOpnameKas;
use App\Actions\Keuangan\PutuskanPersetujuan;
use App\Actions\Keuangan\SimpanRekonsiliasiBank;
use App\Actions\Keuangan\SimpanSaldoAwal;
use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Actions\Keuangan\TerimaPembayaran;
use App\Actions\Keuangan\VerifikasiBuktiTransfer;
use App\Checkers\Keuangan\PapanKendali;
use App\Enums\Dana;
use App\Enums\KategoriTagihan;
use App\Enums\Lampu;
use App\Enums\StatusTagihan;
use App\Enums\StatusTransaksi;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\PeriodeAkuntansi;
use App\Models\Persetujuan;
use App\Models\Tagihan;
use App\Queries\Keuangan\FilterLaporan;
use App\Queries\Keuangan\LaporanKeuangan;
use App\Queries\Keuangan\SaldoAkun;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Tes integrasi "satu siklus bulan" (SPEC §17 Fase 6): terbit tagihan massal → bayar sebagian → diskon/beasiswa
 * → void pembayaran → tutup buku → seluruh laporan ISAK 35 tetap seimbang (juga per unit & per dana).
 */
it('menjalankan satu siklus bulan dan seluruh laporan ISAK 35 tetap seimbang', function () {
    hariUji('2026-11-02 08:00:00');
    $peta = coaUji();
    $tmi = unit('TMI', 'tmi');
    $smp = unit('SMP', 'smp');
    $bendahara = pengguna('bendahara');
    $mudir = pengguna('mudir');

    $a = santriUji($tmi, attrs: ['nama' => 'Ahmad', 'kode_unik_bayar' => 37]);
    $b = santriUji($tmi, attrs: ['nama' => 'Bilal', 'kode_unik_bayar' => 52]);
    $c = santriUji($tmi, attrs: ['nama' => 'Fatimah', 'kode_unik_bayar' => 11]);
    $d = santriUji($smp, attrs: ['nama' => 'Zaid', 'kode_unik_bayar' => 8]);

    // 1. Saldo awal (diseimbangkan ke aset neto tanpa pembatasan).
    jalankan(SimpanSaldoAwal::class, $bendahara, [
        'tanggal' => '2026-11-01',
        'baris' => [['akun_id' => akunUji('1101')->id, 'saldo' => 2_000_000], ['akun_id' => akunUji('1111')->id, 'saldo' => 10_000_000]],
        'seimbangkan' => true,
    ]);

    // 2. Tagihan massal: SPP (tanpa pembatasan) & infak pembangunan (dengan pembatasan).
    $spp = jenisTagihanUji();
    $infak = jenisTagihanUji(null, 'INFAK', 100_000, '4202', Dana::DenganPembatasan, KategoriTagihan::Kegiatan);

    $pratinjau = jalankan(TerbitkanTagihanMassal::class, $bendahara, ['unit_id' => $tmi->id, 'tagihan_jenis_id' => $spp->id, 'periode' => '2026-11'], dryRun: true);
    expect($pratinjau->data['jumlah'])->toBe(3)->and($pratinjau->data['total'])->toBe(1_500_000)
        ->and(Tagihan::query()->withoutGlobalScopes()->count())->toBe(0);

    foreach ([$tmi, $smp] as $u) {
        jalankan(TerbitkanTagihanMassal::class, $bendahara, ['unit_id' => $u->id, 'tagihan_jenis_id' => $spp->id, 'periode' => '2026-11']);
        jalankan(TerbitkanTagihanMassal::class, $bendahara, ['unit_id' => $u->id, 'tagihan_jenis_id' => $infak->id, 'periode' => '2026-11']);
    }

    // Penerbitan ulang tidak menggandakan.
    expect(fn () => jalankan(TerbitkanTagihanMassal::class, $bendahara, ['unit_id' => $tmi->id, 'tagihan_jenis_id' => $spp->id, 'periode' => '2026-11']))
        ->toThrow(ValidationException::class);

    $tagihan = fn ($s, $j) => Tagihan::query()->withoutGlobalScopes()->where('santri_id', $s->id)->where('tagihan_jenis_id', $j->id)->firstOrFail();

    // 3. Pembayaran: Ahmad lunas SPP tunai; Bilal transfer sebagian dengan kode unik (lewat verifikasi bukti).
    hariUji('2026-11-10 09:00:00');
    $bayarA = jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $a->id, 'jumlah' => 500_000, 'metode' => 'tunai',
        'alokasi' => [['tagihan_id' => $tagihan($a, $spp)->id, 'jumlah' => 500_000]]]);
    expect($tagihan($a, $spp)->status)->toBe(StatusTagihan::Lunas);

    $bukti = jalankan(CatatBuktiTransfer::class, $bendahara, ['santri_id' => $b->id, 'tanggal_transfer' => '2026-11-10', 'jumlah_transfer' => 200_052]);
    $verif = jalankan(VerifikasiBuktiTransfer::class, $bendahara, ['id' => $bukti->data['id'],
        'alokasi' => [['tagihan_id' => $tagihan($b, $spp)->id, 'jumlah' => 200_000]]]);
    expect($verif->data['kode_unik'])->toBe(52);
    $pb = Pembayaran::query()->withoutGlobalScopes()->findOrFail($verif->data['pembayaran_id']);
    expect($pb->jumlah)->toBe(200_000)->and($pb->jumlah_diterima)->toBe(200_052)
        ->and($tagihan($b, $spp)->status)->toBe(StatusTagihan::Sebagian);

    // Lebih bayar ditolak.
    expect(fn () => jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $d->id, 'jumlah' => 700_000, 'metode' => 'tunai']))
        ->toThrow(ValidationException::class);
    jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $d->id, 'jumlah' => 600_000, 'metode' => 'tunai']); // FIFO: SPP + infak

    // 4. Diskon & beasiswa.
    jalankan(BeriPotongan::class, $bendahara, ['tagihan_id' => $tagihan($b, $spp)->id, 'jenis' => 'diskon', 'jumlah' => 50_000, 'keterangan' => 'Diskon saudara kandung']);
    jalankan(BeriPotongan::class, $bendahara, ['tagihan_id' => $tagihan($c, $spp)->id, 'jenis' => 'beasiswa', 'jumlah' => 250_000, 'keterangan' => 'Beasiswa tahfidz']);
    expect($tagihan($b, $spp)->sisa())->toBe(250_000)->and($tagihan($c, $spp)->sisa())->toBe(250_000);

    // 5. Void pembayaran Ahmad: pemisahan tugas, lalu disetujui mudir.
    $ajuan = jalankan(AjukanPembatalan::class, $bendahara, ['subjek_type' => 'pembayaran', 'subjek_id' => $bayarA->data['id'], 'alasan' => 'Salah input santri, uang milik santri lain']);
    $pid = $ajuan->data['persetujuan_id'];
    expect(fn () => jalankan(PutuskanPersetujuan::class, $bendahara, ['id' => $pid, 'keputusan' => 'setujui']))
        ->toThrow(AuthorizationException::class); // bendahara tak berizin memutus
    expect(fn () => jalankan(PutuskanPersetujuan::class, admin(), ['id' => $pid, 'keputusan' => 'setujui']))
        ->not->toThrow(Throwable::class); // super admin (bukan pengaju) boleh
    expect(Pembayaran::query()->withoutGlobalScopes()->find($bayarA->data['id'])->status)->toBe(Pembayaran::BATAL)
        ->and($tagihan($a, $spp)->status)->toBe(StatusTagihan::Belum);

    hariUji('2026-11-12 10:00:00');
    // 6. Kas: beban listrik kecil langsung terposting; belanja besar menunggu persetujuan mudir.
    jalankan(CatatKasTransaksi::class, $bendahara, ['jenis' => 'keluar', 'tanggal' => '2026-11-12', 'unit_id' => $tmi->id,
        'akun_kas_id' => akunUji('1101')->id, 'akun_lawan_id' => akunUji('5202')->id, 'jumlah' => 300_000, 'keterangan' => 'Token listrik asrama']);
    $besar = jalankan(CatatKasTransaksi::class, $bendahara, ['jenis' => 'keluar', 'tanggal' => '2026-11-12', 'unit_id' => $tmi->id,
        'akun_kas_id' => akunUji('1111')->id, 'akun_lawan_id' => akunUji('1504')->id, 'jumlah' => 6_000_000, 'keterangan' => 'Pembelian komputer lab']);
    expect($besar->data['status'])->toBe('menunggu_persetujuan');
    jalankan(PutuskanPersetujuan::class, $mudir, ['id' => $besar->data['persetujuan_id'], 'keputusan' => 'setujui']);
    expect(KasTransaksi::query()->withoutGlobalScopes()->find($besar->data['id'])->status)->toBe(StatusTransaksi::Posted);

    // 7. Opname & rekonsiliasi akhir bulan.
    hariUji('2026-11-30 15:00:00');
    $kasBuku = SaldoAkun::saldo(akunUji('1101'));
    expect($kasBuku)->toBe(2_000_000 + 600_000 - 300_000);
    $opname = jalankan(CatatOpnameKas::class, $bendahara, ['akun_kas_id' => akunUji('1101')->id, 'rincian' => ['100000' => 22, '50000' => 5, '10000' => 4]]);
    expect($opname->data['selisih'])->toBe(2_490_000 - $kasBuku);
    $rekon = jalankan(SimpanRekonsiliasiBank::class, $bendahara, ['akun_kas_id' => akunUji('1111')->id, 'tahun' => 2026, 'bulan' => 11,
        'saldo_rekening_koran' => 10_000_000 + 200_052 - 6_000_000 - 6_500 + 12_000, 'biaya_bank' => 6_500, 'pendapatan_bunga' => 12_000]);
    expect($rekon->data['selisih'])->toBe(0);

    // 8. Tutup buku November (diajukan bendahara, disetujui mudir) lalu periode terkunci.
    hariUji('2026-12-02 08:00:00');
    $tutup = jalankan(AjukanTutupBuku::class, $bendahara, ['tahun' => 2026, 'bulan' => 11]);
    jalankan(PutuskanPersetujuan::class, $mudir, ['id' => $tutup->data['persetujuan_id'], 'keputusan' => 'setujui']);
    expect(PeriodeAkuntansi::query()->where('tahun', 2026)->where('bulan', 11)->first()->ditutup())->toBeTrue();

    expect(fn () => jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $b->id, 'jumlah' => 10_000, 'metode' => 'tunai', 'tanggal' => '2026-11-28']))
        ->toThrow(ValidationException::class);

    // 9. Laporan ISAK 35: seimbang untuk konsolidasi, tiap unit, dan tiap dana.
    expect(jurnalSemuaSeimbang())->toBeTrue();

    foreach ([null, $tmi->id, $smp->id] as $unitId) {
        foreach ([null, Dana::TanpaPembatasan, Dana::DenganPembatasan] as $dana) {
            $lap = LaporanKeuangan::untuk(new FilterLaporan('2026-11-01', '2026-11-30', $unitId, $dana));
            $posisi = $lap->posisiKeuangan();
            expect($posisi['seimbang'])->toBeTrue("posisi {$unitId}/{$dana?->value}")
                ->and($lap->perubahanAsetNeto()['cocok_posisi'])->toBeTrue("aset neto {$unitId}/{$dana?->value}")
                ->and($lap->arusKas()['cocok'])->toBeTrue("arus kas {$unitId}/{$dana?->value}")
                ->and($lap->neracaSaldo()['seimbang'])->toBeTrue("neraca saldo {$unitId}/{$dana?->value}");
        }
    }

    $lap = LaporanKeuangan::untuk(new FilterLaporan('2026-11-01', '2026-11-30'));
    // Pendapatan: SPP 4×500rb + infak 4×100rb − diskon 50rb + kode unik 52 + selisih opname lebih (bila ada) + jasa giro 12rb.
    $pk = $lap->penghasilanKomprehensif();
    expect($pk['dana']['dengan_pembatasan']['total_pendapatan'])->toBe(400_000)
        ->and($lap->riwayatPembatalan())->toHaveCount(1)
        ->and($lap->riwayatPembatalan()[0]['disetujui'])->not->toBeNull();

    // Papan Kendali: integritas hijau setelah siklus.
    $papan = app(PapanKendali::class);

    foreach (['jurnal_seimbang', 'dana_seimbang', 'baris_minimal', 'total_jurnal', 'void_pembalik', 'posting_periode_ditutup', 'pembayaran_tanpa_jurnal', 'tagihan_tanpa_jurnal', 'piutang_subledger', 'terbayar_alokasi', 'status_tagihan', 'saldo_kas_negatif', 'periode_lalu_ditutup'] as $kunci) {
        expect($papan->periksa($kunci)->lampu)->toBe(Lampu::Hijau, $kunci.': '.$papan->periksa($kunci)->pesan);
    }

    expect(Persetujuan::query()->where('status', 'menunggu')->count())->toBe(0)
        ->and(PetaAkun::muat()->ada(PetaAkun::PIUTANG_SANTRI))->toBeTrue();
});
