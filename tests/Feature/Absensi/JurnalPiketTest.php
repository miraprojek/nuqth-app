<?php

use App\Actions\Absensi\BuatJadwalPiket;
use App\Actions\Absensi\CatatAbsensiSesi;
use App\Actions\Absensi\HapusJadwalPiket;
use App\Actions\Absensi\IsiJurnalMengajar;
use App\Actions\Absensi\LaporKeamananKelas;
use App\Actions\Absensi\TindakLanjutLaporanKeamanan;
use App\Actions\Absensi\TugaskanPengganti;
use App\Actions\Absensi\VerifikasiJurnal;
use App\Models\JadwalPiket;
use App\Models\JurnalMengajar;
use App\Models\KalenderEvent;
use App\Models\LaporanKeamananKelas;
use App\Queries\KelasKosong;
use App\Queries\SesiMengajar;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => hariUji());

it('ustadz mengisi jurnal sesinya; jurnal terverifikasi terkunci', function () {
    $k = kelasAbsen(1);
    $user = $k['ustadz']->user;

    jalankan(IsiJurnalMengajar::class, $user, ['jadwal_id' => $k['jadwal']->id, 'materi' => 'Bab 3: Thaharah', 'catatan' => 'Lanjut praktik']);
    $jurnal = JurnalMengajar::query()->withoutGlobalScopes()->sole();

    expect($jurnal->pegawai_id)->toBe($k['ustadz']->id)
        ->and($jurnal->materi)->toBe('Bab 3: Thaharah');

    jalankan(IsiJurnalMengajar::class, $user, ['jadwal_id' => $k['jadwal']->id, 'materi' => 'Bab 3: Thaharah (lanjutan)']);
    expect($jurnal->fresh()?->materi)->toBe('Bab 3: Thaharah (lanjutan)');

    $wakil = pengguna('wakil_kurikulum', [$k['unit']]);
    $hasil = jalankan(VerifikasiJurnal::class, $wakil, ['jurnal_ids' => [$jurnal->id], 'catatan' => 'Sesuai RPP']);

    expect($hasil->data['diverifikasi'])->toBe(1)
        ->and($jurnal->fresh()?->diverifikasi_oleh)->toBe($wakil->id);

    expect(fn () => jalankan(IsiJurnalMengajar::class, $user, ['jadwal_id' => $k['jadwal']->id, 'materi' => 'Diubah setelah verifikasi']))
        ->toThrow(ValidationException::class, 'sudah diverifikasi');

    expect(fn () => jalankan(VerifikasiJurnal::class, $user, ['jurnal_ids' => [$jurnal->id]]))->toThrow(AuthorizationException::class);
});

it('verifikasi massal melewati jurnal yang sudah diverifikasi dan menolak jurnal unit lain', function () {
    $smp = kelasAbsen(1);
    $smk = kelasAbsen(1, unit('SMK', 'smk'), '10A', '07:00', '07:45');
    jalankan(IsiJurnalMengajar::class, $smp['ustadz']->user, ['jadwal_id' => $smp['jadwal']->id, 'materi' => 'Materi SMP']);
    jalankan(IsiJurnalMengajar::class, $smk['ustadz']->user, ['jadwal_id' => $smk['jadwal']->id, 'materi' => 'Materi SMK']);
    [$j1, $j2] = JurnalMengajar::query()->withoutGlobalScopes()->orderBy('id')->get()->all();

    $wakilSmp = pengguna('wakil_kurikulum', [$smp['unit']]);

    expect(fn () => jalankan(VerifikasiJurnal::class, $wakilSmp, ['jurnal_ids' => [$j1->id, $j2->id]]))->toThrow(AuthorizationException::class);

    jalankan(VerifikasiJurnal::class, admin(), ['jurnal_ids' => [$j1->id]]);
    $hasil = jalankan(VerifikasiJurnal::class, admin(), ['jurnal_ids' => [$j1->id, $j2->id]]);

    expect($hasil->data)->toBe(['diverifikasi' => 1, 'dilewati' => 1]);
});

