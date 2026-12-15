<?php

use App\Accounting\JurnalPoster;
use App\Accounting\Pembatalan;
use App\Accounting\PostingRules\JurnalUmum;
use App\Actions\Keuangan\AjukanPembatalan;
use App\Actions\Keuangan\BuatJurnalUmum;
use App\Actions\Keuangan\CatatKasTransaksi;
use App\Actions\Keuangan\PutuskanPersetujuan;
use App\Actions\Keuangan\SimpanSaldoAwal;
use App\Agent\ActionResult;
use App\Agent\Risk;
use App\Enums\StatusTransaksi;
use App\Models\AuditLog;
use App\Models\Jurnal;
use App\Models\JurnalBaris;
use App\Models\KasTransaksi;
use App\Models\PeriodeAkuntansi;
use Illuminate\Validation\ValidationException;

/*
| Aturan keras keuangan (SPEC §7.6 & §9): jurnal seimbang, tidak bisa diedit/dihapus, periode tertutup
| terkunci, transaksi besar & void wajib persetujuan pejabat lain, risiko agen dibatasi, semua teraudit.
*/

beforeEach(function () {
    hariUji('2026-12-14 09:00:00');
    coaUji();
    $this->unit = unit();
    $this->bendahara = pengguna('bendahara', [$this->unit]);
    $this->mudir = pengguna('mudir', [$this->unit]);
    jalankan(SimpanSaldoAwal::class, $this->bendahara, ['tanggal' => '2026-12-01', 'baris' => [
        ['akun_id' => akunUji('1101')->id, 'saldo' => 3_000_000], ['akun_id' => akunUji('1111')->id, 'saldo' => 20_000_000],
    ], 'seimbangkan' => true]);
});

function kasUji(object $tes, mixed $aktor, int $jumlah, string $kas = '1111', string $lawan = '1504'): ActionResult
{
    return jalankan(CatatKasTransaksi::class, $aktor, ['jenis' => 'keluar', 'unit_id' => $tes->unit->id,
        'akun_kas_id' => akunUji($kas)->id, 'akun_lawan_id' => akunUji($lawan)->id, 'jumlah' => $jumlah, 'keterangan' => 'Peralatan']);
}

it('JurnalPoster menolak draf tidak seimbang dan tidak menyimpan apa pun', function () {
    $sebelum = Jurnal::query()->count();
    $draft = JurnalUmum::entri('2026-12-10', $this->unit->id, 'Rusak', [
        ['akun_id' => akunUji('5202')->id, 'debit' => 100_000], ['akun_id' => akunUji('1101')->id, 'kredit' => 90_000],
    ]);

    expect(fn () => app(JurnalPoster::class)->posting($draft))->toThrow(ValidationException::class)
        ->and(Jurnal::query()->count())->toBe($sebelum)
        ->and(jurnalSemuaSeimbang())->toBeTrue();
});

it('jurnal terposting tidak bisa diubah atau dihapus', function () {
    $j = Jurnal::query()->firstOrFail();

    expect(fn () => $j->forceFill(['keterangan' => 'diubah'])->save())->toThrow(LogicException::class)
        ->and(fn () => $j->fresh()->delete())->toThrow(LogicException::class)
        ->and(fn () => JurnalBaris::query()->firstOrFail()->forceFill(['debit' => 1])->save())->toThrow(LogicException::class)
        ->and(fn () => JurnalBaris::query()->firstOrFail()->delete())->toThrow(LogicException::class);
});

it('periode ditutup menolak posting bertanggal di dalamnya', function () {
    PeriodeAkuntansi::query()->create(['tahun' => 2026, 'bulan' => 11, 'status' => PeriodeAkuntansi::DITUTUP, 'ditutup_pada' => now()]);

    expect(fn () => jalankan(BuatJurnalUmum::class, $this->bendahara, ['tanggal' => '2026-11-20', 'unit_id' => $this->unit->id, 'keterangan' => 'Koreksi November', 'baris' => [
        ['akun_id' => akunUji('5202')->id, 'debit' => 50_000], ['akun_id' => akunUji('1101')->id, 'kredit' => 50_000],
    ]]))->toThrow(ValidationException::class)
        ->and(Jurnal::query()->whereDate('tanggal', '2026-11-20')->exists())->toBeFalse();
});

