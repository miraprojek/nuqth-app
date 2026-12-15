<?php

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\JurnalUmum;
use App\Accounting\PostingRules\Pembalik;
use App\Accounting\PostingRules\PembayaranDiterima;
use App\Accounting\PostingRules\PenutupanTahun;
use App\Accounting\PostingRules\PenyesuaianRekonsiliasi;
use App\Accounting\PostingRules\PotonganTagihan;
use App\Accounting\PostingRules\SaldoAwal;
use App\Accounting\PostingRules\SelisihOpname;
use App\Accounting\PostingRules\TagihanTerbit;
use App\Accounting\PostingRules\TransaksiKas;
use App\Accounting\Rupiah;
use App\Enums\Dana;
use App\Enums\JenisKas;
use App\Enums\JenisPotongan;
use App\Enums\SumberJurnal;

/*
| Uji unit murni (tanpa DB): setiap PostingRule menghasilkan DraftJurnal yang seimbang total & per dana
| (SPEC §9 butir 9). Id akun fiktif; PetaAkun dibuat dari larik.
*/

const AKUN_KAS = 101;
const AKUN_BANK = 111;
const AKUN_PEND_SPP = 401;
const AKUN_PEND_INFAK = 402;
const AKUN_BEBAN_LISTRIK = 502;

function petaUji(): PetaAkun
{
    return new PetaAkun([
        PetaAkun::PIUTANG_SANTRI => 121, PetaAkun::KAS_TUNAI => AKUN_KAS, PetaAkun::BANK_UTAMA => AKUN_BANK,
        PetaAkun::PENDAPATAN_LAIN => 490, PetaAkun::POTONGAN_PENDAPATAN => 491, PetaAkun::BEBAN_BEASISWA => 560,
        PetaAkun::BEBAN_SUBSIDI => 561, PetaAkun::BEBAN_SELISIH_KAS => 570, PetaAkun::BEBAN_ADMIN_BANK => 571,
        PetaAkun::PENDAPATAN_JASA_GIRO => 492, PetaAkun::ASET_NETO_TANPA => 301, PetaAkun::ASET_NETO_DENGAN => 302,
    ]);
}

function harusSeimbang(?DraftJurnal $d, int $total): void
{
    expect($d)->not->toBeNull()
        ->and($d->galat())->toBe([])
        ->and($d->seimbang())->toBeTrue()
        ->and($d->totalDebit())->toBe($total)
        ->and($d->totalKredit())->toBe($total)
        ->and(array_filter($d->selisihPerDana()))->toBe([]);
}

it('TagihanTerbit: piutang di debit, pendapatan per dana di kredit', function () {
    $d = TagihanTerbit::entri(petaUji(), '2026-12-01', 1, 'SPP Desember', [
        ['jumlah' => 500_000, 'akun_pendapatan_id' => AKUN_PEND_SPP, 'dana' => Dana::TanpaPembatasan],
        ['jumlah' => 100_000, 'akun_pendapatan_id' => AKUN_PEND_INFAK, 'dana' => Dana::DenganPembatasan],
    ], 'tagihan_batch', 9);

    harusSeimbang($d, 600_000);
    expect($d->sumber)->toBe(SumberJurnal::Tagihan);
});

it('PembayaranDiterima: kas di debit termasuk kode unik; piutang & pendapatan lain di kredit', function () {
    $d = PembayaranDiterima::entri(petaUji(), '2026-12-05', 1, AKUN_BANK, [
        ['jumlah' => 300_000, 'dana' => Dana::TanpaPembatasan],
        ['jumlah' => 50_000, 'dana' => Dana::DenganPembatasan],
    ], 37, 'Transfer', 5);

    harusSeimbang($d, 350_037);
});

it('PotonganTagihan: diskon, beasiswa, dan subsidi seimbang pada dana tagihan', function (JenisPotongan $jenis, Dana $dana) {
    harusSeimbang(PotonganTagihan::entri(petaUji(), '2026-12-06', 1, $jenis, 75_000, $dana, 'Potongan', 3), 75_000);
})->with([
    'diskon' => [JenisPotongan::Diskon, Dana::TanpaPembatasan],
    'beasiswa' => [JenisPotongan::Beasiswa, Dana::TanpaPembatasan],
    'subsidi dana terikat' => [JenisPotongan::Subsidi, Dana::DenganPembatasan],
]);

