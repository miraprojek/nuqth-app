<?php

use App\Accounting\Titipan;
use App\Actions\Keuangan\AjukanPembatalan;
use App\Actions\Keuangan\BuatInvoiceGateway;
use App\Actions\Keuangan\KembalikanTitipan;
use App\Actions\Keuangan\PakaiTitipan;
use App\Actions\Keuangan\TerbitkanKwitansiDaring;
use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Actions\Keuangan\TerimaPembayaran;
use App\Enums\MetodeBayar;
use App\Enums\StatusDokumen;
use App\Enums\StatusTagihan;
use App\Models\PaymentGatewayEvent;
use App\Models\PaymentInvoice;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Queries\Keuangan\SaldoAkun;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Fase 7: titipan lebih bayar (D-082) & payment gateway sandbox (D-083).
 */
function siapkanTagihan(string $periode = '2026-11'): array
{
    $tmi = unit('TMI', 'tmi');
    $bendahara = pengguna('bendahara');
    $santri = santriUji($tmi, attrs: ['nama' => 'Ahmad']);
    $spp = jenisTagihanUji();
    jalankan(TerbitkanTagihanMassal::class, $bendahara, ['unit_id' => $tmi->id, 'tagihan_jenis_id' => $spp->id, 'periode' => $periode]);

    return [$tmi, $bendahara, $santri, $spp];
}

function tagihanSantri(int $santriId): Tagihan
{
    return Tagihan::query()->withoutGlobalScopes()->where('santri_id', $santriId)->orderByDesc('id')->firstOrFail();
}

it('mencatat lebih bayar sebagai titipan, memakainya untuk tagihan berikutnya, dan menjaga jurnal seimbang', function () {
    hariUji('2026-11-05 08:00:00');
    coaUji();
    [$tmi, $bendahara, $santri, $spp] = siapkanTagihan();

    expect(fn () => jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 700_000, 'metode' => 'tunai']))
        ->toThrow(ValidationException::class);

    $hasil = jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 700_000, 'metode' => 'tunai', 'lebih_jadi_titipan' => true]);
    $p = Pembayaran::query()->withoutGlobalScopes()->findOrFail($hasil->data['id']);

    expect($p->jumlah)->toBe(500_000)->and($p->titipan)->toBe(200_000)->and($p->jumlah_diterima)->toBe(700_000)
        ->and(tagihanSantri($santri->id)->status)->toBe(StatusTagihan::Lunas)
        ->and(Titipan::saldo($santri->id))->toBe(200_000)
        ->and(SaldoAkun::saldo(akunUji('2104')))->toBe(200_000);
    expect(jurnalSemuaSeimbang())->toBeTrue();

    // Bulan berikutnya: titipan dialokasikan ke tagihan baru.
    hariUji('2026-12-02 08:00:00');
    jalankan(TerbitkanTagihanMassal::class, $bendahara, ['unit_id' => $tmi->id, 'tagihan_jenis_id' => $spp->id, 'periode' => '2026-12']);
    $pakai = jalankan(PakaiTitipan::class, $bendahara, ['santri_id' => $santri->id]);

    $baru = tagihanSantri($santri->id);
    expect($baru->terbayar)->toBe(200_000)->and($baru->status)->toBe(StatusTagihan::Sebagian)
        ->and(Titipan::saldo($santri->id))->toBe(0)
        ->and(Pembayaran::query()->withoutGlobalScopes()->find($pakai->data['pembayaran_id'])->metode)->toBe(MetodeBayar::Titipan)
        ->and(SaldoAkun::saldo(akunUji('2104')))->toBe(0);
    expect(jurnalSemuaSeimbang())->toBeTrue();

    // Pembayaran asal tidak boleh dibatalkan karena titipannya sudah terpakai.
    expect(fn () => jalankan(AjukanPembatalan::class, $bendahara, ['subjek_type' => 'pembayaran', 'subjek_id' => $p->id, 'alasan' => 'Salah input nominal pembayaran']))
        ->toThrow(ValidationException::class);
});

it('mengembalikan titipan ke wali dan menolak melebihi saldo', function () {
    hariUji('2026-11-05 08:00:00');
    coaUji();
    [, $bendahara, $santri] = siapkanTagihan();
    jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 600_000, 'metode' => 'tunai', 'lebih_jadi_titipan' => true]);

    expect(fn () => jalankan(KembalikanTitipan::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 150_000, 'keterangan' => 'Dikembalikan']))
        ->toThrow(ValidationException::class);
    jalankan(KembalikanTitipan::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 100_000, 'keterangan' => 'Dikembalikan tunai']);

    expect(Titipan::saldo($santri->id))->toBe(0)->and(SaldoAkun::saldo(akunUji('2104')))->toBe(0);
    expect(jurnalSemuaSeimbang())->toBeTrue();
});

