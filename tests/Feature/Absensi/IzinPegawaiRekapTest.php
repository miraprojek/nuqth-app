<?php

use App\Actions\Absensi\AjukanIzinSantri;
use App\Actions\Absensi\CatatAbsensiHarian;
use App\Actions\Absensi\CatatAbsensiSesi;
use App\Actions\Absensi\CatatGerbangIzin;
use App\Actions\Absensi\PutuskanIzinSantri;
use App\Actions\Kepegawaian\CatatAbsensiPegawai;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AbsensiPegawai;
use App\Models\IzinSantri;
use App\Models\KalenderEvent;
use App\Models\Santri;
use App\Queries\IzinBerjalan;
use App\Queries\PolaBolos;
use App\Queries\RekapKehadiran;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => hariUji());

function izinUji(Santri $santri, string $mulai = '2026-12-14 09:00', string $kembali = '2026-12-14 12:00', string $jenis = 'keluar'): int
{
    return (int) jalankan(AjukanIzinSantri::class, Actor::system(), [
        'santri_id' => $santri->id, 'jenis' => $jenis, 'keperluan' => 'Berobat ke puskesmas', 'tujuan' => 'Puskesmas',
        'mulai' => $mulai, 'rencana_kembali' => $kembali,
    ])->data['id'];
}

it('alur izin keluar: ajukan, setujui bernomor, keluar, kembali terlambat', function () {
    $k = kelasAbsen(1);
    $santri = $k['santri'][0];
    $musyrif = pengguna('musyrif', [$k['unit']]);
    $kesiswaan = pengguna('wakil_kesiswaan', [$k['unit']]);

    $id = (int) jalankan(AjukanIzinSantri::class, $musyrif, [
        'santri_id' => $santri->id, 'jenis' => 'keluar', 'keperluan' => 'Membeli kitab', 'mulai' => '2026-12-14 09:00', 'rencana_kembali' => '2026-12-14 11:00',
    ])->data['id'];

    expect(fn () => jalankan(CatatGerbangIzin::class, $musyrif, ['izin_id' => $id, 'aksi' => 'keluar']))
        ->toThrow(ValidationException::class, 'sudah disetujui');
    expect(fn () => jalankan(PutuskanIzinSantri::class, $musyrif, ['izin_id' => $id, 'keputusan' => 'setujui']))
        ->toThrow(AuthorizationException::class);

    $hasil = jalankan(PutuskanIzinSantri::class, $kesiswaan, ['izin_id' => $id, 'keputusan' => 'setujui']);
    expect($hasil->data['nomor'])->toBe('001/PP/IZN/XII/2026');

    hariUji('2026-12-14 09:05:00');
    izinkanData($santri, 'gps'); // koordinat santri hanya disimpan bila wali mengizinkan GPS (D-043)
    jalankan(CatatGerbangIzin::class, $musyrif, ['izin_id' => $id, 'aksi' => 'keluar', 'lat' => -7.87, 'lng' => 111.46]);
    $izin = IzinSantri::query()->withoutGlobalScopes()->findOrFail($id);
    expect($izin->status->value)->toBe('keluar')
        ->and($izin->lat_keluar)->not->toBeNull()
        ->and($izin->isTerlambat())->toBeFalse();

    hariUji('2026-12-14 11:40:00'); // rencana 11.00 + toleransi 15 menit
    expect($izin->isTerlambat())->toBeTrue();

    $kembali = jalankan(CatatGerbangIzin::class, $musyrif, ['izin_id' => $id, 'aksi' => 'kembali']);
    expect($kembali->warnings[0])->toContain('terlambat kembali 40 menit')
        ->and($kembali->data['terlambat_menit'])->toBe(40);
});

it('menolak izin yang beririsan dengan izin berjalan dan membolehkan setelah ditolak', function () {
    $k = kelasAbsen(1);
    $santri = $k['santri'][0];
    $id = izinUji($santri);

    expect(fn () => izinUji($santri, '2026-12-14 10:00', '2026-12-14 13:00'))->toThrow(ValidationException::class, 'izin berjalan');

    expect(fn () => jalankan(PutuskanIzinSantri::class, admin(), ['izin_id' => $id, 'keputusan' => 'tolak']))->toThrow(ValidationException::class);
    jalankan(PutuskanIzinSantri::class, admin(), ['izin_id' => $id, 'keputusan' => 'tolak', 'alasan' => 'Tidak ada pendamping']);

    expect(izinUji($santri, '2026-12-14 10:00', '2026-12-14 13:00'))->toBeGreaterThan($id);
});