it('mendeteksi kelas kosong setelah jam mulai lewat, tidak di hari libur, dan hilang setelah diabsen', function () {
    $pagi = kelasAbsen(1, mulai: '07:00', selesai: '07:40');
    $siang = kelasAbsen(1, $pagi['unit'], '7B', '10:00', '10:40');
    $query = app(KelasKosong::class);

    hariUji('2026-12-14 08:00:00');
    expect($query->pada(today())->map(fn ($r) => $r['jadwal']->id)->all())->toBe([$pagi['jadwal']->id]);

    hariUji('2026-12-14 11:00:00');
    expect($query->pada(today()))->toHaveCount(2);

    jalankan(CatatAbsensiSesi::class, $siang['ustadz']->user, ['jadwal_id' => $siang['jadwal']->id, 'entri' => entriAbsen($siang['santri'])]);
    jalankan(IsiJurnalMengajar::class, $pagi['ustadz']->user, ['jadwal_id' => $pagi['jadwal']->id, 'materi' => 'Materi pagi']);
    expect($query->pada(today()))->toHaveCount(0);

    // Senin depan libur: tidak ada kelas kosong. Tanggal yang belum terjadi juga kosong.
    KalenderEvent::query()->create(['judul' => 'Libur semester', 'jenis' => 'libur', 'tanggal_mulai' => '2026-12-21', 'tanggal_selesai' => '2026-12-21']);
    expect($query->pada(Carbon::parse('2026-12-21')))->toHaveCount(0);
    hariUji('2026-12-21 11:00:00');
    expect($query->pada(today()))->toHaveCount(0);
});

it('menugaskan pengganti: menolak pengampu sendiri, ustadz yang sedang mengajar, dan hari yang lewat', function () {
    $k = kelasAbsen(1);
    $sibuk = kelasAbsen(1, $k['unit'], '7B'); // jam sama, ustadz lain
    $bebas = ustadzUji($k['unit'], 'Ust. Bebas');
    $wakil = pengguna('wakil_kurikulum', [$k['unit']]);
    $input = ['jadwal_id' => $k['jadwal']->id, 'alasan' => 'Sakit'];

    expect(fn () => jalankan(TugaskanPengganti::class, $wakil, [...$input, 'pegawai_pengganti_id' => $k['ustadz']->id]))
        ->toThrow(ValidationException::class, 'pengampu sesi itu sendiri');
    expect(fn () => jalankan(TugaskanPengganti::class, $wakil, [...$input, 'pegawai_pengganti_id' => $sibuk['ustadz']->id]))
        ->toThrow(ValidationException::class, 'sudah mengajar');
    expect(fn () => jalankan(TugaskanPengganti::class, $wakil, [...$input, 'tanggal' => '2026-12-07', 'pegawai_pengganti_id' => $bebas->id]))
        ->toThrow(ValidationException::class);
    expect(fn () => jalankan(TugaskanPengganti::class, $k['ustadz']->user, [...$input, 'pegawai_pengganti_id' => $bebas->id]))
        ->toThrow(AuthorizationException::class);

    jalankan(TugaskanPengganti::class, $wakil, [...$input, 'pegawai_pengganti_id' => $bebas->id]);

    // Tidak bisa menggantikan dua sesi pada jam yang sama.
    expect(fn () => jalankan(TugaskanPengganti::class, $wakil, ['jadwal_id' => $sibuk['jadwal']->id, 'alasan' => 'Rapat', 'pegawai_pengganti_id' => $bebas->id]))
        ->toThrow(ValidationException::class, 'sudah menggantikan');

    $sesi = app(SesiMengajar::class)->untukPegawai($bebas->id, today());
    expect($sesi)->toHaveCount(1)
        ->and($sesi->first()['pengganti'])->not->toBeNull();

    $asal = app(SesiMengajar::class)->untukPegawai($k['ustadz']->id, today());
    expect($asal->first()['digantikan']?->pegawai_pengganti_id)->toBe($bebas->id);

    // Jurnal yang diisi pengganti tercatat atas nama pengganti dan terhubung ke penugasan.
    jalankan(IsiJurnalMengajar::class, $bebas->user, ['jadwal_id' => $k['jadwal']->id, 'materi' => 'Diisi pengganti']);
    $jurnal = JurnalMengajar::query()->withoutGlobalScopes()->sole();
    expect($jurnal->pegawai_id)->toBe($bebas->id)
        ->and($jurnal->penugasan_pengganti_id)->not->toBeNull();
});

