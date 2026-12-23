<?php

use App\Actions\Keuangan\CatatOpnameKas;
use App\Actions\Keuangan\SimpanSaldoAwal;
use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Actions\Keuangan\TerimaPembayaran;
use App\Checkers\Keuangan\HasilPemeriksaan;
use App\Checkers\Keuangan\PapanKendali;
use App\Enums\Lampu;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;

/*
| Papan Kendali Keuangan (SPEC §9 butir 5): data dasar yang sehat memberi 28 lampu hijau; setiap
| pemeriksaan diuji dengan satu kerusakan yang disengaja (disisipkan langsung ke DB, melewati Action)
| dan harus berubah ke merah/kuning dengan pesan teks.
*/

/** @return array{unit: Unit} */
function papanHijau(): array
{
    hariUji('2026-12-14 09:00:00');
    coaUji();
    $unit = unit();
    $kelas = kelasUji($unit);
    $santri = santriUji($unit, $kelas, ['nama' => 'Santri Papan', 'kode_unik_bayar' => 21]);
    $bendahara = pengguna('bendahara', [$unit]);

    jalankan(SimpanSaldoAwal::class, $bendahara, ['tanggal' => '2026-12-01', 'baris' => [
        ['akun_id' => akunUji('1101')->id, 'saldo' => 2_000_000], ['akun_id' => akunUji('1111')->id, 'saldo' => 9_000_000],
    ], 'seimbangkan' => true]);
    jalankan(TerbitkanTagihanMassal::class, $bendahara, ['unit_id' => $unit->id, 'tagihan_jenis_id' => jenisTagihanUji()->id, 'periode' => '2026-12']);
    jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 200_000, 'metode' => 'tunai']);
    jalankan(CatatOpnameKas::class, $bendahara, ['akun_kas_id' => akunUji('1101')->id, 'saldo_fisik' => 2_200_000]);
    jalankan(CatatOpnameKas::class, $bendahara, ['akun_kas_id' => akunUji('1102')->id, 'saldo_fisik' => 0]);

    return ['unit' => $unit];
}

/**
 * Jurnal mentah langsung ke DB (melewati JurnalPoster) untuk menyimulasikan data rusak.
 *
 * @param  list<array{0: string, 1: int, 2: int, 3?: string}>  $baris  [kode akun, debit, kredit, dana]
 */
function jurnalMentah(string $tanggal, array $baris, ?int $total = null, array $kolom = []): int
{
    $id = DB::table('jurnal')->insertGetId([
        'nomor' => 'UJI-'.uniqid(), 'tanggal' => $tanggal, 'keterangan' => 'Data uji', 'sumber' => 'manual',
        'unit_id' => Unit::query()->value('id'), 'status' => 'posted',
        'total' => $total ?? array_sum(array_column($baris, 1)), 'created_at' => now(), 'updated_at' => now(),
        ...$kolom,
    ]);

    foreach ($baris as $i => $b) {
        DB::table('jurnal_baris')->insert([
            'jurnal_id' => $id, 'akun_id' => akunUji($b[0])->id, 'debit' => $b[1], 'kredit' => $b[2],
            'dana' => $b[3] ?? 'tanpa_pembatasan', 'urutan' => $i,
        ]);
    }

    return $id;
}

function lampu(string $kunci): HasilPemeriksaan
{
    return app(PapanKendali::class)->periksa($kunci);
}

it('data sehat: ke-36 pemeriksaan hijau, masing-masing berjudul, berkategori, dan berpesan', function () {
    papanHijau();
    $hasil = app(PapanKendali::class)->jalankan(true);

    expect($hasil)->toHaveCount(36)
        ->and(count(PapanKendali::PEMERIKSAAN))->toBeGreaterThanOrEqual(25);

    foreach ($hasil as $h) {
        expect($h->lampu)->toBe(Lampu::Hijau, "{$h->kunci}: {$h->pesan}")
            ->and($h->judul)->not->toBe('')
            ->and($h->pesan)->not->toBe('')
            ->and($h->kategori)->toBeIn(['Integritas jurnal', 'Kas & bank', 'Piutang & pembayaran', 'Persetujuan & tutup buku', 'Modul lanjutan']);
    }
});