it('wali kelas hanya mengajukan izin untuk santri di kelasnya; agent tidak bisa langsung menyetujui (R2)', function () {
    $k = kelasAbsen(1);
    $lain = santriUji($k['unit'], kelasUji($k['unit'], nama: '7Z'));
    $wali = pengguna('wali_kelas', [$k['unit']]);

    expect(fn () => jalankan(AjukanIzinSantri::class, $wali, ['santri_id' => $lain->id, 'jenis' => 'keluar', 'keperluan' => 'Keperluan', 'mulai' => '2026-12-14 09:00', 'rencana_kembali' => '2026-12-14 10:00']))
        ->toThrow(AuthorizationException::class);

    $id = izinUji($k['santri'][0]);
    $hasil = jalankan(PutuskanIzinSantri::class, agentActor(Risk::R1), ['izin_id' => $id, 'keputusan' => 'setujui']);

    expect($hasil->isOk())->toBeFalse()
        ->and(IzinSantri::query()->withoutGlobalScopes()->findOrFail($id)->status->value)->toBe('diajukan');
});

it('izin berjalan mengisi status otomatis: izin keluar hanya untuk sesi yang beririsan, izin sakit juga untuk harian', function () {
    $k = kelasAbsen(2);
    [$a, $b] = $k['santri'];
    jalankan(PutuskanIzinSantri::class, admin(), ['izin_id' => izinUji($a, '2026-12-14 07:10', '2026-12-14 09:00'), 'keputusan' => 'setujui']);
    jalankan(PutuskanIzinSantri::class, admin(), ['izin_id' => izinUji($b, '2026-12-13 15:00', '2026-12-16 15:00', 'sakit'), 'keputusan' => 'setujui']);

    $query = app(IzinBerjalan::class);
    $sesi = $query->untukRentang([$a->id, $b->id], Carbon::parse('2026-12-14 07:00'), Carbon::parse('2026-12-14 07:40'), harian: false);
    $harian = $query->untukRentang([$a->id, $b->id], Carbon::parse('2026-12-14 00:00'), Carbon::parse('2026-12-15 00:00'), harian: true);
    $siang = $query->untukRentang([$a->id], Carbon::parse('2026-12-14 10:00'), Carbon::parse('2026-12-14 10:40'), harian: false);

    expect($sesi->keys()->sort()->values()->all())->toBe([$a->id, $b->id])
        ->and($harian->keys()->all())->toBe([$b->id])
        ->and($harian->first()->jenis->statusKehadiran()->value)->toBe('sakit')
        ->and($siang)->toHaveCount(0);
});

it('mencatat absensi pegawai massal, menolak pegawai unit lain, dan hanya mencatat perubahan', function () {
    $smp = unit('SMP', 'smp');
    $smk = unit('SMK', 'smk');
    $a = ustadzUji($smp, 'Ust. A');
    $b = ustadzUji($smp, 'Ust. B');
    $c = ustadzUji($smk, 'Ust. C');
    $admin = pengguna('admin_unit', [$smp]);

    $hasil = jalankan(CatatAbsensiPegawai::class, $admin, ['tanggal' => '2026-12-14', 'entri' => [
        ['pegawai_id' => $a->id, 'status' => 'hadir', 'jam_masuk' => '06:45', 'jam_pulang' => '13:00'],
        ['pegawai_id' => $b->id, 'status' => 'sakit', 'jam_masuk' => '07:00', 'keterangan' => 'Demam'],
    ]]);

    expect($hasil->data['baru'])->toBe(2)
        ->and(AbsensiPegawai::query()->withoutGlobalScopes()->where('pegawai_id', $b->id)->value('jam_masuk'))->toBeNull();

    $ulang = jalankan(CatatAbsensiPegawai::class, $admin, ['tanggal' => '2026-12-14', 'entri' => [
        ['pegawai_id' => $a->id, 'status' => 'hadir', 'jam_masuk' => '06:45', 'jam_pulang' => '13:00'],
    ]]);
    expect($ulang->warnings)->toContain('Tidak ada perubahan.');

    expect(fn () => jalankan(CatatAbsensiPegawai::class, $admin, ['tanggal' => '2026-12-14', 'entri' => [['pegawai_id' => $c->id, 'status' => 'hadir']]]))
        ->toThrow(AuthorizationException::class);
    expect(fn () => jalankan(CatatAbsensiPegawai::class, $admin, ['tanggal' => '2026-12-15', 'entri' => [['pegawai_id' => $a->id, 'status' => 'hadir']]]))
        ->toThrow(ValidationException::class);
    expect(fn () => jalankan(CatatAbsensiPegawai::class, $admin, ['tanggal' => '2026-12-14', 'entri' => [['pegawai_id' => $a->id, 'status' => 'hadir', 'jam_masuk' => '10:00', 'jam_pulang' => '09:00']]]))
        ->toThrow(ValidationException::class, 'Jam pulang');
    expect(fn () => jalankan(CatatAbsensiPegawai::class, $a->user, ['tanggal' => '2026-12-14', 'entri' => [['pegawai_id' => $a->id, 'status' => 'hadir']]]))
        ->toThrow(AuthorizationException::class);
});

