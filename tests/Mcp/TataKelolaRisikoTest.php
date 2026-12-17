<?php

use App\Actions\Agent\PutuskanAksiAgent;
use App\Actions\Sistem\UbahPengaturan;
use App\Actions\Tahfidz\AturAnggotaHalaqah;
use App\Actions\Tahfidz\BuatHalaqah;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Mcp\AgentKonteks;
use App\Mcp\Servers\PondokServer;
use App\Mcp\Tools\Agent\AgentAksiBatalkan;
use App\Mcp\Tools\Agent\AgentAksiStatus;
use App\Mcp\Tools\Agent\AgentUndo;
use App\Mcp\Tools\Komunikasi\PengumumanDraf;
use App\Mcp\Tools\Komunikasi\PengumumanTerbitkan;
use App\Mcp\Tools\Pembinaan\TahfidzCatatSetoran;
use App\Mcp\Tools\Sistem\SistemWhoami;
use App\Models\AgentAksi;
use App\Models\AgentLogSesi;
use App\Models\AuditLog;
use App\Models\Pengumuman;
use App\Models\SetoranHafalan;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** @return array<string, mixed> */
function setoranMcp(int $santriId): array
{
    return ['santri_id' => $santriId, 'surah_awal' => 114, 'ayat_awal' => 1, 'surah_akhir' => 114, 'ayat_akhir' => 6, 'nilai_kelancaran' => 90, 'nilai_tajwid' => 88];
}

function drafPengumuman(): Pengumuman
{
    return Pengumuman::query()->create(['judul' => 'Rapat wali', 'isi' => 'Rapat wali santri Ahad pagi.', 'target' => ['peran' => ['ustadz'], 'unit_ids' => [], 'kelas_ids' => [], 'wali' => false],
        'kanal' => ['inapp'], 'status' => StatusLayanan::Draf, 'status_wa' => 'belum']);
}

beforeEach(function () {
    hariUji('2026-12-14 08:00:00');
    $this->unit = unit();
    $this->santri = santriUji($this->unit, kelasUji($this->unit, nama: '1A', tingkat: 1));
    $this->pj = admin();
    // Agent tahfidz bertindak atas nama ustadz pembimbing halaqah (izin efektif = izin PJ ∩ skop token).
    $ustadz = ustadzUji($this->unit);
    $this->pembimbing = User::query()->findOrFail($ustadz->user_id);
    $halaqah = (int) jalankan(BuatHalaqah::class, $this->pj, ['unit_id' => $this->unit->id, 'nama' => 'Halaqah MCP', 'jenis' => 'tahfidz', 'pembimbing_id' => $ustadz->id])->data['id'];
    jalankan(AturAnggotaHalaqah::class, $this->pj, ['halaqah_id' => $halaqah, 'santri_ids' => [$this->santri->id]]);
});

it('R1 berjalan langsung, diaudit dengan agent_token_id, dan dicatat di log sesi', function () {
    [$token] = tokenAgent($this->pembimbing, ['tahfidz:write']);
    sebagaiAgent($token);

    $hasil = hasilMcp(PondokServer::tool(TahfidzCatatSetoran::class, ['tanggal' => '2026-12-14', 'jenis' => 'ziyadah', 'entri' => [setoranMcp($this->santri->id)]])->assertOk());

    expect($hasil['status'])->toBe('ok')
        ->and($hasil['audit_log_id'])->toBeInt()
        ->and(SetoranHafalan::query()->count())->toBe(1)
        ->and(AuditLog::query()->find($hasil['audit_log_id'])->agent_token_id)->toBe($token->id)
        ->and(AgentLogSesi::query()->where('tool', 'tahfidz_catat_setoran')->value('audit_log_id'))->toBe($hasil['audit_log_id']);
});

