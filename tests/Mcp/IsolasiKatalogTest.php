<?php

use App\Enums\TipeRombel;
use App\Models\Alumni;
use App\Models\KelasSantri;
use App\Models\SpmbGelombang;
use App\Models\SpmbJalur;
use App\Models\SpmbPendaftar;
use App\Models\SuratKeluar;
use App\Models\Survei;
use App\Models\User;

/** Cakupan unit, kelas, dan dua rombel pada katalog MCP Fase 13A. */
beforeEach(function () {
    hariUji('2026-12-14 08:00:00');
    aiPalsu();
    $this->j = duaJalurUji();
    $this->pj = admin();
});

it('token satu unit tidak melihat pendaftar, alumni, survei, dan jadwal unit lain', function () {
    $jalur = SpmbJalur::query()->create(['kode' => 'REG', 'nama' => 'Reguler', 'is_aktif' => true]);

    foreach (['tmi', 'smk'] as $u) {
        $g = SpmbGelombang::query()->create(['unit_id' => $this->j[$u]->id, 'tahun_ajaran_id' => $this->j[$u === 'tmi' ? 'biasa' : 'formal']->tahun_ajaran_id, 'nama' => 'G1', 'buka' => '2026-12-01', 'tutup' => '2026-12-31', 'kuota' => 10, 'biaya_daftar' => 0]);
        $p[$u] = SpmbPendaftar::query()->create(['nomor' => "P-{$u}", 'spmb_gelombang_id' => $g->id, 'spmb_jalur_id' => $jalur->id, 'unit_id' => $this->j[$u]->id, 'status' => 'baru', 'nama' => "Calon {$u}", 'jk' => 'L',
            'tanggal_lahir' => '2014-01-01', 'wali_nama' => 'Bapak', 'wali_hubungan' => 'ayah', 'wali_phone' => '+6281200000001']);
        Alumni::query()->create(['unit_id' => $this->j[$u]->id, 'nama' => "Alumni {$u}", 'angkatan' => 2020]);
        $s[$u] = Survei::query()->create(['unit_id' => $this->j[$u]->id, 'judul' => "Survei {$u}", 'anonim' => true, 'status' => 'dibuka', 'target' => []]);
        $guru[$u] = ustadzUji($this->j[$u]);
    }

    sebagaiAgent(tokenAgent($this->pj, semuaSkopAgent(), ['unit_ids' => [$this->j['tmi']->id]])[0]);

    expect(panggilTool('spmb_pendaftar_detail', ['spmb_pendaftar_id' => $p['tmi']->id])['status'])->toBe('ok')
        ->and(panggilTool('spmb_pendaftar_detail', ['spmb_pendaftar_id' => $p['smk']->id])['kode_galat'])->toBe('tidak_ditemukan')
        ->and(panggilTool('spmb_cek_kelengkapan', ['spmb_pendaftar_id' => $p['smk']->id])['kode_galat'])->toBe('tidak_ditemukan')
        ->and(panggilTool('spmb_set_status', ['spmb_pendaftar_id' => $p['smk']->id, 'status' => 'ditolak'])['kode_galat'])->toBe('tidak_ditemukan')
        ->and(collect(panggilTool('spmb_pendaftar_daftar')['data'])->pluck('nama')->all())->toBe(['Calon tmi'])
        ->and(panggilTool('alumni_ringkasan')['data']['total'])->toBe(1)
        ->and(collect(panggilTool('survei_hasil')['data'])->pluck('judul')->all())->toBe(['Survei tmi'])
        ->and(panggilTool('survei_hasil', ['survei_id' => $s['smk']->id])['kode_galat'])->toBe('tidak_ditemukan')
        ->and(panggilTool('jadwal_ustadz', ['pegawai_id' => $guru['smk']->id])['kode_galat'])->toBe('tidak_ditemukan');
});

