<?php

use App\Integrations\Ai\AiGateway;
use App\Integrations\Ai\HasilPenyedia;
use App\Integrations\Ai\JawabanAi;
use App\Integrations\Ai\PabrikPenyedia;
use App\Integrations\Ai\PemutusSirkuit;
use App\Integrations\Ai\PencatatPemakaian;
use App\Integrations\Ai\PenyediaPalsu;
use App\Integrations\Ai\PermintaanAi;
use App\Models\AiPemakaian;
use App\Models\KbArtikel;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function tanyaAi(string $fitur = 'umum', ?int $userId = null, string $isi = 'Apa itu tajwid?'): JawabanAi
{
    return app(AiGateway::class)->obrolan(new PermintaanAi($fitur, 'Sistem uji.', [['peran' => 'pengguna', 'isi' => $isi]], $userId));
}

beforeEach(function () {
    Cache::flush();
});

it('tanpa penyedia terpasang gateway luring dan mencatat cadangan lokal', function () {
    config(['nuqth_ai.urutan_bawaan' => []]);

    $j = tanyaAi();

    expect($j->status)->toBe('luring')->and($j->ok())->toBeFalse()
        ->and(AiPemakaian::query()->where('status', 'cadangan_lokal')->count())->toBe(1);
});

it('driver fake menjawab luring, mencatat token & biaya nol', function () {
    aiPalsu();
    $u = admin();

    $j = tanyaAi('umum', $u->id);

    expect($j->ok())->toBeTrue()->and($j->penyedia)->toStartWith('fake:')
        ->and($j->tokenMasuk)->toBeGreaterThan(0);

    $baris = AiPemakaian::query()->sole();
    expect($baris->status)->toBe('ok')->and($baris->penyedia)->toBe('fake')->and($baris->biaya)->toBe(0)
        ->and($baris->user_id)->toBe($u->id);
    Http::assertNothingSent();
});

it('berpindah ke penyedia cadangan saat penyedia utama gagal dan membuka sirkuitnya', function () {
    config(['nuqth_ai.urutan_bawaan' => ['groq', 'fake'], 'services.ai.penyedia.groq.api_key' => 'kunci-uji']);
    Http::fake(['*' => Http::response(['error' => ['message' => 'rate limit']], 429)]);

    $j = tanyaAi();

    expect($j->ok())->toBeTrue()->and($j->penyedia)->toStartWith('fake:')
        ->and(app(PemutusSirkuit::class)->terbuka('groq'))->toBeTrue()
        ->and(AiPemakaian::query()->where('status', 'gagal')->where('penyedia', 'groq')->exists())->toBeTrue();

    // Panggilan berikutnya melewati groq tanpa menyentuh jaringan.
    Http::fake(fn () => throw new RuntimeException('tidak boleh dipanggil'));
    expect(tanyaAi()->ok())->toBeTrue();
});

it('semua penyedia gagal → luring', function () {
    aiPalsu();
    PenyediaPalsu::antre(HasilPenyedia::gagal(HasilPenyedia::SERVER));

    expect(tanyaAi()->status)->toBe('luring');
});

it('kuota kunci ditolak membuka sirkuit satu jam', function () {
    $s = app(PemutusSirkuit::class);
    $s->gagal('openai', HasilPenyedia::KUNCI);

    expect($s->terbuka('openai'))->toBeTrue();
    $this->travel(59)->minutes();
    expect($s->terbuka('openai'))->toBeTrue();
    $this->travel(2)->minutes();
    expect($s->terbuka('openai'))->toBeFalse();
});

it('kuota harian per pengguna per fitur ditegakkan', function () {
    aiPalsu();
    app(Settings::class)->set('ai.kuota_tutor_harian', 2);
    $u = admin();

    expect(tanyaAi('tutor', $u->id)->ok())->toBeTrue()
        ->and(tanyaAi('tutor', $u->id)->ok())->toBeTrue();

    $j = tanyaAi('tutor', $u->id);
    expect($j->status)->toBe('kuota')->and($j->teks)->toContain('Kuota');

    // Pengguna lain tidak terpengaruh.
    expect(tanyaAi('tutor', admin()->id)->ok())->toBeTrue();
});