it('TransaksiKas: masuk, keluar, dan mutasi antarkas seimbang', function (JenisKas $jenis, int $lawan) {
    harusSeimbang(TransaksiKas::entri($jenis, '2026-12-07', 1, AKUN_KAS, $lawan, 1_250_000, Dana::TanpaPembatasan, 'Kas', 4), 1_250_000);
})->with([
    'masuk' => [JenisKas::Masuk, AKUN_PEND_SPP],
    'keluar' => [JenisKas::Keluar, AKUN_BEBAN_LISTRIK],
    'mutasi ke bank' => [JenisKas::Mutasi, AKUN_BANK],
]);

it('JurnalUmum: seimbang diterima; tidak seimbang, satu baris, atau dua sisi ditolak', function () {
    harusSeimbang(JurnalUmum::entri('2026-12-08', 1, 'Koreksi', [
        ['akun_id' => AKUN_BEBAN_LISTRIK, 'debit' => 200_000],
        ['akun_id' => AKUN_KAS, 'kredit' => 200_000],
    ]), 200_000);

    expect(JurnalUmum::entri('2026-12-08', 1, 'x', [['akun_id' => AKUN_BEBAN_LISTRIK, 'debit' => 200_000], ['akun_id' => AKUN_KAS, 'kredit' => 150_000]])->seimbang())->toBeFalse()
        ->and(JurnalUmum::entri('2026-12-08', 1, 'x', [['akun_id' => AKUN_KAS, 'debit' => 1]])->galat())->toContain('Jurnal minimal dua baris.')
        ->and(JurnalUmum::entri('2026-12-08', 1, 'x', [['akun_id' => AKUN_KAS, 'debit' => 5, 'kredit' => 5], ['akun_id' => AKUN_BANK, 'debit' => 0]])->seimbang())->toBeFalse()
        // Total seimbang tetapi dana bersilang → ditolak.
        ->and(JurnalUmum::entri('2026-12-08', 1, 'x', [
            ['akun_id' => AKUN_KAS, 'debit' => 100, 'dana' => 'tanpa_pembatasan'],
            ['akun_id' => AKUN_PEND_INFAK, 'kredit' => 100, 'dana' => 'dengan_pembatasan'],
        ])->seimbang())->toBeFalse();
});

it('SaldoAwal: penyeimbang ke aset neto per dana; tanpa penyeimbang bisa tidak seimbang', function () {
    $saldo = [
        ['akun_id' => AKUN_KAS, 'normal_debit' => true, 'saldo' => 2_000_000],
        ['akun_id' => AKUN_BANK, 'normal_debit' => true, 'saldo' => 8_000_000, 'dana' => Dana::DenganPembatasan],
        ['akun_id' => 211, 'normal_debit' => false, 'saldo' => 500_000],
    ];

    harusSeimbang(SaldoAwal::entri(petaUji(), '2026-01-01', $saldo, true), 10_000_000);
    expect(SaldoAwal::entri(petaUji(), '2026-01-01', $saldo, false)->seimbang())->toBeFalse();
});

it('SelisihOpname: kurang → beban selisih; lebih → pendapatan lain; nol → tanpa jurnal', function () {
    harusSeimbang(SelisihOpname::entri(petaUji(), '2026-12-31', AKUN_KAS, -15_000, 1), 15_000);
    harusSeimbang(SelisihOpname::entri(petaUji(), '2026-12-31', AKUN_KAS, 7_000, 1), 7_000);
    expect(SelisihOpname::entri(petaUji(), '2026-12-31', AKUN_KAS, 0, 1))->toBeNull();
});