it('surat_resmi_draf terikat unit token dan selalu berstatus draf', function (string $unit, bool $boleh) {
    sebagaiAgent(tokenAgent($this->pj, ['surat_resmi:draft'], ['unit_ids' => [$this->j['tmi']->id]])[0]);
    $guru = ustadzUji($this->j['tmi']);
    $id = $unit === 'pondok' ? [] : ['unit_id' => $this->j[$unit]->id];

    $h = panggilTool('surat_resmi_draf', ['jenis_surat' => 'keterangan', 'pegawai_id' => $guru->id, 'rincian' => ['keperluan' => 'Administrasi'], ...$id]);
    $surat = SuratKeluar::query()->withoutGlobalScopes()->get();

    expect($h['status'])->toBe($boleh ? 'ok' : 'rejected', json_encode($h))->and($surat)->toHaveCount($boleh ? 1 : 0)
        ->and($surat->every(fn (SuratKeluar $s): bool => $s->status->value === 'draf' && $s->nomor === null && $s->unit_id === $this->j['tmi']->id))->toBeTrue();
})->with(['unit token' => ['tmi', true], 'unit lain' => ['smk', false], 'Pondok' => ['pondok', false]]);

it('wali kelas hanya melihat analitik kelas perwaliannya', function () {
    $wali = ustadzUji($this->j['tmi']);
    $wali->user->assignRole('wali_kelas');
    $this->j['biasa']->update(['wali_kelas_id' => $wali->id]);
    sebagaiAgent(tokenAgent(User::query()->findOrFail($wali->user_id), ['kurikulum:read', 'akademik:read'])[0]);

    expect(panggilTool('analitik_hasil_belajar', ['kelas_id' => $this->j['biasa']->id])['status'])->toBe('ok')
        ->and(panggilTool('analitik_hasil_belajar', ['kelas_id' => $this->j['intensif']->id])['status'])->not->toBe('ok')
        ->and(panggilTool('analitik_hasil_belajar', ['unit_id' => $this->j['tmi']->id])['status'])->toBe('rejected');
});

it('membaca santri lewat rombel kedua dan menyaring jadwal menurut nama hari', function () {
    $santri = santriUji($this->j['tmi'], $this->j['biasa']);
    KelasSantri::query()->create(['kelas_id' => $this->j['formal']->id, 'santri_id' => $santri->id, 'tahun_ajaran_id' => $this->j['formal']->tahun_ajaran_id, 'tipe_rombel' => TipeRombel::Formal, 'status' => 'aktif', 'mulai' => '2026-07-13']);
    $guru = ustadzUji($this->j['tmi']);
    slotUji($this->j['biasa'], mapelKelasUji($this->j['biasa'], $guru)->mapel, '07:00', '07:45', 1, $guru);
    sebagaiAgent(tokenAgent($this->pj, ['tahfidz:read', 'akademik:read'])[0]);

    expect(collect(panggilTool('tahfidz_progres', ['kelas_id' => $this->j['formal']->id])['data'])->pluck('santri_id')->all())->toBe([$santri->id])
        ->and(panggilTool('jadwal_kelas', ['kelas_id' => $this->j['biasa']->id, 'hari' => 'Senin'])['data'])->toHaveCount(1)
        ->and(panggilTool('jadwal_kelas', ['kelas_id' => $this->j['biasa']->id, 'hari' => 'selasa'])['data'])->toBe([])
        ->and(panggilTool('jadwal_ustadz', ['pegawai_id' => $guru->id, 'hari' => 'senin'])['data']['jadwal'])->toHaveCount(1);
});

it('wali kelas hanya memantau dan merekap sesi potensi kelasnya', function () {
    $wali = ustadzUji($this->j['tmi']);
    $wali->user->assignRole('wali_kelas');
    $this->j['biasa']->update(['wali_kelas_id' => $wali->id]);
    $santri = santriUji($this->j['tmi'], $this->j['biasa'], ['nama' => 'Santri Milik']);
    santriUji($this->j['tmi'], $this->j['intensif'], ['nama' => 'Santri Lain']);
    $dua = sesiKmUji($this->j['tmi'], [$this->j['biasa'], $this->j['intensif']]);
    $lain = sesiKmUji($this->j['tmi'], [$this->j['intensif']]);
    sebagaiAgent(tokenAgent(User::query()->findOrFail($wali->user_id), ['potensi:read'])[0]);

    $monitor = panggilTool('potensi_monitor_sesi', ['sesi_id' => $dua->id]);
    expect($monitor['data']['peserta'])->toBe(1)->and(json_encode($monitor))->toContain($santri->nama)->not->toContain('Santri Lain')
        ->and(panggilTool('potensi_rekap_kelas', ['sesi_id' => $dua->id, 'kelas_id' => $this->j['intensif']->id])['status'])->toBe('rejected')
        ->and(panggilTool('potensi_monitor_sesi', ['sesi_id' => $lain->id])['status'])->not->toBe('ok');
});
