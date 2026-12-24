<?php

use App\Actions\Organisasi\AturJabatanUtama;
use App\Actions\Organisasi\CabutPenugasan;
use App\Actions\Organisasi\GantiPengurus;
use App\Actions\Organisasi\SimpanMasaKhidmat;
use App\Actions\Organisasi\TugaskanPengurus;
use App\Agent\ResultStatus;
use App\Models\AuditLog;
use App\Models\MasaKhidmat;
use App\Models\PenugasanPengurus;
use App\Queries\Organisasi\BaganOrganisasi;
use App\Queries\Organisasi\SusunanPengurus;
use App\Support\Organisasi\EksporPengurus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Reader;

function susunanUji(int $masa): array
{
    return app(SusunanPengurus::class)->untuk(MasaKhidmat::query()->withoutGlobalScopes()->findOrFail($masa))
        ->map(fn (array $b): string => "{$b['no']} {$b['jabatan']}: {$b['nama']} ({$b['keterangan']})")->all();
}

it('rangkap jabatan lintas divisi: tepat satu utama, posisi kosong tetap tampil', function () {
    $o = organisasiUji();
    [$a] = $o['pegawai'];
    tugaskanUji($o, 'pimpinan', $a);
    $rangkap = tugaskanUji($o, 'direktur', $a);
    tugaskanUji($o, 'staf', $a);

    expect(susunanUji($o['masa']))->toBe([
        '1 Pimpinan: Ust. Salman (Merangkap Direktur TMI dan Staf TMI)',
        '2 Direktur TMI: Ust. Salman (Rangkap jabatan)',
        '3 Staf TMI: Ust. Salman (Rangkap jabatan)',
        '4 Staf TMI: Belum ditetapkan (Menunggu SK susulan)',
    ]);

    jalankan(AturJabatanUtama::class, $o['sekretaris'], ['penugasan_id' => $rangkap]);
    expect(PenugasanPengurus::query()->where('is_utama', true)->pluck('id')->all())->toBe([$rangkap])
        ->and(jalankan(AturJabatanUtama::class, $o['sekretaris'], ['penugasan_id' => $rangkap])->status)->toBe(ResultStatus::Rejected);
});

it('menolak formasi penuh, jabatan ganda untuk orang yang sama, jabatan unit lain, dan tanggal di luar masa', function () {
    $o = organisasiUji();
    [$a, $b] = $o['pegawai'];
    tugaskanUji($o, 'pimpinan', $a);
    $tugas = fn (array $input) => jalankan(TugaskanPengurus::class, $o['sekretaris'], ['masa_khidmat_id' => $o['masa'], 'struktur_organisasi_id' => $o['jabatan']['pimpinan'], 'pegawai_id' => $b->id, ...$input]);

    expect($tugas([])->message)->toContain('sudah penuh')
        ->and(fn () => $tugas(['pegawai_id' => $a->id]))->toThrow(ValidationException::class, 'sudah menjabat')
        ->and(fn () => $tugas(['struktur_organisasi_id' => $o['jabatan']['staf'], 'mulai_at' => '2026-01-01']))->toThrow(ValidationException::class, 'di dalam masa khidmat');

    $masaUnit = jalankan(SimpanMasaKhidmat::class, $o['sekretaris'], ['nama' => 'TMI', 'unit_id' => $o['unit']->id, 'mulai_at' => '2026-07-01', 'selesai_at' => '2027-06-30'])->data['id'];
    expect($tugas(['masa_khidmat_id' => $masaUnit])->message)->toContain('bukan milik');

    $b->update(['is_aktif' => false]);
    expect(fn () => $tugas(['struktur_organisasi_id' => $o['jabatan']['staf']]))->toThrow(ValidationException::class, 'tidak aktif');
});

it('mengganti pengurus dengan alasan: riwayat tersimpan, jabatan utama kedua pihak dirapikan, dan teraudit', function () {
    $o = organisasiUji();
    [$a, $b] = $o['pegawai'];
    $utama = tugaskanUji($o, 'pimpinan', $a);
    tugaskanUji($o, 'direktur', $a);
    $input = ['penugasan_id' => $utama, 'pegawai_id' => $b->id, 'tanggal' => '2026-08-03'];

    expect(fn () => jalankan(GantiPengurus::class, $o['sekretaris'], $input))->toThrow(ValidationException::class);
    $baru = jalankan(GantiPengurus::class, $o['sekretaris'], [...$input, 'alasan' => 'Pindah tugas ke cabang'])->data['id'];

    $lama = PenugasanPengurus::query()->findOrFail($utama);
    expect($lama->status->value)->toBe('diganti')->and($lama->alasan)->toBe('Pindah tugas ke cabang')->and($lama->kunci_aktif)->toBeNull()
        ->and(PenugasanPengurus::query()->findOrFail($baru)->menggantikan_id)->toBe($utama)
        ->and(susunanUji($o['masa']))->toContain('1 Pimpinan: Ust. Hudzaifah (—)', '2 Direktur TMI: Ust. Salman (—)')
        ->and(AuditLog::query()->where('action', 'organisasi.ganti_pengurus')->count())->toBe(1)
        ->and(jalankan(GantiPengurus::class, $o['sekretaris'], [...$input, 'alasan' => 'Coba lagi'])->status)->toBe(ResultStatus::Rejected);
});