it('PenyesuaianRekonsiliasi: biaya admin & jasa giro dijurnal; nol → tanpa jurnal', function () {
    harusSeimbang(PenyesuaianRekonsiliasi::entri(petaUji(), '2026-11-30', AKUN_BANK, 6_500, 12_000, 1), 18_500);
    expect(PenyesuaianRekonsiliasi::entri(petaUji(), '2026-11-30', AKUN_BANK, 0, 0, 1))->toBeNull();
});

it('Pembalik: membalik tiap baris sehingga jurnal asal + pembalik = nol per akun', function () {
    $asal = [
        ['akun_id' => 121, 'debit' => 600_000, 'kredit' => 0, 'dana' => Dana::TanpaPembatasan],
        ['akun_id' => AKUN_PEND_SPP, 'debit' => 0, 'kredit' => 600_000, 'dana' => Dana::TanpaPembatasan],
        ['akun_id' => 121, 'debit' => 0, 'kredit' => 100_000, 'dana' => Dana::DenganPembatasan, 'santri_id' => 4],
        ['akun_id' => AKUN_PEND_INFAK, 'debit' => 100_000, 'kredit' => 0, 'dana' => Dana::DenganPembatasan],
    ];
    $d = Pembalik::entri(10, 'JU-202612-0001', '2026-12-09', 1, $asal, 'Salah input', 'jurnal', 10);

    harusSeimbang($d, 700_000);
    expect($d->sumber)->toBe(SumberJurnal::Pembatalan)->and($d->voidOfId)->toBe(10);

    $net = [];
    foreach ($asal as $b) {
        $net[$b['akun_id']] = ($net[$b['akun_id']] ?? 0) + $b['debit'] - $b['kredit'];
    }
    foreach ($d->baris as $b) {
        $net[$b->akunId] += $b->bersih();
    }
    expect(array_filter($net))->toBe([]);
});

it('PenutupanTahun: menolkan pendapatan & beban, surplus per dana ke aset neto', function () {
    $d = PenutupanTahun::entri(petaUji(), '2026-12-31', 2026, [
        ['akun_id' => AKUN_PEND_SPP, 'dana' => Dana::TanpaPembatasan, 'bersih' => -9_000_000],
        ['akun_id' => AKUN_BEBAN_LISTRIK, 'dana' => Dana::TanpaPembatasan, 'bersih' => 7_500_000],
        ['akun_id' => AKUN_PEND_INFAK, 'dana' => Dana::DenganPembatasan, 'bersih' => -2_000_000],
        ['akun_id' => 503, 'dana' => Dana::DenganPembatasan, 'bersih' => 2_600_000],
    ], 1);

    harusSeimbang($d, 11_600_000);
    $neto = collect($d->baris)->filter(fn ($b) => in_array($b->akunId, [301, 302], true))->mapWithKeys(fn ($b) => [$b->akunId => $b->bersih()])->all();
    expect($neto)->toBe([301 => -1_500_000, 302 => 600_000])
        ->and(PenutupanTahun::entri(petaUji(), '2026-12-31', 2026, []))->toBeNull();
});

it('akun sistem yang belum ada memberi pesan jelas', function () {
    (new PetaAkun([]))->id(PetaAkun::KAS_TUNAI);
})->throws(RuntimeException::class, 'ProductionSeeder');

it('format rupiah & terbilang untuk kwitansi', function () {
    expect(Rupiah::format(1_250_000))->toBe('Rp1.250.000')
        ->and(Rupiah::format(-5_000))->toBe('−Rp5.000')
        ->and(Rupiah::angka(-1_250_000))->toBe('(1.250.000)')
        ->and(Rupiah::terbilang(0))->toBe('nol rupiah')
        ->and(Rupiah::terbilang(1_250_000))->toBe('satu juta dua ratus lima puluh ribu rupiah')
        ->and(Rupiah::terbilang(500_037))->toBe('lima ratus ribu tiga puluh tujuh rupiah')
        ->and(Rupiah::terbilang(111_011))->toBe('seratus sebelas ribu sebelas rupiah')
        ->and(Rupiah::terbilang(1_001_000_000))->toBe('satu miliar satu juta rupiah');
});
