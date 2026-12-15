<?php

use App\Actions\Akademik\BuatKelas;
use App\Actions\Akademik\KenaikanKelasMassal;
use App\Actions\Akademik\TempatkanSantri;
use App\Actions\Santri\MutasiSantri;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\MutasiSantri as Mutasi;
use App\Models\Santri;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

it('membuat kelas dengan wali kelas dan menolak wali kelas ganda dalam satu tahun ajaran', function () {
    $unit = unit('SMP', 'smp');
    $ta = taAktif($unit);
    $wali = ustadzUji($unit);
    $input = ['unit_id' => $unit->id, 'tahun_ajaran_id' => $ta->id, 'tingkat' => 7, 'nama' => '7A', 'wali_kelas_id' => $wali->id, 'kapasitas' => 30];

    expect(jalankan(BuatKelas::class, admin(), $input)->isOk())->toBeTrue();
    expect(fn () => jalankan(BuatKelas::class, admin(), [...$input, 'nama' => '7B']))->toThrow(ValidationException::class);
    expect(fn () => jalankan(BuatKelas::class, admin(), [...$input, 'wali_kelas_id' => null]))->toThrow(ValidationException::class);
});

it('menempatkan santri ke kelas, memindahkan dalam tahun ajaran yang sama, dan menjaga kapasitas', function () {
    $unit = unit('SMP', 'smp');
    $kelasA = kelasUji($unit, nama: '7A', attrs: ['kapasitas' => 2]);
    $kelasB = kelasUji($unit, nama: '7B');
    $s1 = santriUji($unit);
    $s2 = santriUji($unit);
    $s3 = santriUji($unit);

    jalankan(TempatkanSantri::class, admin(), ['kelas_id' => $kelasA->id, 'santri_ids' => [$s1->id, $s2->id]]);
    expect(fn () => jalankan(TempatkanSantri::class, admin(), ['kelas_id' => $kelasA->id, 'santri_ids' => [$s3->id]]))
        ->toThrow(ValidationException::class);

    jalankan(TempatkanSantri::class, admin(), ['kelas_id' => $kelasB->id, 'santri_ids' => [$s1->id]]);

    expect($s1->fresh()?->kelas_id)->toBe($kelasB->id)
        ->and(KelasSantri::query()->where('santri_id', $s1->id)->pluck('status')->map->value->all())
        ->toEqualCanonicalizing(['pindah', 'aktif']);
});

it('pratinjau kenaikan kelas tidak menyimpan, proses menaikkan, meninggalkan, dan meluluskan', function () {
    $unit = unit('SMP', 'smp');
    $ta1 = taAktif($unit, '2026/2027');
    $ta2 = taAktif($unit, '2027/2028', aktif: false);
    $asal = kelasUji($unit, $ta1, '7A', 7);
    $naik = kelasUji($unit, $ta2, '8A', 8);
    $tinggal = kelasUji($unit, $ta2, '7A', 7);
    [$a, $b] = [santriUji($unit, $asal), santriUji($unit, $asal)];

    $input = ['kelas_asal_id' => $asal->id, 'tanggal' => '2027-07-01', 'items' => [
        ['santri_id' => $a->id, 'aksi' => 'naik', 'kelas_tujuan_id' => $naik->id],
        ['santri_id' => $b->id, 'aksi' => 'tinggal', 'kelas_tujuan_id' => $tinggal->id],
    ]];

    $pratinjau = jalankan(KenaikanKelasMassal::class, admin(), $input, dryRun: true);
    expect($pratinjau->data['ringkasan'])->toBe(['naik' => 1, 'tinggal' => 1, 'lulus' => 0])
        ->and($a->fresh()?->kelas_id)->toBe($asal->id);

    jalankan(KenaikanKelasMassal::class, admin(), $input);

    expect($a->fresh()?->kelas_id)->toBe($naik->id)
        ->and($b->fresh()?->kelas_id)->toBe($tinggal->id)
        ->and(KelasSantri::query()->where('kelas_id', $asal->id)->pluck('status')->map->value->sort()->values()->all())->toBe(['naik', 'tinggal']);

    // Lulus dari tingkat akhir.
    $akhir = kelasUji($unit, $ta1, '9A', 9);
    $c = santriUji($unit, $akhir);
    jalankan(KenaikanKelasMassal::class, admin(), ['kelas_asal_id' => $akhir->id, 'items' => [['santri_id' => $c->id, 'aksi' => 'lulus']]]);

    expect($c->fresh()?->status)->toBe(StatusSantri::Lulus)
        ->and($c->fresh()?->kelas_id)->toBeNull();
});