function aktifkanMidtrans(): void
{
    app(Settings::class)->set('keuangan.gateway', 'midtrans');
    config(['services.midtrans.server_key' => 'SB-Mid-server-UJI', 'services.midtrans.production' => false]);
}

function webhookMidtrans(PaymentInvoice $inv, string $status = 'settlement', string $trx = 'trx-1', ?int $jumlah = null, ?string $sig = null): array
{
    $gross = number_format($jumlah ?? $inv->jumlah, 2, '.', '');
    $kode = $status === 'settlement' ? '200' : '201';

    return [
        'transaction_id' => $trx, 'order_id' => $inv->nomor, 'transaction_status' => $status, 'status_code' => $kode,
        'gross_amount' => $gross, 'payment_type' => 'bank_transfer', 'fraud_status' => 'accept',
        'signature_key' => $sig ?? hash('sha512', $inv->nomor.$kode.$gross.'SB-Mid-server-UJI'),
    ];
}

it('membuat VA Midtrans sandbox lalu webhook settlement melunasi tagihan secara idempoten', function () {
    hariUji('2026-11-05 08:00:00');
    coaUji();
    Storage::fake('local');
    aktifkanMidtrans();
    [, $bendahara, $santri] = siapkanTagihan();

    Http::fake(['api.sandbox.midtrans.com/v2/charge' => Http::response([
        'status_code' => '201', 'transaction_id' => 'trx-1', 'va_numbers' => [['bank' => 'bni', 'va_number' => '9881234567']],
    ])]);

    $hasil = jalankan(BuatInvoiceGateway::class, $bendahara, ['santri_id' => $santri->id, 'metode' => 'va', 'bank' => 'bni']);
    $inv = PaymentInvoice::query()->withoutGlobalScopes()->findOrFail($hasil->data['id']);

    expect($inv->status)->toBe(StatusDokumen::Menunggu)->and($inv->va_number)->toBe('9881234567')->and($inv->jumlah)->toBe(500_000);
    Http::assertSent(fn ($r) => $r->url() === 'https://api.sandbox.midtrans.com/v2/charge' && $r['transaction_details']['order_id'] === $inv->nomor);

    $this->postJson('/webhook/pembayaran/midtrans', webhookMidtrans($inv))->assertOk()->assertJson(['hasil' => 'diproses']);

    $inv->refresh();
    $p = Pembayaran::query()->withoutGlobalScopes()->where('payment_invoice_id', $inv->id)->sole();
    expect($inv->status)->toBe(StatusDokumen::Dibayar)
        ->and(tagihanSantri($santri->id)->status)->toBe(StatusTagihan::Lunas)
        ->and($p->metode)->toBe(MetodeBayar::Gateway)
        ->and($p->akun_kas_id)->toBe(akunUji('1113')->id)
        ->and($p->ref_gateway)->toBe('trx-1');
    Storage::disk('local')->assertExists(TerbitkanKwitansiDaring::path($p));
    expect(jurnalSemuaSeimbang())->toBeTrue();

    // Kiriman ulang yang sama → tidak dicatat dua kali.
    $this->postJson('/webhook/pembayaran/midtrans', webhookMidtrans($inv))->assertOk()->assertJson(['hasil' => 'duplikat']);
    expect(Pembayaran::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(PaymentGatewayEvent::query()->count())->toBe(1);
});

it('menolak webhook bersignature salah tanpa menyentuh tagihan', function () {
    hariUji('2026-11-05 08:00:00');
    coaUji();
    aktifkanMidtrans();
    [, $bendahara, $santri] = siapkanTagihan();
    Http::fake(['*' => Http::response(['status_code' => '201', 'transaction_id' => 'trx-9', 'va_numbers' => [['va_number' => '1']]])]);
    $inv = PaymentInvoice::query()->withoutGlobalScopes()->findOrFail(
        jalankan(BuatInvoiceGateway::class, $bendahara, ['santri_id' => $santri->id, 'metode' => 'va'])->data['id']);

    $this->postJson('/webhook/pembayaran/midtrans', webhookMidtrans($inv, trx: 'trx-9', sig: str_repeat('a', 128)))->assertForbidden();

    $event = PaymentGatewayEvent::query()->sole();
    expect($event->signature_valid)->toBeFalse()->and($event->hasil)->toBe('ditolak_signature')
        ->and(Pembayaran::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(tagihanSantri($santri->id)->status)->toBe(StatusTagihan::Belum);

    // Event asli tetap dapat diproses (kunci event_id tidak terkunci oleh kiriman palsu).
    $this->postJson('/webhook/pembayaran/midtrans', webhookMidtrans($inv, trx: 'trx-9'))->assertOk();
    expect(tagihanSantri($santri->id)->status)->toBe(StatusTagihan::Lunas);
});

it('menyimpan kelebihan pembayaran daring sebagai titipan dan mengabaikan notifikasi lunas kedua', function () {
    hariUji('2026-11-05 08:00:00');
    coaUji();
    aktifkanMidtrans();
    [, $bendahara, $santri] = siapkanTagihan();
    Http::fake(['*' => Http::response(['status_code' => '201', 'transaction_id' => 'trx-2', 'va_numbers' => [['va_number' => '1']]])]);
    $inv = PaymentInvoice::query()->withoutGlobalScopes()->findOrFail(
        jalankan(BuatInvoiceGateway::class, $bendahara, ['santri_id' => $santri->id, 'metode' => 'va', 'jumlah' => 650_000])->data['id']);

    $this->postJson('/webhook/pembayaran/midtrans', webhookMidtrans($inv, trx: 'trx-2'))->assertOk();
    expect(Titipan::saldo($santri->id))->toBe(150_000);

    $this->postJson('/webhook/pembayaran/midtrans', webhookMidtrans($inv, trx: 'trx-3'))->assertOk()->assertJson(['hasil' => 'diabaikan']);
    expect(Pembayaran::query()->withoutGlobalScopes()->count())->toBe(1);
    expect(jurnalSemuaSeimbang())->toBeTrue();
});

it('memverifikasi token callback Xendit dan menandai invoice kedaluwarsa', function () {
    hariUji('2026-11-05 08:00:00');
    coaUji();
    app(Settings::class)->set('keuangan.gateway', 'xendit');
    config(['services.xendit.secret_key' => 'xnd_development_UJI', 'services.xendit.callback_token' => 'token-uji']);
    [, $bendahara, $santri] = siapkanTagihan();
    Http::fake(['api.xendit.co/v2/invoices' => Http::response(['id' => 'inv-x1', 'invoice_url' => 'https://checkout-staging.xendit.co/web/inv-x1', 'expiry_date' => '2026-11-06T08:00:00Z'])]);

    $inv = PaymentInvoice::query()->withoutGlobalScopes()->findOrFail(
        jalankan(BuatInvoiceGateway::class, $bendahara, ['santri_id' => $santri->id, 'metode' => 'qris'])->data['id']);
    expect($inv->url)->toContain('xendit.co');
    Http::assertSent(fn ($r) => $r['payment_methods'] === ['QRIS']);

    $payload = ['id' => 'inv-x1', 'external_id' => $inv->nomor, 'status' => 'EXPIRED', 'amount' => 500_000];
    $this->postJson('/webhook/pembayaran/xendit', $payload, ['x-callback-token' => 'salah'])->assertForbidden();
    $this->postJson('/webhook/pembayaran/xendit', $payload, ['x-callback-token' => 'token-uji'])->assertOk();
    expect($inv->refresh()->status)->toBe(StatusDokumen::Kedaluwarsa);

    $this->postJson('/webhook/pembayaran/xendit', ['id' => 'inv-x1', 'external_id' => $inv->nomor, 'status' => 'PAID', 'paid_amount' => 500_000], ['x-callback-token' => 'token-uji'])->assertOk();
    expect(tagihanSantri($santri->id)->status)->toBe(StatusTagihan::Lunas)->and($inv->refresh()->status)->toBe(StatusDokumen::Dibayar);
});

it('menolak pembuatan invoice saat gateway nonaktif', function () {
    hariUji('2026-11-05 08:00:00');
    coaUji();
    [, $bendahara, $santri] = siapkanTagihan();

    $hasil = jalankan(BuatInvoiceGateway::class, $bendahara, ['santri_id' => $santri->id, 'metode' => 'va']);
    expect($hasil->isOk())->toBeFalse()->and(PaymentInvoice::query()->withoutGlobalScopes()->count())->toBe(0);
});