it('dry_run tidak menyimpan apa pun dan tidak memakai kuota tulis', function () {
    [$token] = tokenAgent($this->pembimbing, ['tahfidz:write'], ['kuota_tulis_harian' => 1]);
    sebagaiAgent($token);
    $arg = ['tanggal' => '2026-12-14', 'jenis' => 'ziyadah', 'entri' => [setoranMcp($this->santri->id)]];

    $dry = hasilMcp(PondokServer::tool(TahfidzCatatSetoran::class, $arg + ['dry_run' => true]));

    expect($dry['status'])->toBe('ok')->and($dry['dry_run'])->toBeTrue()->and(SetoranHafalan::query()->count())->toBe(0);
    expect(hasilMcp(PondokServer::tool(TahfidzCatatSetoran::class, $arg))['status'])->toBe('ok');
    expect(hasilMcp(PondokServer::tool(TahfidzCatatSetoran::class, $arg))['kode_galat'])->toBe('kuota_tulis');
});

it('idempotency_key mengembalikan hasil sama tanpa baris ganda dan menolak input berbeda', function () {
    [$token] = tokenAgent($this->pembimbing, ['tahfidz:write']);
    sebagaiAgent($token);
    $arg = ['tanggal' => '2026-12-14', 'jenis' => 'ziyadah', 'entri' => [setoranMcp($this->santri->id)], 'idempotency_key' => 'setoran-1'];

    $a = hasilMcp(PondokServer::tool(TahfidzCatatSetoran::class, $arg));
    $b = hasilMcp(PondokServer::tool(TahfidzCatatSetoran::class, $arg));
    $c = hasilMcp(PondokServer::tool(TahfidzCatatSetoran::class, ['jenis' => 'murajaah'] + $arg));

    expect($a['data'])->toBe($b['data'])
        ->and($b['warnings'])->toContain('Hasil ulang dari idempotency_key yang sama; tidak ada perubahan baru.')
        ->and(SetoranHafalan::query()->count())->toBe(1)
        ->and($c['kode_galat'])->toBe('idempotensi_bentrok');
});

it('agent dapat mengurungkan aksi R1 miliknya dalam 24 jam, sekali saja', function () {
    [$token] = tokenAgent($this->pembimbing, ['tahfidz:write', 'agent:self']);
    sebagaiAgent($token);
    $hasil = hasilMcp(PondokServer::tool(TahfidzCatatSetoran::class, ['tanggal' => '2026-12-14', 'jenis' => 'ziyadah', 'entri' => [setoranMcp($this->santri->id)]]));

    expect(hasilMcp(PondokServer::tool(AgentUndo::class, ['audit_log_id' => $hasil['audit_log_id']]))['status'])->toBe('ok')
        ->and(SetoranHafalan::query()->count())->toBe(0)
        ->and(SetoranHafalan::withTrashed()->count())->toBe(1)
        ->and(hasilMcp(PondokServer::tool(AgentUndo::class, ['audit_log_id' => $hasil['audit_log_id']]))['status'])->toBe('rejected');

    [$lain] = tokenAgent($this->pj, ['agent:self']);
    sebagaiAgent($lain);
    expect(hasilMcp(PondokServer::tool(AgentUndo::class, ['audit_log_id' => $hasil['audit_log_id']]))['kode_galat'])->toBe('izin');
});