it('mengelola jadwal piket per unit tanpa duplikat dan sesuai cakupan unit', function () {
    $smp = unit('SMP', 'smp');
    $smk = unit('SMK', 'smk');
    $petugas = ustadzUji($smp, 'Ust. Piket');
    $admin = pengguna('admin_unit', [$smp]);

    $hasil = jalankan(BuatJadwalPiket::class, $admin, ['unit_id' => $smp->id, 'hari' => 1, 'pegawai_id' => $petugas->id]);
    expect(JadwalPiket::query()->withoutGlobalScopes()->sole()->tugas)->toBe('Piket harian');

    expect(fn () => jalankan(BuatJadwalPiket::class, $admin, ['unit_id' => $smp->id, 'hari' => 1, 'pegawai_id' => $petugas->id]))
        ->toThrow(ValidationException::class, 'sudah terjadwal piket hari Senin');
    expect(fn () => jalankan(BuatJadwalPiket::class, $admin, ['unit_id' => $smk->id, 'hari' => 1, 'pegawai_id' => $petugas->id]))
        ->toThrow(AuthorizationException::class);

    jalankan(HapusJadwalPiket::class, $admin, ['jadwal_piket_id' => $hasil->data['id']]);
    expect(JadwalPiket::query()->withoutGlobalScope('unit')->count())->toBe(0);

    // Bisa dijadwalkan lagi setelah dihapus (baris lama dipulihkan).
    jalankan(BuatJadwalPiket::class, $admin, ['unit_id' => $smp->id, 'hari' => 1, 'pegawai_id' => $petugas->id, 'tugas' => 'Keamanan kelas']);
    expect(JadwalPiket::query()->withoutGlobalScopes()->withTrashed()->count())->toBe(1)
        ->and(JadwalPiket::query()->withoutGlobalScope('unit')->sole()->tugas)->toBe('Keamanan kelas');
});

it('laporan keamanan kelas: ustadz melapor, diteruskan ke BK, lalu diselesaikan konselor', function () {
    $k = kelasAbsen(3);
    $pelapor = ustadzUji($k['unit'], 'Ust. Keamanan')->user; // bukan pengampu kelas itu

    $hasil = jalankan(LaporKeamananKelas::class, $pelapor, [
        'kelas_id' => $k['kelas']->id, 'jadwal_id' => $k['jadwal']->id, 'jam' => '07:15',
        'santri' => [['santri_id' => $k['santri'][0]->id, 'keterangan' => 'Di kantin'], ['santri_id' => $k['santri'][1]->id]],
    ]);

    $laporan = LaporanKeamananKelas::query()->withoutGlobalScopes()->with('santri')->sole();
    expect($laporan->santri)->toHaveCount(2)
        ->and($laporan->status->value)->toBe('menunggu')
        ->and($laporan->pelapor_id)->toBe($pelapor->id);

    expect(fn () => jalankan(LaporKeamananKelas::class, $pelapor, ['kelas_id' => $k['kelas']->id, 'santri' => [['santri_id' => santriUji($k['unit'])->id]]]))
        ->toThrow(ValidationException::class, 'bukan anggota aktif');

    $wakil = pengguna('wakil_kesiswaan', [$k['unit']]);
    $konselor = pengguna('konselor', [$k['unit']]);

    expect(fn () => jalankan(TindakLanjutLaporanKeamanan::class, $pelapor, ['laporan_id' => $laporan->id, 'status' => 'diteruskan_bk']))
        ->toThrow(AuthorizationException::class);

    jalankan(TindakLanjutLaporanKeamanan::class, $wakil, ['laporan_id' => $laporan->id, 'status' => 'diteruskan_bk']);
    expect(fn () => jalankan(TindakLanjutLaporanKeamanan::class, $konselor, ['laporan_id' => $laporan->id, 'status' => 'selesai']))
        ->toThrow(ValidationException::class);

    jalankan(TindakLanjutLaporanKeamanan::class, $konselor, ['laporan_id' => $laporan->id, 'status' => 'selesai', 'tindak_lanjut' => 'Konseling & surat teguran']);
    expect($laporan->fresh()?->status->value)->toBe('selesai');

    expect(fn () => jalankan(TindakLanjutLaporanKeamanan::class, $konselor, ['laporan_id' => $laporan->id, 'status' => 'diteruskan_bk']))
        ->toThrow(ValidationException::class, 'sudah selesai');
});