it('anggaran bulanan habis menahan semua permintaan', function () {
    aiPalsu();
    app(Settings::class)->set('ai.anggaran_bulanan', 1000);
    AiPemakaian::query()->create(['fitur' => 'bantuan', 'penyedia' => 'openai', 'status' => 'ok', 'biaya' => 1000]);

    expect(tanyaAi()->status)->toBe('kuota');
});

it('batas laju per menit per pengguna', function () {
    aiPalsu();
    app(Settings::class)->set('ai.batas_per_menit', 2);
    $u = admin();

    tanyaAi('umum', $u->id);
    tanyaAi('umum', $u->id);

    expect(tanyaAi('umum', $u->id)->status)->toBe('batas_laju');
});

it('fitur yang dinonaktifkan admin tidak memanggil penyedia', function () {
    aiPalsu();
    app(Settings::class)->set('ai.tutor_aktif', false);

    expect(tanyaAi('tutor')->status)->toBe('nonaktif')->and(PenyediaPalsu::panggilan())->toBe([]);
});

it('biaya dihitung bulat rupiah dari tarif per sejuta token', function () {
    expect(PencatatPemakaian::biaya('openai', 1_000_000, 0))->toBe(2400)
        ->and(PencatatPemakaian::biaya('openai', 500_000, 500_000))->toBe(6000)
        ->and(PencatatPemakaian::biaya('fake', 9_000_000, 9_000_000))->toBe(0);
});

it('PII disamarkan sebelum dikirim ke penyedia dan dipulihkan di jawaban', function () {
    aiPalsu();
    PenyediaPalsu::antre('Baik, [ORANG_1], tagihan sudah dicek.');

    $j = app(AiGateway::class)->obrolan(new PermintaanAi('umum', 'Sistem', [['peran' => 'pengguna', 'isi' => 'Saya Fulan bin Ahmad, HP 081234567890, NIK 3201010101010001']], namaDisamarkan: ['Fulan bin Ahmad']));

    $terkirim = json_encode(PenyediaPalsu::panggilan());
    expect($terkirim)->not->toContain('081234567890')->not->toContain('3201010101010001')->not->toContain('Fulan')
        ->and($j->teks)->toContain('Fulan bin Ahmad');
});

it('urutan penyedia dari pengaturan dibatasi 1 utama + 3 cadangan dan hanya kode dikenal', function () {
    app(Settings::class)->set('ai.urutan_penyedia', 'fake,groq,openai,gemini,anthropic,ngawur');

    expect(PabrikPenyedia::urutan())->toBe(['fake', 'groq', 'openai', 'gemini']);
});

it('Pusat Bantuan tetap menjawab dari KB saat luring dan memakai LLM saat fake aktif', function () {
    KbArtikel::query()->create(['judul' => 'Cara membayar SPP lewat transfer', 'slug' => 'cara-membayar-spp', 'kategori' => 'keuangan', 'isi' => 'Transfer ke rekening pondok lalu unggah bukti transfer di portal wali.', 'kata_kunci' => 'spp bayar transfer', 'terbit' => true]);

    $kb = app(AiGateway::class)->jawabBantuan('Bagaimana cara bayar SPP transfer?');
    expect($kb->penyedia)->toBe('kb')->and($kb->teks)->toContain('Cara membayar SPP');

    aiPalsu();
    $llm = app(AiGateway::class)->jawabBantuan('Bagaimana cara bayar SPP transfer?');
    expect($llm->penyedia)->toStartWith('fake:')->and($llm->yakin)->toBeTrue()->and($llm->teks)->not->toContain('[YAKIN]');
});