it('R2 hanya masuk antrean persetujuan tanpa mengubah data, lalu dieksekusi setelah manusia menyetujui', function () {
    $p = drafPengumuman();
    [$token] = tokenAgent($this->pj, ['pengumuman:publish', 'agent:self']);
    sebagaiAgent($token);

    $hasil = hasilMcp(PondokServer::tool(PengumumanTerbitkan::class, ['pengumuman_id' => $p->id, 'alasan' => 'Rapat besok']));
    $aksi = AgentAksi::query()->sole();

    expect($hasil['status'])->toBe('pending_approval')
        ->and($hasil['approval']['agent_action_id'])->toBe($aksi->id)
        ->and($aksi->status)->toBe(AgentAksi::MENUNGGU)
        ->and($aksi->alasan)->toBe('Rapat besok')
        ->and($aksi->pratinjau)->not->toBeEmpty()
        ->and($p->fresh()->status)->toBe(StatusLayanan::Draf);

    // Agent tidak dapat menyetujui sendiri.
    $agent = AgentKonteks::saatIni()->actor;
    expect(fn () => app(ActionRunner::class)->run(app(PutuskanAksiAgent::class), $agent, ['agent_aksi_id' => $aksi->id, 'keputusan' => 'setuju']))->toThrow(AuthorizationException::class);
    expect($aksi->fresh()->status)->toBe(AgentAksi::MENUNGGU);

    $mudir = pengguna('mudir', [$this->unit]);
    $putus = jalankan(PutuskanAksiAgent::class, $mudir, ['agent_aksi_id' => $aksi->id, 'keputusan' => 'setuju']);

    expect($putus->status)->toBe(ResultStatus::Ok)
        ->and($aksi->fresh()->status)->toBe(AgentAksi::DIEKSEKUSI)
        ->and($p->fresh()->status)->toBe(StatusLayanan::Tayang);

    $audit = AuditLog::query()->where('action', 'komunikasi.pengumuman.terbitkan_pengumuman')->sole();
    expect($audit->agent_token_id)->toBe($token->id)
        ->and($audit->meta['agent_aksi_id'])->toBe($aksi->id)
        ->and($audit->meta['disetujui_oleh'])->toBe($mudir->id);

    sebagaiAgent($token);
    expect(hasilMcp(PondokServer::tool(AgentAksiStatus::class, ['agent_aksi_id' => $aksi->id]))['data']['status'])->toBe(AgentAksi::DIEKSEKUSI);
});

it('menolak pengajuan R2 mewajibkan catatan, dan pengajuan dapat dibatalkan agent', function () {
    $p = drafPengumuman();
    [$token] = tokenAgent($this->pj, ['pengumuman:publish', 'agent:self']);
    sebagaiAgent($token);
    $id = hasilMcp(PondokServer::tool(PengumumanTerbitkan::class, ['pengumuman_id' => $p->id]))['approval']['agent_action_id'];
    $mudir = pengguna('mudir', [$this->unit]);

    expect(fn () => jalankan(PutuskanAksiAgent::class, $mudir, ['agent_aksi_id' => $id, 'keputusan' => 'tolak']))->toThrow(ValidationException::class);
    jalankan(PutuskanAksiAgent::class, $mudir, ['agent_aksi_id' => $id, 'keputusan' => 'tolak', 'catatan' => 'Belum waktunya']);
    expect(AgentAksi::query()->find($id)->status)->toBe(AgentAksi::DITOLAK)->and($p->fresh()->status)->toBe(StatusLayanan::Draf);

    // Pengajuan baru → dibatalkan agent sendiri.
    $p2 = drafPengumuman();
    sebagaiAgent($token);
    Carbon::setTestNow(now()->addHours(2));
    $id2 = hasilMcp(PondokServer::tool(PengumumanTerbitkan::class, ['pengumuman_id' => $p2->id]))['approval']['agent_action_id'];
    expect(hasilMcp(PondokServer::tool(AgentAksiBatalkan::class, ['agent_aksi_id' => $id2]))['status'])->toBe('ok')
        ->and(AgentAksi::query()->find($id2)->status)->toBe(AgentAksi::DIBATALKAN);
});

it('membatasi siaran: satu pengajuan menunggu per jam per token dan tidak menggandakan pengajuan sama', function () {
    [$token] = tokenAgent($this->pj, ['pengumuman:publish']);
    sebagaiAgent($token);
    $p = drafPengumuman();

    $a = hasilMcp(PondokServer::tool(PengumumanTerbitkan::class, ['pengumuman_id' => $p->id]));
    $ulang = hasilMcp(PondokServer::tool(PengumumanTerbitkan::class, ['pengumuman_id' => $p->id]));
    $lain = hasilMcp(PondokServer::tool(PengumumanTerbitkan::class, ['pengumuman_id' => drafPengumuman()->id]));

    expect($ulang['approval']['agent_action_id'])->toBe($a['approval']['agent_action_id'])
        ->and($lain['status'])->toBe('rejected')
        ->and(AgentAksi::query()->count())->toBe(1);
});