it('mencabut penugasan mengosongkan posisi dan mengangkat rangkap tertua; orang yang sama bisa ditugaskan lagi', function () {
    $o = organisasiUji();
    [$a] = $o['pegawai'];
    $utama = tugaskanUji($o, 'pimpinan', $a);
    $rangkap = tugaskanUji($o, 'direktur', $a);
    jalankan(CabutPenugasan::class, $o['sekretaris'], ['penugasan_id' => $utama, 'alasan' => 'Mengundurkan diri']);

    expect(PenugasanPengurus::query()->findOrFail($rangkap)->is_utama)->toBeTrue()
        ->and(susunanUji($o['masa'])[0])->toBe('1 Pimpinan: Belum ditetapkan (Menunggu SK susulan)')
        ->and(AuditLog::query()->where('action', 'organisasi.cabut_penugasan')->count())->toBe(1);

    tugaskanUji($o, 'pimpinan', $a);
    expect(PenugasanPengurus::query()->where('status', 'aktif')->count())->toBe(2);
});

it('penugasan pondok dan unit lain tertutup bagi admin unit', function () {
    $o = organisasiUji();
    $admin = pengguna('admin_unit', [$o['unit']]);
    $p = tugaskanUji($o, 'pimpinan', $o['pegawai'][0]);

    foreach ([
        [TugaskanPengurus::class, ['masa_khidmat_id' => $o['masa'], 'struktur_organisasi_id' => $o['jabatan']['staf'], 'pegawai_id' => $o['pegawai'][1]->id]],
        [GantiPengurus::class, ['penugasan_id' => $p, 'pegawai_id' => $o['pegawai'][1]->id, 'tanggal' => '2026-08-03', 'alasan' => 'Alasan uji']],
        [CabutPenugasan::class, ['penugasan_id' => $p, 'alasan' => 'Alasan uji']],
        [AturJabatanUtama::class, ['penugasan_id' => $p]],
    ] as [$aksi, $input]) {
        expect(fn () => jalankan($aksi, $admin, $input))->toThrow(AuthorizationException::class);
    }
});

it('bagan menyusun jabatan menurut atasan dan menandai divisi puncak', function () {
    $o = organisasiUji();
    tugaskanUji($o, 'direktur', $o['pegawai'][0]);
    $b = app(BaganOrganisasi::class)->untuk(MasaKhidmat::query()->findOrFail($o['masa']));

    expect($b->pluck('puncak', 'divisi')->all())->toBe(['Pimpinan Pondok' => true, 'Pendidikan' => false])
        ->and($b[1]['simpul'][0]['jabatan'])->toBe('Direktur TMI')->and($b[1]['simpul'][0]['lapor'])->toBe('Pimpinan')
        ->and($b[1]['simpul'][0]['bawahan'][0]['jabatan'])->toBe('Staf TMI')
        ->and([$b[1]['terisi'], $b[1]['formasi']])->toBe([1, 3]);
});

it('ekspor Excel memuat posisi kosong dan aman dari rumus', function () {
    $o = organisasiUji();
    $o['pegawai'][0]->user->update(['name' => '=HYPERLINK("x")']);
    tugaskanUji($o, 'pimpinan', $o['pegawai'][0]);
    $path = EksporPengurus::buat(MasaKhidmat::query()->findOrFail($o['masa']));

    $r = new Reader;
    $r->open($path);
    $baris = [];
    foreach ($r->getSheetIterator() as $lembar) {
        foreach ($lembar->getRowIterator() as $b) {
            $baris[] = $b->toArray();
        }
    }
    $r->close();
    unlink($path);

    expect($baris[3][4])->toBe("'=HYPERLINK(\"x\")")->and($baris[4][4])->toBe('Belum ditetapkan')->and($baris)->toHaveCount(7);
});
