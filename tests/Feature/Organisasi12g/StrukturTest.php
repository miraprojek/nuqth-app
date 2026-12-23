<?php

use App\Actions\Mutu\SimpanStrukturOrganisasi;
use App\Actions\Organisasi\AktifkanMasaKhidmat;
use App\Actions\Organisasi\ArsipkanOrganisasi;
use App\Actions\Organisasi\SimpanDivisi;
use App\Actions\Organisasi\SimpanMasaKhidmat;
use App\Agent\ResultStatus;
use App\Models\AuditLog;
use App\Models\Divisi;
use App\Models\MasaKhidmat;
use App\Models\PenugasanPengurus;
use App\Models\StrukturOrganisasi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

it('menyimpan tupoksi per bagian dan menolak bagian yang tidak dikenal', function () {
    $o = organisasiUji();
    $tupoksi = ['tugas_pokok' => 'Memimpin TMI.', 'fungsi' => ['Menyusun program'], 'wewenang' => ['Menetapkan jadwal'], 'tanggung_jawab' => ['Mutu pembelajaran']];
    jalankan(SimpanStrukturOrganisasi::class, $o['sekretaris'], ['struktur_organisasi_id' => $o['jabatan']['direktur'], 'jabatan' => 'Direktur TMI', 'divisi_id' => $o['divisi']['pendidikan'], 'atasan_id' => $o['jabatan']['pimpinan'], 'tupoksi' => $tupoksi]);

    expect(StrukturOrganisasi::query()->findOrFail($o['jabatan']['direktur'])->tupoksi)->toEqual($tupoksi)
        ->and(AuditLog::query()->where('action', 'mutu.simpan_struktur_organisasi')->count())->toBe(4);

    expect(fn () => jalankan(SimpanStrukturOrganisasi::class, $o['sekretaris'], ['jabatan' => 'Lain', 'tupoksi' => ['gaji' => 'x']]))->toThrow(ValidationException::class);
});

it('menolak atasan melingkar, diri sendiri, dan divisi dari unit lain', function () {
    $o = organisasiUji();
    $ubah = fn (array $input) => jalankan(SimpanStrukturOrganisasi::class, $o['sekretaris'], ['struktur_organisasi_id' => $o['jabatan']['pimpinan'], 'jabatan' => 'Pimpinan', ...$input]);

    expect($ubah(['atasan_id' => $o['jabatan']['staf']])->message)->toContain('melingkar')
        ->and($ubah(['atasan_id' => $o['jabatan']['pimpinan']])->message)->toContain('melingkar');

    $divisiUnit = jalankan(SimpanDivisi::class, $o['sekretaris'], ['nama' => 'Kurikulum', 'unit_id' => $o['unit']->id])->data['id'];
    expect($ubah(['divisi_id' => $divisiUnit])->message)->toContain('unit yang sama');

    $kepala = jalankan(SimpanStrukturOrganisasi::class, $o['sekretaris'], ['jabatan' => 'Kepala Unit', 'unit_id' => $o['unit']->id, 'atasan_id' => $o['jabatan']['pimpinan']]);
    expect($kepala->isOk())->toBeTrue()
        ->and($ubah(['atasan_id' => $kepala->data['id']])->message)->toContain('tingkat pondok');
});

it('formasi tidak bisa lebih kecil dari pengurus yang menjabat, dan yang masih dipakai tidak bisa diarsipkan', function () {
    $o = organisasiUji();
    tugaskanUji($o, 'staf', $o['pegawai'][0]);
    tugaskanUji($o, 'staf', $o['pegawai'][1]);
    $arsip = fn (string $jenis, int $id) => jalankan(ArsipkanOrganisasi::class, $o['sekretaris'], ['jenis' => $jenis, 'id' => $id]);

    expect(jalankan(SimpanStrukturOrganisasi::class, $o['sekretaris'], ['struktur_organisasi_id' => $o['jabatan']['staf'], 'jabatan' => 'Staf TMI', 'formasi' => 1])->message)->toContain('2 orang')
        ->and($arsip('jabatan', $o['jabatan']['staf'])->message)->toContain('masih dijabat')
        ->and($arsip('jabatan', $o['jabatan']['direktur'])->message)->toContain('atasan')
        ->and($arsip('divisi', $o['divisi']['pendidikan'])->message)->toContain('memiliki jabatan');

    $kosong = jalankan(SimpanDivisi::class, $o['sekretaris'], ['nama' => 'Dapur'])->data['id'];
    expect($arsip('divisi', $kosong)->isOk())->toBeTrue()
        ->and(Divisi::query()->find($kosong))->toBeNull()->and(Divisi::withTrashed()->find($kosong))->not->toBeNull();
});

