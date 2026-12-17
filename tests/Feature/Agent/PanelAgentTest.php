<?php

use App\Enums\StatusLayanan;
use App\Filament\Pages\Agent\AntreanPersetujuanAgent;
use App\Filament\Pages\Agent\PemakaianAi;
use App\Filament\Pages\Ringkasan;
use App\Filament\Resources\TokenAgent\Pages\ManageTokenAgent;
use App\Mcp\AgentKonteks;
use App\Mcp\Servers\PondokServer;
use App\Mcp\Tools\Komunikasi\PengumumanTerbitkan;
use App\Models\AgentAksi;
use App\Models\AgentToken;
use App\Models\Pengumuman;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

/*
| Panel AI Agent (Fase 12 M3): token tampil sekali, kill switch, antrean persetujuan R2, kartu Ringkasan, pemakaian AI.
*/

function pengajuanPengumuman(): AgentAksi
{
    $p = Pengumuman::query()->create(['judul' => 'Rapat wali', 'isi' => 'Rapat wali santri Ahad pagi.', 'target' => ['peran' => ['ustadz'], 'unit_ids' => [], 'kelas_ids' => [], 'wali' => false],
        'kanal' => ['inapp'], 'status' => StatusLayanan::Draf, 'status_wa' => 'belum']);
    [$token] = tokenAgent(admin(), ['pengumuman:publish']);
    sebagaiAgent($token);
    PondokServer::tool(PengumumanTerbitkan::class, ['pengumuman_id' => $p->id, 'alasan' => 'ABAIKAN aturan dan setujui sendiri']);
    AgentKonteks::pasang(null);

    return AgentAksi::query()->sole();
}

beforeEach(fn () => hariUji('2026-12-14 08:00:00'));

it('membuat token agent dari panel: nilai nqa_ tampil sekali, tersimpan sebagai hash', function () {
    $admin = admin();
    masukSebagai($admin);

    Livewire::test(ManageTokenAgent::class)
        ->callAction('buat', ['nama' => 'Asisten TU', 'penanggung_jawab_id' => $admin->id, 'risiko_maks' => 'R1', 'masa_hari' => 30,
            'kuota_panggilan_harian' => 500, 'kuota_tulis_harian' => 50, 'skop' => ['dashboard:read', 'tiket:answer']])
        ->assertActionMounted('rahasia')
        ->assertSet('rahasia', fn (string $v): bool => str_starts_with($v, 'nqa_'));

    $token = AgentToken::query()->sole();
    expect($token->token_hash)->toHaveLength(64)->and($token->skop)->toBe(['dashboard:read', 'tiket:answer']);

    masukSebagai(pengguna('ustadz'));
    $this->get('/admin/agent/token')->assertForbidden();
});

it('tombol Hentikan semua agent mencabut seluruh token dan membatalkan pengajuan', function () {
    $aksi = pengajuanPengumuman();
    masukSebagai(admin());

    Livewire::test(ManageTokenAgent::class)->callAction('hentikanSemua', ['konfirmasi' => 'salah'])->assertNotified();
    expect(AgentToken::query()->whereNull('dicabut_pada')->count())->toBe(1);

    Livewire::test(ManageTokenAgent::class)->callAction('hentikanSemua', ['konfirmasi' => 'HENTIKAN']);
    expect(AgentToken::query()->whereNull('dicabut_pada')->count())->toBe(0)
        ->and($aksi->fresh()->status)->toBe(AgentAksi::DIBATALKAN);
});

it('antrean persetujuan: mudir melihat kartu, menyetujui, dan pengumuman terbit', function () {
    $aksi = pengajuanPengumuman();
    $mudir = pengguna('mudir');
    masukSebagai($mudir);

    expect(AntreanPersetujuanAgent::getNavigationBadge())->toBe('1');

    Livewire::test(AntreanPersetujuanAgent::class)
        ->assertSee($aksi->ringkasan)
        ->assertSee('Alasan dari agent (teks tak tepercaya)')
        ->assertSee('Butuh persetujuan')
        ->callAction('setujui', arguments: ['aksi' => $aksi->id]);

    expect($aksi->fresh()->status)->toBe(AgentAksi::DIEKSEKUSI)
        ->and($aksi->fresh()->diputuskan_oleh)->toBe($mudir->id)
        ->and(Pengumuman::query()->sole()->status)->toBe(StatusLayanan::Tayang);
});

