<?php

use App\Support\Peran;
use App\Support\Settings;

/*
| Matriks akses halaman Fase 1 per peran bawaan (SPEC §5.1, kriteria selesai Fase 1).
| Kunci halaman → URL. Daftar per peran = halaman yang BOLEH dibuka; sisanya harus 403.
*/

const HALAMAN_FASE_1 = [
    'dasbor' => '/admin',
    'unit' => '/admin/unit-pendidikan',
    'unit.tambah' => '/admin/unit-pendidikan/tambah',
    'tahun_ajaran' => '/admin/tahun-ajaran',
    'tahun_ajaran.tambah' => '/admin/tahun-ajaran/tambah',
    'kalender' => '/admin/kalender-akademik',
    'kalender.tambah' => '/admin/kalender-akademik/tambah',
    'akun' => '/admin/pengguna',
    'akun.tambah' => '/admin/pengguna/tambah',
    'pengaturan' => '/admin/pengaturan-pondok',
    'modul' => '/admin/modul-aktif',
    'peran' => '/admin/peran-izin',
    'peran.tambah' => '/admin/peran-izin/tambah',
    'audit' => '/admin/riwayat-aktivitas',
];

dataset('peran', [
    'super_admin' => ['super_admin', array_keys(HALAMAN_FASE_1)],
    'admin_unit' => ['admin_unit', ['dasbor', 'unit', 'tahun_ajaran', 'tahun_ajaran.tambah', 'kalender', 'kalender.tambah', 'akun', 'akun.tambah', 'pengaturan']],
    'mudir' => ['mudir', ['dasbor', 'unit', 'tahun_ajaran', 'kalender', 'akun', 'pengaturan', 'modul', 'peran', 'audit']],
    'wakil_kurikulum' => ['wakil_kurikulum', ['dasbor', 'unit', 'tahun_ajaran', 'kalender', 'kalender.tambah']],
    'wakil_kesiswaan' => ['wakil_kesiswaan', ['dasbor', 'unit', 'tahun_ajaran', 'kalender']],
    'wakil_sarpras' => ['wakil_sarpras', ['dasbor', 'unit', 'kalender']],
    'wakil_humas' => ['wakil_humas', ['dasbor', 'unit', 'kalender']],
    'ustadz' => ['ustadz', ['dasbor', 'kalender']],
    'wali_kelas' => ['wali_kelas', ['dasbor', 'kalender']],
    'musyrif' => ['musyrif', ['dasbor', 'kalender']],
    'konselor' => ['konselor', ['dasbor', 'kalender']],
    'psikolog' => ['psikolog', ['dasbor']],
    'petugas_uks' => ['petugas_uks', ['dasbor', 'kalender']],
    'bendahara' => ['bendahara', ['dasbor', 'unit', 'tahun_ajaran', 'kalender']],
    'kasir_koperasi' => ['kasir_koperasi', ['dasbor']],
    'pustakawan' => ['pustakawan', ['dasbor', 'kalender']],
    'tendik' => ['tendik', ['dasbor', 'kalender']],
    'kesekretariatan' => ['kesekretariatan', ['dasbor', 'unit', 'kalender']],
    'santri' => ['santri', []],
    'wali_santri' => ['wali_santri', []],
    'alumni' => ['alumni', []],
]);

it('membuka hanya halaman yang diizinkan untuk peran', function (string $peran, array $boleh) {
    $user = pengguna($peran, [unit()], ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']);
    $this->actingAs($user);

    foreach (HALAMAN_FASE_1 as $kunci => $url) {
        $harapan = in_array($kunci, $boleh, true) ? 200 : 403;

        expect($this->get($url)->status())->toBe($harapan, "Peran {$peran} membuka {$url}");
    }
})->with('peran');

it('mencakup semua peran bawaan di SPEC §5.1', function () {
    $diuji = ['super_admin', 'admin_unit', 'mudir', 'wakil_kurikulum', 'wakil_kesiswaan', 'wakil_sarpras', 'wakil_humas',
        'ustadz', 'wali_kelas', 'musyrif', 'konselor', 'psikolog', 'petugas_uks', 'bendahara', 'kasir_koperasi', 'pustakawan',
        'tendik', 'kesekretariatan', 'santri', 'wali_santri', 'alumni'];

    expect(array_keys(Peran::bawaan()))->toEqualCanonicalizing($diuji);
});

it('menyembunyikan menu yang tidak diizinkan dari navigasi', function () {
    $this->actingAs(pengguna('ustadz', [unit()]));

    $this->get('/admin')
        ->assertOk()
        ->assertSee('Kalender Akademik')
        ->assertDontSee('Pengguna &amp; Akun', false)
        ->assertDontSee('Peran &amp; Izin', false)
        ->assertDontSee('Pengaturan Pondok');
});

it('memakai istilah pondok sebagai label peran', function () {
    app(Settings::class)->set('istilah.ustadz', 'Guru');
    app(Settings::class)->set('istilah.mudir', 'Kepala Sekolah');

    expect(Peran::label('ustadz'))->toBe('Guru')
        ->and(Peran::label('mudir'))->toBe('Kepala Sekolah')
        ->and(Peran::label('bendahara'))->toBe('Bendahara / Keuangan');

    app(Settings::class)->set('peran.bendahara', 'Keuangan Yayasan');

    expect(Peran::label('bendahara'))->toBe('Keuangan Yayasan');
});