it('hanya satu masa khidmat aktif per unit; masa lama ditutup dan tidak bisa diubah', function () {
    $o = organisasiUji();
    $baru = jalankan(SimpanMasaKhidmat::class, $o['sekretaris'], ['nama' => '2027/2028', 'mulai_at' => '2027-07-01', 'selesai_at' => '2028-06-30'])->data['id'];
    $unit = jalankan(SimpanMasaKhidmat::class, $o['sekretaris'], ['nama' => 'TMI', 'unit_id' => $o['unit']->id, 'mulai_at' => '2026-07-01', 'selesai_at' => '2027-06-30'])->data['id'];
    jalankan(AktifkanMasaKhidmat::class, $o['sekretaris'], ['masa_khidmat_id' => $unit]);
    jalankan(AktifkanMasaKhidmat::class, $o['sekretaris'], ['masa_khidmat_id' => $baru]);

    expect(MasaKhidmat::query()->where('status', 'aktif')->orderBy('id')->pluck('id')->all())->toBe([$baru, $unit])
        ->and(MasaKhidmat::query()->findOrFail($o['masa'])->status->value)->toBe('selesai')
        ->and(jalankan(SimpanMasaKhidmat::class, $o['sekretaris'], ['masa_khidmat_id' => $o['masa'], 'nama' => 'x', 'mulai_at' => '2026-07-01', 'selesai_at' => '2027-06-30'])->status)->toBe(ResultStatus::Rejected);
});

it('staf unit membaca struktur pondok tetapi ditolak menulis ke pondok dan unit lain', function () {
    $o = organisasiUji();
    $smp = unit('SMP', 'smp');
    $admin = pengguna('admin_unit', [$o['unit']]);
    $divisiSmp = jalankan(SimpanDivisi::class, $o['sekretaris'], ['nama' => 'Kesiswaan', 'unit_id' => $smp->id])->data['id'];

    foreach ([
        [SimpanDivisi::class, ['nama' => 'Baru']], // tanpa unit = pondok
        [SimpanDivisi::class, ['nama' => 'Baru', 'unit_id' => $smp->id]],
        [SimpanDivisi::class, ['nama' => 'Baru', 'divisi_id' => $divisiSmp]],
        [SimpanDivisi::class, ['nama' => 'Baru', 'divisi_id' => $o['divisi']['pimpinan'], 'unit_id' => $o['unit']->id]],
        [SimpanStrukturOrganisasi::class, ['jabatan' => 'Baru']],
        [SimpanStrukturOrganisasi::class, ['jabatan' => 'Baru', 'struktur_organisasi_id' => $o['jabatan']['staf']]],
        [SimpanMasaKhidmat::class, ['nama' => 'x', 'mulai_at' => '2026-07-01', 'selesai_at' => '2027-06-30']],
        [AktifkanMasaKhidmat::class, ['masa_khidmat_id' => $o['masa']]],
        [ArsipkanOrganisasi::class, ['jenis' => 'divisi', 'id' => $divisiSmp]],
    ] as [$aksi, $input]) {
        expect(fn () => jalankan($aksi, $admin, $input))->toThrow(AuthorizationException::class);
    }

    expect(jalankan(SimpanDivisi::class, $admin, ['nama' => 'Kurikulum', 'unit_id' => $o['unit']->id])->isOk())->toBeTrue();
    masukSebagai($admin);
    expect(Divisi::query()->orderBy('id')->pluck('nama')->all())->toBe(['Pimpinan Pondok', 'Pendidikan', 'Kurikulum']);
    expect(fn () => jalankan(SimpanDivisi::class, pengguna('ustadz', [$o['unit']]), ['nama' => 'x', 'unit_id' => $o['unit']->id]))->toThrow(AuthorizationException::class);
});

it('migrasi memindahkan pejabat lama yang punya data pegawai ke masa khidmat Data awal per unit', function () {
    $unit = unit();
    $p = ustadzUji($unit, 'Ust. Lama');
    $baris = fn (array $x): int => (int) DB::table('struktur_organisasi')->insertGetId(['created_at' => '2026-07-01 00:00:00', ...$x]);
    $mudir = $baris(['jabatan' => 'Mudir', 'user_id' => $p->user_id, 'nomor_sk' => '001/SK', 'mulai' => '2025-07-01', 'urutan' => 1]);
    $kepala = $baris(['jabatan' => 'Kepala', 'unit_id' => $unit->id, 'user_id' => $p->user_id, 'urutan' => 1]);
    $rangkap = $baris(['jabatan' => 'Wakil', 'unit_id' => $unit->id, 'user_id' => $p->user_id, 'urutan' => 2]);
    $baris(['jabatan' => 'Tanpa akun', 'unit_id' => $unit->id, 'nama_pejabat' => 'Pak Fulan']);

    $migrasi = require database_path('migrations/2027_01_08_000100_create_organisasi_pengurus_tables.php');
    (fn () => $this->pindahkanPejabat())->call($migrasi);

    expect(MasaKhidmat::query()->orderBy('id')->get()->map(fn (MasaKhidmat $m): array => [$m->nama, $m->unit_id, $m->kunci_aktif, $m->mulai_at->toDateString()])->all())
        ->toBe([['Data awal', null, 'pondok', '2025-07-01'], ['Data awal', $unit->id, 'unit-'.$unit->id, '2026-07-01']])
        ->and(PenugasanPengurus::query()->orderBy('id')->get(['struktur_organisasi_id', 'is_utama', 'nomor_sk'])->map->only(['struktur_organisasi_id', 'is_utama', 'nomor_sk'])->all())
        ->toBe([['struktur_organisasi_id' => $mudir, 'is_utama' => true, 'nomor_sk' => '001/SK'], ['struktur_organisasi_id' => $kepala, 'is_utama' => true, 'nomor_sk' => null], ['struktur_organisasi_id' => $rangkap, 'is_utama' => false, 'nomor_sk' => null]]);
});