dataset('kerusakan', [
    // ---- integritas jurnal
    'jurnal tidak seimbang' => ['jurnal_seimbang', Lampu::Merah, fn () => jurnalMentah('2026-12-10', [['5202', 100_000, 0], ['1101', 0, 90_000]])],
    'dana bersilang' => ['dana_seimbang', Lampu::Merah, fn () => jurnalMentah('2026-12-10', [['5202', 100_000, 0, 'tanpa_pembatasan'], ['1101', 0, 100_000, 'dengan_pembatasan']])],
    'jurnal satu baris' => ['baris_minimal', Lampu::Merah, fn () => jurnalMentah('2026-12-10', [['5202', 100_000, 0]])],
    'total header jurnal salah' => ['total_jurnal', Lampu::Merah, fn () => DB::table('jurnal')->limit(1)->update(['total' => DB::raw('total + 1')])],
    'posting ke akun header' => ['akun_header', Lampu::Merah, fn () => jurnalMentah('2026-12-10', [['11', 50_000, 0], ['1101', 0, 50_000]])],
    'void tanpa pembalik' => ['void_pembalik', Lampu::Merah, fn () => DB::table('jurnal')->limit(1)->update(['status' => 'void'])],
    'posting setelah periode ditutup' => ['posting_periode_ditutup', Lampu::Merah, function () {
        DB::table('periode_akuntansi')->insert(['tahun' => 2026, 'bulan' => 11, 'status' => 'ditutup', 'ditutup_pada' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
        jurnalMentah('2026-11-20', [['5202', 10_000, 0], ['1101', 0, 10_000]]);
    }],
    'akun sistem terhapus' => ['akun_sistem', Lampu::Merah, fn () => DB::table('akun')->where('kode_sistem', 'beban_subsidi')->update(['kode_sistem' => null])],
    // ---- kas & bank
    'kas kecil minus' => ['saldo_kas_negatif', Lampu::Merah, fn () => jurnalMentah('2026-12-10', [['5202', 300_000, 0], ['1102', 0, 300_000]])],
    'kas tunai menumpuk' => ['kas_tunai_batas', Lampu::Kuning, fn () => jurnalMentah('2026-12-10', [['1101', 9_000_000, 0], ['4101', 0, 9_000_000]])],
    'opname kas kecil belum' => ['opname_bulan_ini', Lampu::Kuning, fn () => DB::table('opname_kas')->where('akun_kas_id', akunUji('1102')->id)->delete()],
    'opname berselisih' => ['selisih_opname', Lampu::Kuning, fn () => DB::table('opname_kas')->orderByDesc('id')->limit(1)->update(['selisih' => -5_000])],
    'mutasi bank november belum direkonsiliasi' => ['rekonsiliasi_bulan_lalu', Lampu::Kuning, fn () => jurnalMentah('2026-11-15', [['1111', 250_000, 0], ['4101', 0, 250_000]])],
    'rekonsiliasi berselisih' => ['selisih_rekonsiliasi', Lampu::Kuning, fn () => DB::table('rekonsiliasi_bank')->insert([
        'akun_kas_id' => akunUji('1111')->id, 'tahun' => 2026, 'bulan' => 11, 'tanggal' => '2026-11-30', 'saldo_rekening_koran' => 1_000,
        'saldo_buku' => 0, 'selisih' => 1_000, 'created_at' => now(), 'updated_at' => now(),
    ])],
    // ---- piutang & pembayaran
    'pembayaran tanpa jurnal' => ['pembayaran_tanpa_jurnal', Lampu::Merah, fn () => DB::table('pembayaran')->update(['jurnal_id' => null])],
    'tagihan tanpa jurnal' => ['tagihan_tanpa_jurnal', Lampu::Merah, fn () => DB::table('tagihan')->update(['jurnal_id' => null])],
    'tagihan diubah langsung' => ['piutang_subledger', Lampu::Merah, fn () => DB::table('tagihan')->limit(1)->update(['jumlah' => DB::raw('jumlah + 1000')])],
    'terbayar dimanipulasi' => ['terbayar_alokasi', Lampu::Merah, fn () => DB::table('tagihan')->limit(1)->update(['terbayar' => DB::raw('terbayar + 1')])],
    'status lunas palsu' => ['status_tagihan', Lampu::Merah, fn () => DB::table('tagihan')->limit(1)->update(['status' => 'lunas'])],
    'bukti transfer terbengkalai' => ['bukti_transfer_lama', Lampu::Kuning, fn () => DB::table('bukti_transfer')->insert([
        'unit_id' => Unit::query()->value('id'), 'santri_id' => DB::table('santri')->value('id'), 'tanggal_transfer' => '2026-12-09',
        'jumlah_transfer' => 500_021, 'status' => 'menunggu', 'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5),
    ])],
    'piutang menua' => ['piutang_90_hari', Lampu::Kuning, fn () => DB::table('tagihan')->limit(1)->update(['jatuh_tempo' => '2026-08-01'])],
    'jenis bulanan baru belum terbit' => ['tagihan_bulan_ini', Lampu::Kuning, fn () => jenisTagihanUji(null, 'MAKAN', 300_000, '4102')],
    // ---- persetujuan & tutup buku
    'antrean persetujuan' => ['persetujuan_menunggu', Lampu::Kuning, fn () => DB::table('persetujuan')->insert([
        'jenis' => 'transaksi_besar', 'subjek_type' => 'kas_transaksi', 'subjek_id' => 1, 'ringkasan' => 'Uji', 'nominal' => 6_000_000,
        'status' => 'menunggu', 'created_at' => now(), 'updated_at' => now(),
    ])],
    'persetujuan basi' => ['persetujuan_lama', Lampu::Kuning, fn () => DB::table('persetujuan')->insert([
        'jenis' => 'pembatalan', 'subjek_type' => 'pembayaran', 'subjek_id' => 1, 'ringkasan' => 'Uji', 'nominal' => 1,
        'status' => 'menunggu', 'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5),
    ])],
    'transaksi dipecah di bawah ambang' => ['pemecahan_transaksi', Lampu::Kuning, function () {
        foreach ([1, 2] as $i) {
            DB::table('kas_transaksi')->insert([
                'nomor' => "BKK-UJI-{$i}", 'unit_id' => Unit::query()->value('id'), 'tanggal' => '2026-12-12', 'jenis' => 'keluar',
                'akun_kas_id' => akunUji('1111')->id, 'akun_lawan_id' => akunUji('1504')->id, 'jumlah' => 3_000_000,
                'keterangan' => 'Laptop bagian '.$i, 'status' => 'posted', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }],
    'november belum ditutup' => ['periode_lalu_ditutup', Lampu::Kuning, fn () => DB::table('periode_akuntansi')->insert(['tahun' => 2026, 'bulan' => 11, 'status' => 'terbuka', 'created_at' => now(), 'updated_at' => now()])],
    'tahun 2025 belum ditutup' => ['tahun_lalu_ditutup', Lampu::Kuning, fn () => jurnalMentah('2025-06-01', [['5202', 10_000, 0], ['1101', 0, 10_000]])],
    'saldo awal belum diposting' => ['saldo_awal', Lampu::Kuning, fn () => DB::table('jurnal')->where('sumber', 'saldo_awal')->update(['sumber' => 'manual'])],
    // Fase 7 — subledger, penyusutan, penggajian, webhook.
    'titipan dijurnal tanpa subledger' => ['titipan_subledger', Lampu::Merah, fn () => jurnalMentah('2026-12-10', [['1111', 50_000, 0], ['2104', 0, 50_000]])],
    'tabungan dijurnal tanpa rekening' => ['tabungan_subledger', Lampu::Merah, fn () => jurnalMentah('2026-12-10', [['1111', 75_000, 0], ['2106', 0, 75_000]])],
    'saldo koperasi dijurnal tanpa mutasi' => ['saldo_santri_subledger', Lampu::Merah, fn () => jurnalMentah('2026-12-10', [['1111', 40_000, 0], ['2107', 0, 40_000]])],
    'saldo pegawai dijurnal tanpa mutasi' => ['saldo_pegawai_subledger', Lampu::Merah, fn () => jurnalMentah('2026-12-10', [['1111', 25_000, 0], ['2108', 0, 25_000]])],
    'persediaan dijurnal tanpa stok' => ['persediaan_subledger', Lampu::Kuning, fn () => jurnalMentah('2026-12-10', [['1301', 30_000, 0], ['1111', 0, 30_000]])],
    'aset belum disusutkan' => ['aset_belum_disusutkan', Lampu::Kuning, fn () => DB::table('aset_tetap')->insert([
        'kode' => 'AT-UJI', 'nama' => 'Proyektor', 'kategori' => 'peralatan', 'akun_aset_id' => akunUji('1504')->id, 'tanggal_perolehan' => '2026-09-10',
        'harga_perolehan' => 1_200_000, 'umur_bulan' => 12, 'cara_perolehan' => 'saldo_awal', 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()])],
    'gaji diposting tanpa jurnal' => ['gaji_tanpa_jurnal', Lampu::Merah, fn () => DB::table('gaji_periode')->insert([
        'nomor' => 'GJ-UJI', 'tahun' => 2026, 'bulan' => 11, 'status' => 'diposting', 'created_at' => now(), 'updated_at' => now()])],
    'webhook bertanda tangan palsu' => ['webhook_galat', Lampu::Kuning, fn () => DB::table('payment_gateway_events')->insert([
        'gateway' => 'midtrans', 'event_id' => 'palsu-1', 'payload' => '{}', 'signature_valid' => false, 'hasil' => 'ditolak_signature', 'created_at' => now(), 'updated_at' => now()])],
]);

it('setiap pemeriksaan menyala saat datanya dirusak', function (string $kunci, Lampu $harapan, Closure $rusak) {
    papanHijau();
    expect(lampu($kunci)->lampu)->toBe(Lampu::Hijau);

    $rusak();
    $h = lampu($kunci);

    expect($h->lampu)->toBe($harapan, "{$kunci}: {$h->pesan}")
        ->and($h->pesan)->not->toBe('');
})->with('kerusakan');

it('setiap kunci pemeriksaan punya kasus kerusakan di dataset', function () {
    $sumber = (string) file_get_contents(__FILE__);

    foreach (array_keys(PapanKendali::PEMERIKSAAN) as $k) {
        expect($sumber)->toContain("['{$k}', Lampu::");
    }
});

it('hasil di-cache singkat; "Periksa ulang" menghitung ulang', function () {
    papanHijau();
    $papan = app(PapanKendali::class);
    $awal = collect($papan->jalankan(true))->firstWhere('kunci', 'persetujuan_menunggu');

    DB::table('persetujuan')->insert(['jenis' => 'tutup_buku', 'subjek_type' => 'periode_akuntansi', 'subjek_id' => 1, 'ringkasan' => 'Uji', 'status' => 'menunggu', 'created_at' => now(), 'updated_at' => now()]);

    expect(collect($papan->jalankan())->firstWhere('kunci', 'persetujuan_menunggu')->lampu)->toBe($awal->lampu);

    PapanKendali::lupakan();
    expect(collect($papan->jalankan())->firstWhere('kunci', 'persetujuan_menunggu')->lampu)->toBe(Lampu::Kuning);
});