it('transaksi ≥ ambang menunggu persetujuan; pengaju tidak boleh memutus pengajuannya sendiri', function () {
    $admin = admin();
    $kecil = kasUji($this, $admin, 4_999_999);
    expect(KasTransaksi::query()->findOrFail($kecil->data['id'])->status)->toBe(StatusTransaksi::Posted);

    $besar = kasUji($this, $admin, 5_000_000);
    $kas = KasTransaksi::query()->findOrFail($besar->data['id']);
    expect($kas->status)->toBe(StatusTransaksi::MenungguPersetujuan)->and($kas->jurnal_id)->toBeNull();

    // Super Admin berizin memutus, tetapi pengajuan ini miliknya sendiri → ditolak (pemisahan tugas).
    expect(fn () => jalankan(PutuskanPersetujuan::class, $admin, ['id' => $besar->data['persetujuan_id'], 'keputusan' => 'setujui']))
        ->toThrow(ValidationException::class, 'pejabat lain');
    expect($kas->fresh()->status)->toBe(StatusTransaksi::MenungguPersetujuan);

    jalankan(PutuskanPersetujuan::class, $this->mudir, ['id' => $besar->data['persetujuan_id'], 'keputusan' => 'setujui']);
    expect($kas->fresh()->status)->toBe(StatusTransaksi::Posted)->and($kas->fresh()->jurnal_id)->not->toBeNull();

    $ditolak = kasUji($this, $admin, 7_000_000);
    jalankan(PutuskanPersetujuan::class, $this->mudir, ['id' => $ditolak->data['persetujuan_id'], 'keputusan' => 'tolak', 'catatan' => 'Belum dianggarkan']);
    expect(KasTransaksi::query()->findOrFail($ditolak->data['id'])->status)->toBe(StatusTransaksi::Ditolak)
        ->and(jurnalSemuaSeimbang())->toBeTrue();
});

it('void transaksi kas: buku tidak berubah sampai disetujui; persetujuan membuat jurnal pembalik', function () {
    $kas = KasTransaksi::query()->findOrFail(kasUji($this, $this->bendahara, 150_000, '1101', '5202')->data['id']);
    $p = jalankan(AjukanPembatalan::class, $this->bendahara, ['subjek_type' => Pembatalan::KAS, 'subjek_id' => $kas->id, 'alasan' => 'Salah akun beban dipilih']);

    expect($kas->fresh()->status)->toBe(StatusTransaksi::Posted)
        ->and(Jurnal::query()->findOrFail($kas->jurnal_id)->status)->toBe(Jurnal::POSTED);

    jalankan(PutuskanPersetujuan::class, $this->mudir, ['id' => $p->data['persetujuan_id'], 'keputusan' => 'setujui']);
    $asal = Jurnal::query()->findOrFail($kas->jurnal_id);

    expect($kas->fresh()->status)->toBe(StatusTransaksi::Batal)
        ->and($asal->status)->toBe(Jurnal::VOID)
        ->and($asal->dibalik_oleh_id)->not->toBeNull()
        ->and(Jurnal::query()->findOrFail($asal->dibalik_oleh_id)->void_of_id)->toBe($asal->id)
        ->and(jurnalSemuaSeimbang())->toBeTrue();
});

it('agen AI tidak dapat langsung menjalankan aksi keuangan R3 (saldo awal, putuskan persetujuan)', function () {
    $agen = agentActor(Risk::R2);

    $saldo = jalankan(SimpanSaldoAwal::class, $agen, ['tanggal' => '2026-12-01', 'baris' => [['akun_id' => akunUji('1102')->id, 'saldo' => 1]], 'seimbangkan' => true]);
    expect($saldo->isOk())->toBeFalse();

    $kas = kasUji($this, $this->bendahara, 6_000_000);
    $putus = jalankan(PutuskanPersetujuan::class, $agen, ['id' => $kas->data['persetujuan_id'], 'keputusan' => 'setujui']);

    expect($putus->isOk())->toBeFalse()
        ->and(KasTransaksi::query()->findOrFail($kas->data['id'])->status)->toBe(StatusTransaksi::MenungguPersetujuan);
});

it('aksi keuangan tertulis di audit log', function () {
    $kas = kasUji($this, $this->bendahara, 150_000, '1101', '5202');
    jalankan(AjukanPembatalan::class, $this->bendahara, ['subjek_type' => Pembatalan::KAS, 'subjek_id' => $kas->data['id'], 'alasan' => 'Salah akun beban dipilih']);

    expect(AuditLog::query()->where('action', 'like', 'keuangan.%')->pluck('action')->all())
        ->toContain('keuangan.simpan_saldo_awal', 'keuangan.catat_kas_transaksi', 'keuangan.ajukan_pembatalan');
});
