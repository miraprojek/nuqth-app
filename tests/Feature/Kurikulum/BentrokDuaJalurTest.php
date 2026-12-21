<?php

use App\Actions\Akademik\BuatJadwal;
use App\Enums\RumpunMapel;
use App\Models\Jadwal;
use App\Models\KelasSantri;
use App\Models\MapelKelas;
use App\Models\Ruang;
use Illuminate\Validation\ValidationException;

/* Tahap 12B (c) bagian bentrok + penjagaan 1: periode lintas unit dicocokkan lewat nama tahun ajaran. */

function rombelKedua(array $d, $santri): void
{
    KelasSantri::query()->create(['kelas_id' => $d['formal']->id, 'santri_id' => $santri->id, 'tahun_ajaran_id' => $d['formal']->tahun_ajaran_id, 'status' => 'aktif', 'mulai' => '2026-07-13']);
}

function buatSlot($kelas, $mapel, $jam, ?int $guru = null, ?int $ruang = null)
{
    $mk = MapelKelas::query()->create(['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id, 'pegawai_id' => $guru, 'jam_per_minggu' => 2]);

    return jalankan(BuatJadwal::class, admin(), ['kelas_id' => $kelas->id, 'mapel_kelas_id' => $mk->id, 'hari' => 1, 'jam_pelajaran_id' => $jam->id, 'ruang_id' => $ruang]);
}

it('menolak slot yang beririsan dengan pelajaran santri di rombel keduanya walau id tahun ajaran berbeda', function () {
    $d = duaJalurUji();
    expect($d['biasa']->tahun_ajaran_id)->not->toBe($d['formal']->tahun_ajaran_id);
    $s = santriUji($d['tmi'], $d['biasa'], ['nama' => 'Ahmad Dua Rombel']);
    rombelKedua($d, $s);
    slotUji($d['formal'], mapelRumpun($d['smk'], RumpunMapel::KejuruanFormal, 'JAR'), '14:00', '15:00');
    $nahwu = mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'NHW');

    try {
        buatSlot($d['biasa'], $nahwu, jamUji($d['tmi'], 1, '14:30', '15:10'));
        $this->fail('Bentrok santri tidak terdeteksi.');
    } catch (ValidationException $e) {
        expect($e->errors()['jam_pelajaran_id'][0])->toContain('Ahmad Dua Rombel')->toContain('X TKJ 1');
    }

    // Jam yang bersebelahan aman.
    $fiqih = mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'FQH');
    expect(buatSlot($d['biasa'], $fiqih, jamUji($d['tmi'], 2, '15:00', '15:40'))->isOk())->toBeTrue()
        ->and(Jadwal::query()->count())->toBe(2);
});

it('tetap menolak bentrok guru dan ruang lintas jalur', function () {
    $d = duaJalurUji();
    $guru = ustadzUji($d['tmi']);
    $ruang = Ruang::query()->create(['kode' => 'R-01', 'nama' => 'Ruang 1']);
    $jam = jamUji($d['smk'], 1, '14:00', '15:00');
    $jamTmi = jamUji($d['tmi'], 1, '14:30', '15:10');
    buatSlot($d['formal'], mapelRumpun($d['smk'], RumpunMapel::KejuruanFormal, 'JAR'), $jam, $guru->id, $ruang->id);

    expect(fn () => buatSlot($d['biasa'], mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'NHW'), $jamTmi, $guru->id))->toThrow(ValidationException::class)
        ->and(fn () => buatSlot($d['biasa'], mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'SHF'), $jamTmi, null, $ruang->id))->toThrow(ValidationException::class);
});

it('mengabaikan jadwal rombel lama dari tahun ajaran bernama lain', function () {
    $d = duaJalurUji();
    $s = santriUji($d['tmi'], $d['biasa']);
    rombelKedua($d, $s);
    $d['formal']->tahunAjaran->update(['nama' => '2025/2026']);
    slotUji($d['formal'], mapelRumpun($d['smk'], RumpunMapel::KejuruanFormal, 'JAR'), '14:00', '15:00');

    expect(buatSlot($d['biasa'], mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'NHW'), jamUji($d['tmi'], 1, '14:30', '15:10'))->isOk())->toBeTrue();
});