it('pengajuan R2 kedaluwarsa setelah 72 jam lewat perintah terjadwal', function () {
    [$token] = tokenAgent($this->pj, ['pengumuman:publish']);
    sebagaiAgent($token);
    hasilMcp(PondokServer::tool(PengumumanTerbitkan::class, ['pengumuman_id' => drafPengumuman()->id]));

    Carbon::setTestNow(now()->addHours(73));
    Artisan::call('agent:kedaluwarsa');

    expect(AgentAksi::query()->sole()->status)->toBe(AgentAksi::KEDALUWARSA);
});

it('R3 tidak pernah dijalankan untuk agent walau Action dipanggil langsung', function () {
    [$token] = tokenAgent($this->pj, ['sistem:read']);
    $agent = sebagaiAgent($token)->actor;

    // Agent ber-izin penuh pun ditolak RiskPolicy untuk R3.
    $penuh = new Actor(userId: $this->pj->id, channel: Channel::Mcp, agentTokenId: $token->id, permissions: [Actor::ALL_PERMISSIONS], maxDirectRisk: Risk::R1);
    $hasil = app(ActionRunner::class)->run(app(UbahPengaturan::class), $penuh, ['values' => ['pondok' => ['nama' => 'Diretas']]]);
    expect($hasil->status)->not->toBe(ResultStatus::Ok)->and(pengaturan('pondok.nama'))->not->toBe('Diretas');

    // Agent sesuai skop bahkan tidak lolos otorisasi.
    expect(fn () => app(ActionRunner::class)->run(app(UbahPengaturan::class), $agent, ['values' => ['pondok' => ['nama' => 'Diretas']]]))->toThrow(AuthorizationException::class);

    foreach (PondokServer::TOOLS as $kelas) {
        expect(app($kelas)->risk())->not->toBe(Risk::R3);
    }
});

it('menegakkan kuota panggilan harian dan batas laju per token', function () {
    [$token] = tokenAgent($this->pj, ['dashboard:read'], ['kuota_panggilan_harian' => 2]);
    sebagaiAgent($token);

    PondokServer::tool(SistemWhoami::class);
    PondokServer::tool(SistemWhoami::class);
    expect(hasilMcp(PondokServer::tool(SistemWhoami::class))['kode_galat'])->toBe('kuota_harian');

    [$cepat] = tokenAgent($this->pj, ['dashboard:read']);
    config(['nuqth.agent.batas_per_menit' => 1]);
    RateLimiter::clear('agent-laju:'.$cepat->id);
    sebagaiAgent($cepat);
    PondokServer::tool(SistemWhoami::class);
    expect(hasilMcp(PondokServer::tool(SistemWhoami::class))['kode_galat'])->toBe('batas_laju');
});

it('menolak tulis lebih dari 200 baris per panggilan', function () {
    [$token] = tokenAgent($this->pembimbing, ['tahfidz:write']);
    sebagaiAgent($token);

    $hasil = hasilMcp(PondokServer::tool(TahfidzCatatSetoran::class, ['tanggal' => '2026-12-14', 'jenis' => 'ziyadah', 'entri' => array_fill(0, 201, setoranMcp($this->santri->id))]));

    expect($hasil['kode_galat'])->toBe('terlalu_banyak');
});

it('draf pengumuman R1 dapat diurungkan dan tidak pernah terkirim', function () {
    [$token] = tokenAgent($this->pj, ['pengumuman:draft', 'agent:self']);
    sebagaiAgent($token);

    $h = hasilMcp(PondokServer::tool(PengumumanDraf::class, ['judul' => 'Libur', 'isi' => 'Libur semester.', 'target_peran' => ['ustadz']]));
    $p = Pengumuman::query()->sole();

    expect($h['status'])->toBe('ok')->and($p->status)->toBe(StatusLayanan::Draf);
    PondokServer::tool(AgentUndo::class, ['audit_log_id' => $h['audit_log_id']]);
    expect($p->fresh()->status)->toBe(StatusLayanan::Dibatalkan);
});
