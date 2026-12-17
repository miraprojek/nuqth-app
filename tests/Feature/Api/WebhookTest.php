<?php

use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Actions\Keuangan\TerimaPembayaran;
use App\Actions\Komunikasi\Bantuan\AjukanTiket;
use App\Actions\Sistem\Integrasi\HapusWebhook;
use App\Actions\Sistem\Integrasi\KirimUlangWebhook;
use App\Actions\Sistem\Integrasi\SimpanWebhook;
use App\Actions\Sistem\Integrasi\UjiWebhook;
use App\Agent\Risk;
use App\Jobs\KirimWebhook;
use App\Models\AuditLog;
use App\Models\WebhookKiriman;
use App\Models\WebhookLangganan;
use App\Support\Integrasi\Webhook;
use App\Support\Peran;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

/*
| Webhook keluar ber-HMAC (SPEC §12, D-123): outbox setelah commit, tanda tangan, coba ulang bertingkat, penjaga SSRF.
*/

const URL_PUBLIK = 'https://93.184.215.14/kait';

function langgananUji(array $event = ['tiket.created'], ?string $url = null): array
{
    $hasil = jalankan(SimpanWebhook::class, pengguna(Peran::SUPER_ADMIN), ['nama' => 'n8n', 'url' => $url ?? URL_PUBLIK, 'event' => $event]);
    expect($hasil->status->value)->toBe('ok');

    return [WebhookLangganan::query()->findOrFail($hasil->data['id']), (string) $hasil->data['rahasia']];
}

it('tiket baru → kiriman bertanda tangan HMAC yang bisa diverifikasi penerima', function () {
    Http::fake(['*' => Http::response('', 204)]);
    [$w, $rahasia] = langgananUji();
    expect($rahasia)->toStartWith('whsec_')
        ->and(WebhookLangganan::query()->toBase()->value('rahasia'))->not->toBe($rahasia); // terenkripsi di DB
    expect(json_encode(AuditLog::query()->latest('id')->first()?->toArray()))->not->toContain($rahasia);

    jalankan(AjukanTiket::class, pengguna('ustadz'), ['kategori' => 'akun', 'judul' => 'Lupa kata sandi', 'isi' => 'Bagaimana cara mengganti kata sandi akun saya?']);

    Http::assertSent(function (Request $r) use ($rahasia): bool {
        return $r->url() === URL_PUBLIK
            && $r->header('X-Nuqth-Event')[0] === 'tiket.created'
            && Webhook::verifikasi($rahasia, $r->body(), $r->header('X-Nuqth-Signature')[0])
            && ! Webhook::verifikasi('whsec_salah', $r->body(), $r->header('X-Nuqth-Signature')[0])
            && $r['event'] === 'tiket.created' && $r['data']['judul'] === 'Lupa kata sandi';
    });
    $k = WebhookKiriman::query()->sole();
    expect($k->status)->toBe('terkirim')->and($k->kode_respons)->toBe(204)
        ->and($w->refresh()->terakhir_kirim_pada)->not->toBeNull();
});

it('tagihan lunas memancarkan pembayaran.lunas sekali; dry run tidak memancarkan', function () {
    Http::fake(['*' => Http::response('ok', 200)]);
    hariUji('2026-12-14 09:00:00');
    coaUji();
    $u = unit();
    $santri = santriUji($u, kelasUji($u));
    $bendahara = pengguna('bendahara', [$u]);
    langgananUji(['pembayaran.lunas']);

    jalankan(TerbitkanTagihanMassal::class, $bendahara, ['unit_id' => $u->id, 'tagihan_jenis_id' => jenisTagihanUji()->id, 'periode' => '2026-12']);
    jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 500_000, 'metode' => 'tunai'], dryRun: true);
    expect(WebhookKiriman::query()->count())->toBe(0);

    jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 200_000, 'metode' => 'tunai']);
    expect(WebhookKiriman::query()->count())->toBe(0); // baru sebagian
    jalankan(TerimaPembayaran::class, $bendahara, ['santri_id' => $santri->id, 'jumlah' => 300_000, 'metode' => 'tunai']);

    $k = WebhookKiriman::query()->sole();
    expect($k->event)->toBe('pembayaran.lunas')->and($k->payload['data']['jumlah'])->toBe(500000)
        ->and($k->payload['data']['santri_id'])->toBe($santri->id)
        ->and(json_encode($k->payload))->not->toContain('nik');
});

