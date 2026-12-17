<?php

use App\Actions\Sistem\Integrasi\AmbilNotifikasiApi;
use App\Enums\KanalNotifikasi;
use App\Enums\StatusOutbox;
use App\Models\NotifikasiOutbox;
use App\Support\Notifikasi\PengirimOutbox;
use App\Support\Peran;
use Illuminate\Auth\Access\AuthorizationException;

/*
| Polling notifikasi untuk n8n (SPEC §12, D-122): ambil → sewa → laporkan hasil → log.
*/

function outboxApi(array $attr = []): NotifikasiOutbox
{
    return NotifikasiOutbox::query()->create([
        'jenis' => 'pengingat_tagihan', 'kanal' => KanalNotifikasi::Api, 'tujuan' => '+6281200001111', 'penerima_nama' => 'Wali Uji',
        'isi' => 'Tagihan SPP jatuh tempo besok.', 'status' => StatusOutbox::Menunggu, 'jadwal_kirim' => now()->subMinute(), ...$attr,
    ]);
}

it('ambil menyewa baris kanal api; pemanggil berikutnya tidak mendapat baris yang sama', function () {
    $a = outboxApi();
    $b = outboxApi(['jenis' => 'absensi_alpa']);
    outboxApi(['jadwal_kirim' => now()->addHour()]);
    outboxApi(['kanal' => KanalNotifikasi::WhatsApp]);
    $admin = pengguna(Peran::SUPER_ADMIN);
    $t1 = tokenUji($admin, ['notifikasi:poll']);
    $t2 = tokenUji($admin, ['notifikasi:poll']);

    $r = $this->withToken($t1)->postJson('/api/v1/notifikasi/ambil', ['batas' => 10])->assertOk();
    expect(array_column($r->json('data'), 'id'))->toBe([$a->id, $b->id])
        ->and($r->json('data.0.tujuan'))->toBe('+6281200001111')
        ->and($r->json('data.0.sewa_berakhir_pada'))->not->toBeNull();

    $this->withToken($t2)->postJson('/api/v1/notifikasi/ambil')->assertOk()->assertJsonCount(0, 'data');
    $this->withToken($t2)->postJson('/api/v1/notifikasi/ambil', ['jenis' => ['absensi_alpa']])->assertOk()->assertJsonCount(0, 'data');

    // Sewa habis → kembali ke antrean.
    $this->travel(11)->minutes();
    $this->withToken($t2)->postJson('/api/v1/notifikasi/ambil', ['jenis' => ['absensi_alpa']])->assertOk()
        ->assertJsonPath('data.0.id', $b->id);
});

it('laporkan hasil: terkirim selesai; gagal dijadwal ulang lalu gagal permanen; hanya penyewa yang boleh melapor', function () {
    $n = outboxApi();
    $admin = pengguna(Peran::SUPER_ADMIN);
    $t1 = tokenUji($admin, ['notifikasi:poll']);
    $t2 = tokenUji($admin, ['notifikasi:poll']);
    $this->withToken($t1)->postJson('/api/v1/notifikasi/ambil')->assertOk();

    $this->withToken($t2)->postJson("/api/v1/notifikasi/{$n->id}/hasil", ['status' => 'terkirim'])->assertStatus(422);
    $this->withToken($t1)->postJson("/api/v1/notifikasi/{$n->id}/hasil", ['status' => 'gagal'])->assertStatus(422)
        ->assertJsonStructure(['errors' => ['galat']]);

    $this->withToken($t1)->postJson("/api/v1/notifikasi/{$n->id}/hasil", ['status' => 'gagal', 'galat' => 'Nomor tidak aktif'])->assertOk()
        ->assertJsonPath('data.status', 'menunggu');
    $n->refresh();
    expect($n->percobaan)->toBe(1)->and($n->diambil_pada)->toBeNull()->and($n->jadwal_kirim->isFuture())->toBeTrue();

    // Coba ulang hingga batas → gagal permanen.
    foreach (range(2, 5) as $i) {
        $n->refresh()->forceFill(['jadwal_kirim' => now()->subSecond()])->save();
        $this->withToken($t1)->postJson('/api/v1/notifikasi/ambil')->assertOk()->assertJsonPath('data.0.id', $n->id);
        $this->withToken($t1)->postJson("/api/v1/notifikasi/{$n->id}/hasil", ['status' => 'gagal', 'galat' => "Gagal {$i}"])->assertOk();
    }
    expect($n->refresh()->status)->toBe(StatusOutbox::Gagal);

    $m = outboxApi();
    $this->withToken($t2)->postJson('/api/v1/notifikasi/ambil')->assertOk();
    $this->withToken($t2)->postJson("/api/v1/notifikasi/{$m->id}/hasil", ['status' => 'terkirim', 'ref_penyedia' => 'wamid.123'])->assertOk()
        ->assertJsonPath('data.status', 'terkirim');
    expect($m->refresh()->ref_penyedia)->toBe('wamid.123');

    $log = $this->withToken($t2)->getJson('/api/v1/notifikasi/log?filter[status]=terkirim')->assertOk();
    expect($log->json('data.0.tujuan'))->not->toBe('+6281200001111'); // log menyamarkan tujuan
});

it('pengirim outbox server tidak memproses kanal api; aksi polling hanya untuk aktor REST API', function () {
    $n = outboxApi();
    app(PengirimOutbox::class)->proses();
    expect($n->refresh()->status)->toBe(StatusOutbox::Menunggu)->and($n->percobaan)->toBe(0);

    expect(fn () => jalankan(AmbilNotifikasiApi::class, pengguna(Peran::SUPER_ADMIN)))
        ->toThrow(AuthorizationException::class);
});