it('rekap kehadiran hanya menghitung hari efektif, memisahkan belum tercatat dari alpa', function () {
    $k = kelasAbsen(2);
    [$a, $b] = $k['santri'];
    // Pekan 7–13 Des 2026: Senin 7 … Ahad 13. Jumat 11 bukan hari sekolah; Kamis 10 libur kalender.
    KalenderEvent::query()->create(['judul' => 'Libur lokal', 'jenis' => 'libur', 'tanggal_mulai' => '2026-12-10', 'tanggal_selesai' => '2026-12-10']);

    $isi = function (string $tgl, array $kecuali = []) use ($k): void {
        jalankan(CatatAbsensiHarian::class, Actor::system(), ['kelas_id' => $k['kelas']->id, 'tanggal' => $tgl, 'entri' => entriAbsen($k['santri'], $kecuali)]);
    };

    $isi('2026-12-07');
    $isi('2026-12-08', [$b->id => 'alpa']);
    $isi('2026-12-09', [$b->id => 'sakit']);
    $isi('2026-12-12', [$a->id => 'dispensasi']);
    // 13 Des (Ahad) sengaja tidak diabsen.

    $rekap = collect(app(RekapKehadiran::class)->perSantri($k['kelas'], Carbon::parse('2026-12-07'), Carbon::parse('2026-12-13')))->keyBy('santri_id');

    expect($rekap[$a->id])->toMatchArray(['hari_efektif' => 5, 'hadir' => 3, 'dispensasi' => 1, 'tercatat' => 4, 'belum_tercatat' => 1, 'alpa' => 0, 'persen' => 100.0])
        ->and($rekap[$b->id])->toMatchArray(['hadir' => 2, 'alpa' => 1, 'sakit' => 1, 'persen' => 50.0]);

    $kelas = app(RekapKehadiran::class)->perKelas([$k['kelas']->id], Carbon::parse('2026-12-07'), Carbon::parse('2026-12-13'))[0];
    expect($kelas)->toMatchArray(['santri' => 2, 'hari_efektif' => 5, 'tercatat' => 8, 'belum_tercatat' => 2, 'alpa' => 1, 'persen' => 75.0]);
});

it('rekap bolos mendeteksi alpa berulang, alpa beruntun lintas hari libur, dan bolos jam pelajaran', function () {
    $k = kelasAbsen(4);
    [$rajin, $sering, $beruntun, $cabut] = $k['santri'];
    $sistem = Actor::system();
    // Jumat 11 Des bukan hari sekolah: Kamis 10 → Sabtu 12 tetap "berturut-turut".
    $hari = ['2026-12-03' => [$sering->id => 'alpa'], '2026-12-07' => [$sering->id => 'alpa', $cabut->id => 'hadir'], '2026-12-09' => [$sering->id => 'alpa'],
        '2026-12-10' => [$beruntun->id => 'alpa'], '2026-12-12' => [$beruntun->id => 'alpa']];

    foreach ($hari as $tgl => $kecuali) {
        jalankan(CatatAbsensiHarian::class, $sistem, ['kelas_id' => $k['kelas']->id, 'tanggal' => $tgl, 'entri' => entriAbsen($k['santri'], $kecuali)]);
    }

    // Hadir harian tetapi alpa di sesi pada tiga Senin.
    foreach (['2026-11-30', '2026-12-07', '2026-12-14'] as $senin) {
        jalankan(CatatAbsensiHarian::class, $sistem, ['kelas_id' => $k['kelas']->id, 'tanggal' => $senin, 'entri' => entriAbsen($k['santri'], $hari[$senin] ?? [])]);
        jalankan(CatatAbsensiSesi::class, $sistem, ['jadwal_id' => $k['jadwal']->id, 'tanggal' => $senin, 'entri' => entriAbsen($k['santri'], [$cabut->id => 'alpa'])]);
    }

    $hasil = collect(app(PolaBolos::class)->deteksi([$k['kelas']->id]))->keyBy('santri_id');

    expect($hasil->keys()->sort()->values()->all())->toBe(collect([$sering->id, $beruntun->id, $cabut->id])->sort()->values()->all())
        ->and($hasil[$sering->id]['alpa'])->toBe(3)
        ->and($hasil[$beruntun->id]['alpa_beruntun'])->toBe(2)
        ->and($hasil[$cabut->id]['bolos_sesi'])->toBe(3)
        ->and($hasil[$cabut->id]['alasan'][0])->toContain('alpa di 3 jam pelajaran');
});
