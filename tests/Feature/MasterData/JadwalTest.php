<?php

use App\Actions\Akademik\BuatJadwal;
use App\Actions\Akademik\BuatJamPelajaran;
use App\Actions\Akademik\UbahJadwal;
use App\Enums\Hari;
use App\Enums\ProfilJam;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\MapelKelas;
use App\Models\Ruang;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

function slot(Kelas $kelas, MapelKelas $mk, JamPelajaran $jam, Hari $hari = Hari::Senin, ?int $ruangId = null): array
{
    return [
        'kelas_id' => $kelas->id,
        'mapel_kelas_id' => $mk->id,
        'hari' => $hari->value,
        'jam_pelajaran_id' => $jam->id,
        'ruang_id' => $ruangId,
    ];
}

it('menolak ustadz yang sama mengajar di dua unit pada waktu beririsan meski profil jam berbeda', function () {
    $smp = unit('SMP', 'smp');
    $smk = unit('SMK', 'smk');
    $ustadz = ustadzUji(null, 'Ust. Lintas Unit');

    $kelasSmp = kelasUji($smp, nama: '7A');
    $kelasSmk = kelasUji($smk, nama: '10A', tingkat: 10);
    $jamSmp = jamUji($smp, 1, '07:00', '07:40');
    $jamSmk = jamUji($smk, 1, '07:30', '08:15'); // beririsan 07.30–07.40

    jalankan(BuatJadwal::class, admin(), slot($kelasSmp, mapelKelasUji($kelasSmp, $ustadz), $jamSmp));

    try {
        jalankan(BuatJadwal::class, admin(), slot($kelasSmk, mapelKelasUji($kelasSmk, $ustadz), $jamSmk));
        $this->fail('Bentrok ustadz tidak terdeteksi.');
    } catch (ValidationException $e) {
        expect(json_encode($e->errors()))->toContain('7A');
    }

    expect(Jadwal::query()->count())->toBe(1);
});

it('tidak bentrok bila waktunya bersebelahan, harinya berbeda, atau tahun ajarannya berbeda', function () {
    $smp = unit('SMP', 'smp');
    $ustadz = ustadzUji($smp);
    $kelasA = kelasUji($smp, nama: '7A');
    $kelasB = kelasUji($smp, nama: '7B');
    $jam1 = jamUji($smp, 1, '07:00', '07:40');
    $jam2 = jamUji($smp, 2, '07:40', '08:20');

    jalankan(BuatJadwal::class, admin(), slot($kelasA, mapelKelasUji($kelasA, $ustadz), $jam1));
    $mkB = mapelKelasUji($kelasB, $ustadz);
    jalankan(BuatJadwal::class, admin(), slot($kelasB, $mkB, $jam2));
    jalankan(BuatJadwal::class, admin(), slot($kelasB, $mkB, $jam1, Hari::Selasa));

    $taLama = taAktif($smp, '2025/2026', aktif: false);
    $kelasLama = kelasUji($smp, $taLama, '7A');
    jalankan(BuatJadwal::class, admin(), slot($kelasLama, mapelKelasUji($kelasLama, $ustadz), $jam1));

    expect(Jadwal::query()->count())->toBe(4);
});

it('menolak ruang yang sama dipakai dua kelas pada waktu beririsan', function () {
    $smp = unit('SMP', 'smp');
    $ruang = Ruang::query()->create(['kode' => 'LAB-1', 'nama' => 'Lab Komputer']);
    $kelasA = kelasUji($smp, nama: '7A');
    $kelasB = kelasUji($smp, nama: '7B');
    $jam = jamUji($smp, 1, '07:00', '07:40');

    jalankan(BuatJadwal::class, admin(), slot($kelasA, mapelKelasUji($kelasA, ustadzUji($smp, 'A')), $jam, ruangId: $ruang->id));

    expect(fn () => jalankan(BuatJadwal::class, admin(), slot($kelasB, mapelKelasUji($kelasB, ustadzUji($smp, 'B')), $jam, ruangId: $ruang->id)))
        ->toThrow(ValidationException::class, 'Ruang Lab Komputer sudah dipakai');
});

it('menolak dua mapel di slot kelas yang sama dan memperbolehkan ubah ke slot kosong', function () {
    $smp = unit('SMP', 'smp');
    $kelas = kelasUji($smp);
    $jam1 = jamUji($smp, 1, '07:00', '07:40');
    $jam2 = jamUji($smp, 2, '07:40', '08:20');
    $mk1 = mapelKelasUji($kelas, ustadzUji($smp, 'A'), 'FIQ');
    $mk2 = mapelKelasUji($kelas, ustadzUji($smp, 'B'), 'NHW');

    $hasil = jalankan(BuatJadwal::class, admin(), slot($kelas, $mk1, $jam1));

    expect(fn () => jalankan(BuatJadwal::class, admin(), slot($kelas, $mk2, $jam1)))->toThrow(ValidationException::class);

    jalankan(UbahJadwal::class, admin(), ['jadwal_id' => $hasil->subject?->getKey(), ...slot($kelas, $mk1, $jam2)]);
    jalankan(BuatJadwal::class, admin(), slot($kelas, $mk2, $jam1));

    expect(Jadwal::query()->count())->toBe(2);
});

it('menolak jam pelajaran yang beririsan pada profil yang sama', function () {
    $smp = unit('SMP', 'smp');
    $input = ['unit_id' => $smp->id, 'profil' => ProfilJam::Pagi->value, 'urutan' => 1, 'mulai' => '07:00', 'selesai' => '07:40'];

    jalankan(BuatJamPelajaran::class, admin(), $input);
    jalankan(BuatJamPelajaran::class, admin(), [...$input, 'profil' => ProfilJam::Sore->value]);

    expect(fn () => jalankan(BuatJamPelajaran::class, admin(), [...$input, 'urutan' => 2, 'mulai' => '07:30', 'selesai' => '08:00']))
        ->toThrow(ValidationException::class);
});

it('hanya pemegang izin jadwal yang boleh membuat jadwal', function () {
    $smp = unit('SMP', 'smp');
    $kelas = kelasUji($smp);
    $jam = jamUji($smp, 1, '07:00', '07:40');
    $mk = mapelKelasUji($kelas, ustadzUji($smp));

    expect(fn () => jalankan(BuatJadwal::class, pengguna('ustadz', [$smp]), slot($kelas, $mk, $jam)))
        ->toThrow(AuthorizationException::class);

    expect(jalankan(BuatJadwal::class, pengguna('wakil_kurikulum', [$smp]), slot($kelas, $mk, $jam))->isOk())->toBeTrue();
});
