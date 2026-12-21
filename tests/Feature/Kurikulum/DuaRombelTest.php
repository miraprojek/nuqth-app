<?php

use App\Actions\Akademik\TempatkanSantri;
use App\Enums\RumpunMapel;
use App\Enums\StatusKelasSantri;
use App\Enums\TipeRombel;
use App\Models\KelasSantri;
use App\Models\Santri;
use App\Support\Akademik\AnggotaRombel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/* Tahap 12B (a): satu santri, dua rombel murni; rombel formal campuran. */

it('menempatkan santri TMI Biasa & Intensif di X TKJ 1 bersama siswa formal murni tanpa menutup rombel pondoknya', function () {
    ['tmi' => $tmi, 'smk' => $smk, 'biasa' => $biasa, 'intensif' => $intensif, 'formal' => $formal] = duaJalurUji();
    $a = santriUji($tmi, $biasa);
    $b = santriUji($tmi, $intensif);
    $murni = santriUji($smk);

    jalankan(TempatkanSantri::class, admin(), ['kelas_id' => $formal->id, 'santri_ids' => [$a->id, $b->id, $murni->id]]);

    expect(Santri::query()->anggotaRombel($formal->id)->pluck('id')->sort()->values()->all())->toBe([$a->id, $b->id, $murni->id])
        ->and(AnggotaRombel::jumlah([$formal->id, $biasa->id, $intensif->id]))->toEqual([$formal->id => 3, $biasa->id => 1, $intensif->id => 1])
        // Rombel utama santri TMI tetap rombel pondok (unit asal); siswa murni hanya punya rombel formal.
        ->and($a->refresh()->kelas_id)->toBe($biasa->id)
        ->and($b->refresh()->kelas_id)->toBe($intensif->id)
        ->and($murni->refresh()->kelas_id)->toBe($formal->id)
        ->and(array_keys(AnggotaRombel::perTipe($a)))->toBe([TipeRombel::PondokTmi->value, TipeRombel::Formal->value])
        ->and(array_keys(AnggotaRombel::perTipe($murni)))->toBe([TipeRombel::Formal->value])
        ->and($formal->labelTingkat())->toBe('Kelas 10')
        ->and($biasa->labelTingkat())->toBe('Kelas IV')
        ->and($intensif->labelTingkat())->toBe('1 Int');
});

it('memindahkan rombel hanya pada jalur yang sama dan basis data menolak dua rombel aktif setipe', function () {
    ['tmi' => $tmi, 'smk' => $smk, 'biasa' => $biasa, 'formal' => $formal] = duaJalurUji();
    $formal2 = kelasUji($smk, nama: 'X TKJ 2', tingkat: 10);
    $s = santriUji($tmi, $biasa);

    jalankan(TempatkanSantri::class, admin(), ['kelas_id' => $formal->id, 'santri_ids' => [$s->id]]);
    jalankan(TempatkanSantri::class, admin(), ['kelas_id' => $formal2->id, 'santri_ids' => [$s->id]]);

    $aktif = KelasSantri::query()->where('santri_id', $s->id)->where('status', StatusKelasSantri::Aktif->value)->pluck('kelas_id')->sort()->values()->all();
    expect($aktif)->toBe([$biasa->id, $formal2->id])
        ->and(KelasSantri::query()->where('santri_id', $s->id)->where('kelas_id', $formal->id)->value('status'))->toBe(StatusKelasSantri::Pindah);

    expect(fn () => KelasSantri::query()->create([
        'kelas_id' => $formal->id, 'santri_id' => $s->id, 'tahun_ajaran_id' => $formal->tahun_ajaran_id, 'status' => StatusKelasSantri::Aktif, 'mulai' => '2026-07-13',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('jumlah santri kelas di REST API menghitung anggota rombel kedua', function () {
    ['tmi' => $tmi, 'biasa' => $biasa, 'formal' => $formal] = duaJalurUji();
    $s = santriUji($tmi, $biasa);
    jalankan(TempatkanSantri::class, admin(), ['kelas_id' => $formal->id, 'santri_ids' => [$s->id]]);

    $data = collect($this->withToken(tokenUji(admin()))->getJson('/api/v1/kelas')->assertOk()->json('data'))->pluck('jumlah_santri', 'id');
    expect($data[$formal->id])->toBe(1)->and($data[$biasa->id])->toBe(1);
});

it('menolak santri unit formal lain masuk rombel formal di luar unitnya', function () {
    ['formal' => $formal] = duaJalurUji();
    $siswaSmp = santriUji(unit('SMP', 'smp'));

    expect(fn () => jalankan(TempatkanSantri::class, admin(), ['kelas_id' => $formal->id, 'santri_ids' => [$siswaSmp->id]]))
        ->toThrow(ValidationException::class);
});

it('menolak penempatan yang membuat jadwal dua rombel santri berbenturan', function () {
    ['tmi' => $tmi, 'smk' => $smk, 'biasa' => $biasa, 'formal' => $formal] = duaJalurUji();
    $s = santriUji($tmi, $biasa, ['nama' => 'Ahmad Dua Rombel']);
    slotUji($biasa, mapelRumpun($tmi, RumpunMapel::KepesantrenanTmi, 'NHW'), '14:00', '14:40');
    slotUji($formal, mapelRumpun($smk, RumpunMapel::KejuruanFormal, 'JAR'), '14:20', '15:00');

    try {
        jalankan(TempatkanSantri::class, admin(), ['kelas_id' => $formal->id, 'santri_ids' => [$s->id]]);
        $this->fail('Benturan tidak terdeteksi.');
    } catch (ValidationException $e) {
        expect($e->errors()['santri_ids.0'][0])->toContain('Ahmad Dua Rombel')->toContain('Mapel JAR')->toContain('4 TMI A');
    }

    expect($s->refresh()->rombelAktif()->count())->toBe(1);
});