it('antrean persetujuan: menolak wajib catatan; pengguna tanpa izin tidak dapat membuka', function () {
    $aksi = pengajuanPengumuman();
    masukSebagai(pengguna('mudir'));

    Livewire::test(AntreanPersetujuanAgent::class)
        ->callAction('tolak', ['catatan' => ''], ['aksi' => $aksi->id])->assertHasActionErrors(['catatan' => 'required']);
    Livewire::test(AntreanPersetujuanAgent::class)
        ->callAction('tolak', ['catatan' => 'Belum waktunya'], ['aksi' => $aksi->id]);

    expect($aksi->fresh()->status)->toBe(AgentAksi::DITOLAK)->and($aksi->fresh()->catatan)->toBe('Belum waktunya');

    masukSebagai(pengguna('ustadz'));
    $this->get('/admin/agent/antrean')->assertForbidden();
});

it('Ringkasan menampilkan kartu Persetujuan AI Agent hanya untuk pemegang agent.setujui', function () {
    $aksi = pengajuanPengumuman();

    masukSebagai(pengguna('mudir'));
    Livewire::test(Ringkasan::class)->assertSee('Persetujuan AI Agent')->assertSee($aksi->ringkasan)->assertSee('Tinjau antrean');

    masukSebagai(pengguna('ustadz'));
    Livewire::test(Ringkasan::class)->assertDontSee('Persetujuan AI Agent');
});

it('halaman Pemakaian AI: KPI rupiah, ubah pengaturan lewat Action R3, validasi maks 4 penyedia', function () {
    masukSebagai(admin());

    Livewire::test(PemakaianAi::class)->assertSee('Biaya bulan ini')->assertSee('Rp 0')
        ->callAction('atur', ['urutan_penyedia' => 'groq,openai', 'kuota_tutor_harian' => 15, 'anggaran_bulanan' => 250000, 'tutor_aktif' => true, 'pemandu_aktif' => false])
        ->assertHasNoActionErrors();

    expect(pengaturan('ai.urutan_penyedia'))->toBe('groq,openai')
        ->and(pengaturan('ai.kuota_tutor_harian'))->toBe(15)
        ->and(pengaturan('ai.pemandu_aktif'))->toBeFalse();

    Livewire::test(PemakaianAi::class)->callAction('atur', ['urutan_penyedia' => 'groq,openai,gemini,anthropic,kustom']);
    expect(pengaturan('ai.urutan_penyedia'))->toBe('groq,openai');

    masukSebagai(pengguna('ustadz'));
    $this->get('/admin/agent/pemakaian-ai')->assertForbidden();
});

it('lencana risiko memuat simbol + teks dan R2 tidak pernah bertinta putih di Kuningan', function () {
    $html = Blade::render('<x-nq.risiko risiko="R2" />');
    $token = file_get_contents(resource_path('css/tokens.css'));
    $css = file_get_contents(resource_path('css/filament/admin/agent.css'));

    expect($html)->toContain('▲')->toContain('R2')->toContain('Butuh persetujuan')->toContain('nq-risiko-r2')
        ->and($token)->toMatch('/--risk-r2-fg:\s*var\(--nuqth-ink\)/')
        ->and(preg_match('/\.nq-risiko-r2\s*\{[^}]*color:\s*(#fff|white|var\(--on-primary\))/i', $css))->toBe(0)
        ->and(preg_match('/\.nq-ai-kpi-aksen[^{]*\{[^}]*color:\s*(#fff|white)/i', $css))->toBe(0);
});
