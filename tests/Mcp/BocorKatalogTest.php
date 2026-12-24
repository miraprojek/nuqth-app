<?php

use App\Actions\Potensi\Profil\SetujuiProfilPotensi;
use App\Actions\Potensi\Profil\SusunProfilPotensi;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Mcp\Servers\PondokServer;
use App\Models\AgentLogSesi;
use App\Models\Konseling;
use App\Models\Soal;
use App\Models\SuratMasuk;
use Illuminate\Support\Facades\Storage;

/** Data terlarang ditanam dengan penanda unik; tidak satu pun tool baca boleh mengembalikan atau mencatatnya. */
const PENANDA = ['3299887766554433', 'Klasifikasi Rahasia Uji', 'Aspek Rahasia Uji', 'Rekomendasi Rahasia Uji', 'Topik Rahasia BK', 'Catatan Rahasia BK',
    'KUNCI-RAHASIA-UJI', 'Perihal Rahasia Uji', 'Isi Rahasia Uji', 'nyaman dengan contoh nyata', 'kode_dimensi', 'kunci_json', 'skor_iq'];

beforeEach(function () {
    Storage::fake('local');
    aiPalsu();
});

it('tidak pernah mengembalikan data terlarang lewat tool baca mana pun', function () {
    $d = siapUjian();
    [$unit, $kelas, $santri] = [$d['jalur']['tmi'], $d['jalur']['biasa'], $d['santri']];
    $santri->forceFill(['nik' => '3299887766554433'])->save();
    $konselor = Actor::fromUser(pengguna('konselor', [$unit]));

    setujuiUji($santri);
    $sesi = ['KM' => sesiKmUji($unit, [$kelas])];
    isiKmUji($sesi['KM'], $santri, ['R' => 10, 'L' => 3]);
    $sesi['PENALARAN'] = sesiKmUji($unit, [$kelas], instrumen: 'PENALARAN');
    isiLembarUji($sesi['PENALARAN'], $santri, ['PNL-001' => 'a', 'PNL-002' => 'b']);
    iqUji($santri, $konselor, 137);
    $profil = jalankan(SusunProfilPotensi::class, $konselor, ['santri_id' => $santri->id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id, 'semester' => 1])->data['profil_id'];
    jalankan(SetujuiProfilPotensi::class, $konselor, ['profil_id' => $profil]);

    Konseling::query()->create(['unit_id' => $unit->id, 'jenis' => 'individu', 'waktu' => '2026-12-01 10:00:00', 'topik' => 'Topik Rahasia BK', 'catatan' => 'Catatan Rahasia BK']);
    Soal::query()->where('bank_soal_id', $d['bank']->id)->update(['pembahasan' => 'KUNCI-RAHASIA-UJI']);
    SuratMasuk::query()->create(['nomor_agenda' => 'A-1', 'tanggal_terima' => '2026-12-10', 'pengirim' => 'Kantor Uji', 'perihal' => 'Perihal Rahasia Uji', 'ringkasan' => 'Isi Rahasia Uji', 'sifat' => 'rahasia', 'status' => 'baru']);

    // Penanggung jawab dengan hak tertinggi: yang dijaga adalah tool, bukan perannya.
    [$token] = tokenAgent(admin(), semuaSkopAgent(), ['kuota_panggilan_harian' => 0]);
    sebagaiAgent($token);
    $id = ['santri_id' => $santri->id, 'kelas_id' => $kelas->id, 'unit_id' => $unit->id, 'ujian_id' => $d['ujian']->id, 'pegawai_id' => ustadzUji($unit)->id];
    $dipanggil = [];

    foreach (PondokServer::TOOLS as $k) {
        $tool = app($k);

        if ($tool->risk() !== Risk::R0) {
            continue;
        }

        $param = array_keys((array) $tool->toArray()['inputSchema']['properties']);
        $isi = array_intersect_key($id, array_flip($param));

        foreach (in_array('sesi_id', $param, true) ? array_map(fn ($s): array => ['sesi_id' => $s->id], array_values($sesi)) : [[], $isi] as $arg) {
            $hasil = json_encode(hasilMcp(PondokServer::tool($k, $arg + (in_array('sesi_id', $param, true) ? $isi : []))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $dipanggil[$tool->name()] = ($dipanggil[$tool->name()] ?? false) || str_contains($hasil, '"status":"ok"');

            foreach (PENANDA as $p) {
                expect($hasil)->not->toContain($p, "{$tool->name()} membocorkan {$p}");
            }

            expect($hasil)->not->toMatch('/(?<!\d)137(?!\d)/', "{$tool->name()} membocorkan angka IQ");
        }
    }

    expect($dipanggil)->toMatchArray(array_fill_keys(['potensi_profil_santri', 'potensi_rekap_kelas', 'potensi_kualitas_instrumen', 'cbt_pantau', 'surat_masuk_belum_diproses', 'santri_detail'], true))
        ->and(AgentLogSesi::query()->get()->toJson())->not->toContain('3299887766554433')->not->toContain('Rahasia Uji');
});

it('tidak menyebut IQ dan penalaran, dan menyembunyikan EQ/SQ tanpa izin wali, pada profil potensi', function () {
    hariUji('2026-12-14 08:00:00');
    $unit = unit();
    $kelas = kelasUji($unit);
    $santri = santriUji($unit, $kelas);
    setujuiUji($santri);
    isiKmUji(sesiKmUji($unit, [$kelas]), $santri, ['R' => 10, 'L' => 3]);
    $eq = sesiKmUji($unit, [$kelas], instrumen: 'EQ');
    isiLembarUji($eq, $santri, jawabLikertUji($eq, ['KS' => 4, 'PD' => 1]));
    $pj = admin();
    $arg = ['santri_id' => $santri->id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id, 'semester' => 1];

    sebagaiAgent(tokenAgent($pj, ['potensi:draft'])[0]);
    iqUji($santri, Actor::fromUser(pengguna('konselor', [$unit])));

    foreach ([['dry_run' => true], []] as $x) {
        expect(json_encode(hasilMcp(PondokServer::tool(kelasTool('potensi_draf_narasi'), $arg + $x))))->toContain('"ok"')->not->toMatch('/\bIQ\b|penalaran/i');
    }

    sebagaiAgent(tokenAgent($pj, ['potensi:read'])[0]);
    $baca = fn (): array => hasilMcp(PondokServer::tool(kelasTool('potensi_profil_santri'), ['santri_id' => $santri->id]));
    expect($baca()['data'])->toHaveKeys(['km', 'eq'])->and($baca()['data']['narasi'])->not->toHaveKeys(['iq', 'penalaran']);

    DB::table('potensi_persetujuan')->update(['deleted_at' => now()]);
    expect($baca()['data'])->toHaveKey('km')->not->toHaveKey('eq')->and($baca()['data']['narasi'])->not->toHaveKey('eq');
});

it('tidak punya tool yang mengubah butir atau skor potensi', function () {
    $tulis = collect(PondokServer::TOOLS)->map(fn (string $k) => app($k))->filter(fn ($t): bool => $t->risk() !== Risk::R0 && str_starts_with($t->scope(), 'potensi'))->map->name()->values()->all();

    expect($tulis)->toEqualCanonicalizing(['potensi_draf_sesi', 'potensi_draf_narasi']);
});

it('melaporkan kesiapan event ujian dengan jumlah temuan radar', function () {
    $e = eventSiapUji();
    sebagaiAgent(tokenAgent(admin(), ['ujian:read'])[0]);
    $h = panggilTool('ujian_kesiapan', ['ujian_event_id' => $e['event']->id]);

    expect($h['status'])->toBe('ok')->and($h['data']['skor'])->toBeInt()->toBeBetween(0, 100)->and($h['data']['butir'])->not->toBeEmpty()->and($h['data']['radar'])->toHaveKeys(['merah', 'kuning', 'temuan']);
});