it('menolak kenaikan ke tingkat yang salah, kelas penuh, dan agent (R3)', function () {
    $unit = unit('SMP', 'smp');
    $ta1 = taAktif($unit, '2026/2027');
    $ta2 = taAktif($unit, '2027/2028', aktif: false);
    $asal = kelasUji($unit, $ta1, '7A', 7);
    $penuh = kelasUji($unit, $ta2, '8A', 8, ['kapasitas' => 1]);
    $salah = kelasUji($unit, $ta2, '7B', 7);
    [$a, $b] = [santriUji($unit, $asal), santriUji($unit, $asal)];

    expect(fn () => jalankan(KenaikanKelasMassal::class, admin(), ['kelas_asal_id' => $asal->id, 'items' => [
        ['santri_id' => $a->id, 'aksi' => 'naik', 'kelas_tujuan_id' => $salah->id],
    ]]))->toThrow(ValidationException::class, 'tingkat lebih tinggi');

    expect(fn () => jalankan(KenaikanKelasMassal::class, admin(), ['kelas_asal_id' => $asal->id, 'items' => [
        ['santri_id' => $a->id, 'aksi' => 'naik', 'kelas_tujuan_id' => $penuh->id],
        ['santri_id' => $b->id, 'aksi' => 'naik', 'kelas_tujuan_id' => $penuh->id],
    ]]))->toThrow(ValidationException::class, 'tidak cukup');

    $agent = jalankan(KenaikanKelasMassal::class, agentActor(Risk::R2), ['kelas_asal_id' => $asal->id, 'items' => [
        ['santri_id' => $a->id, 'aksi' => 'naik', 'kelas_tujuan_id' => $penuh->id],
    ]]);
    expect($agent->status)->toBe(ResultStatus::Rejected);
});

it('menyarankan kelas tujuan dengan rombel yang sama', function () {
    $unit = unit('SMP', 'smp');
    $ta2 = taAktif($unit, '2027/2028', aktif: false);
    $asal = kelasUji($unit, nama: '7B', tingkat: 7);
    $tujuan = collect([kelasUji($unit, $ta2, '8A', 8), $b = kelasUji($unit, $ta2, '8B', 8)]);

    expect(KenaikanKelasMassal::saran($asal, $tujuan, 9))->toBe(['aksi' => 'naik', 'kelas_tujuan_id' => $b->id])
        ->and(KenaikanKelasMassal::saran(kelasUji($unit, nama: '9A', tingkat: 9), $tujuan, 9))->toBe(['aksi' => 'lulus', 'kelas_tujuan_id' => null]);
});

it('mencatat mutasi keluar dengan nomor surat berurutan dan menutup kelas aktif', function () {
    $unit = unit('SMP', 'smp');
    $kelas = kelasUji($unit);
    [$a, $b] = [santriUji($unit, $kelas), santriUji($unit, $kelas)];
    $admin = pengguna('admin_unit', [$unit]);

    $m1 = jalankan(MutasiSantri::class, $admin, ['santri_id' => $a->id, 'jenis' => 'keluar', 'tanggal' => now()->toDateString(), 'alasan' => 'Pindah domisili', 'sekolah_tujuan' => 'MTs Negeri 1']);
    $m2 = jalankan(MutasiSantri::class, $admin, ['santri_id' => $b->id, 'jenis' => 'keluar', 'tanggal' => now()->toDateString(), 'alasan' => 'Berhenti sekolah', 'status_akhir' => 'keluar']);

    expect($m1->data['nomor_surat'])->toStartWith('001/PP/MTS/')
        ->and($m2->data['nomor_surat'])->toStartWith('002/PP/MTS/')
        ->and($a->fresh()?->status)->toBe(StatusSantri::MutasiKeluar)
        ->and($b->fresh()?->status)->toBe(StatusSantri::Keluar)
        ->and($a->fresh()?->kelas_id)->toBeNull()
        ->and(KelasSantri::query()->where('santri_id', $a->id)->value('status'))->toBe(StatusKelasSantri::Pindah);
});

it('memindahkan santri antar unit dengan NIS baru dan kelas tujuan', function () {
    $smp = unit('SMP', 'smp');
    $smk = unit('SMK', 'smk');
    $santri = santriUji($smp, kelasUji($smp));
    $kelasSmk = kelasUji($smk, nama: '10A', tingkat: 10);

    jalankan(MutasiSantri::class, admin(), [
        'santri_id' => $santri->id,
        'jenis' => 'pindah_unit',
        'tanggal' => now()->toDateString(),
        'alasan' => 'Melanjutkan ke SMK',
        'unit_tujuan_id' => $smk->id,
        'kelas_tujuan_id' => $kelasSmk->id,
        'nis_baru' => 'K-001',
    ]);

    $santri = Santri::query()->findOrFail($santri->id);

    expect($santri->unit_id)->toBe($smk->id)
        ->and($santri->nis)->toBe('K-001')
        ->and($santri->kelas_id)->toBe($kelasSmk->id)
        ->and(Mutasi::query()->where('santri_id', $santri->id)->value('unit_tujuan_id'))->toBe($smk->id);
});

it('admin unit tidak dapat memutasi santri unit lain', function () {
    $smp = unit('SMP', 'smp');
    $smk = unit('SMK', 'smk');
    $santri = santriUji($smk);

    expect(fn () => jalankan(MutasiSantri::class, pengguna('admin_unit', [$smp]), [
        'santri_id' => $santri->id, 'jenis' => 'keluar', 'tanggal' => now()->toDateString(), 'alasan' => 'Pindah domisili',
    ]))->toThrow(AuthorizationException::class);

    expect(Kelas::query()->count())->toBe(0);
});