it('gagal → coba ulang bertingkat lewat webhook:proses → gagal permanen → kirim ulang manual', function () {
    $kode = 500;
    Http::fake(function () use (&$kode) {
        return Http::response($kode === 500 ? 'rusak' : '', $kode);
    });
    [$w] = langgananUji();
    jalankan(UjiWebhook::class, pengguna(Peran::SUPER_ADMIN), ['webhook_langganan_id' => $w->id]);

    $k = WebhookKiriman::query()->sole();
    expect($k->status)->toBe('menunggu')->and($k->percobaan)->toBe(1)->and($k->galat)->toBe('HTTP 500')
        ->and($k->jadwal_kirim->isFuture())->toBeTrue();

    $this->artisan('webhook:proses')->assertSuccessful();
    expect($k->refresh()->percobaan)->toBe(1); // belum jatuh waktu

    foreach ([1, 5, 30, 120, 360] as $menit) {
        $this->travel($menit + 1)->minutes();
        $this->artisan('webhook:proses')->assertSuccessful();
    }
    expect($k->refresh()->status)->toBe('gagal')->and($k->percobaan)->toBe(6)
        ->and($w->refresh()->gagal_beruntun)->toBe(1);

    $kode = 200;
    jalankan(KirimUlangWebhook::class, pengguna(Peran::SUPER_ADMIN), ['webhook_kiriman_id' => $k->id]);
    expect($k->refresh()->status)->toBe('terkirim');
});

it('penjaga SSRF: tolak http, IP privat/loopback, port aneh, dan kredensial di URL', function () {
    $admin = pengguna(Peran::SUPER_ADMIN);
    foreach (['http://93.184.215.14/x', 'https://127.0.0.1/x', 'https://10.0.0.5/x', 'https://169.254.169.254/latest', 'https://93.184.215.14:22/x', 'https://u:p@93.184.215.14/x', 'https://[::1]/x'] as $url) {
        expect(fn () => jalankan(SimpanWebhook::class, $admin, ['nama' => 'x', 'url' => $url, 'event' => ['tiket.created']]))
            ->toThrow(ValidationException::class);
    }

    // URL yang telanjur tersimpan lalu mengarah ke internal tetap ditolak saat kirim (tanpa permintaan HTTP).
    Http::fake();
    [$w] = langgananUji();
    $w->forceFill(['url' => 'https://192.168.1.10/x'])->save();
    Webhook::pancarkan('tiket.created', ['tiket_id' => 1]);
    Http::assertNothingSent();
    expect(WebhookKiriman::query()->sole()->status)->toBe('gagal');
});

it('event tak dikenal ditolak; hapus membatalkan antrean; AI agent tidak bisa mengelola webhook', function () {
    $admin = pengguna(Peran::SUPER_ADMIN);
    expect(fn () => jalankan(SimpanWebhook::class, $admin, ['nama' => 'x', 'url' => URL_PUBLIK, 'event' => ['santri.dihapus']]))
        ->toThrow(ValidationException::class);

    $hasil = jalankan(SimpanWebhook::class, agentActor(Risk::R2), ['nama' => 'x', 'url' => URL_PUBLIK, 'event' => ['tiket.created']]);
    expect($hasil->status->value)->not->toBe('ok');

    Queue::fake();
    [$w] = langgananUji();
    Webhook::pancarkan('tiket.created', ['tiket_id' => 9]);
    Queue::assertPushed(KirimWebhook::class);
    jalankan(HapusWebhook::class, $admin, ['webhook_langganan_id' => $w->id]);
    expect(WebhookKiriman::query()->sole()->status)->toBe('gagal')->and(WebhookLangganan::withTrashed()->find($w->id)?->trashed())->toBeTrue();
});
