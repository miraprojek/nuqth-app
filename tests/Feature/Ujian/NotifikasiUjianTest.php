<?php

use App\Actions\Ujian\AturNaskah;
use App\Actions\Ujian\IngatkanTenggatNaskah;
use App\Actions\Ujian\KirimPenugasanUjian;
use App\Actions\Ujian\SimpanKepanitiaan;
use App\Actions\Ujian\UbahStatusEvent;
use App\Agent\Actor;
use App\Models\NotifikasiOutbox;
use Database\Seeders\NotifikasiBawaanSeeder;
use Illuminate\Auth\Access\AuthorizationException;

/** Notifikasi outbox ujian (Tahap 12C-2, D-163): penugasan per orang dan pengingat tenggat naskah. */
beforeEach(fn () => $this->seed(NotifikasiBawaanSeeder::class));

it('mengirim satu pemberitahuan tugas per orang dan tidak mengulang bila tugas tidak berubah', function () {
    $s = lisanJalanUji();
    $e = $s['event']->id;

    expect(fn () => jalankan(KirimPenugasanUjian::class, pengguna('ustadz', [$s['j']['tmi']->id]), ['ujian_event_id' => $e]))->toThrow(AuthorizationException::class);

    $hasil = jalankan(KirimPenugasanUjian::class, Actor::system(), ['ujian_event_id' => $e]);
    $ketua = NotifikasiOutbox::query()->where('jenis', 'tugas_ujian')->where('tujuan_user_id', $s['ketua']->id)->where('kanal', 'inapp')->sole();
    expect($hasil->data['antre'])->toBeGreaterThan(0)
        ->and($ketua->isi)->toContain('Ketua majelis penguji pos A-01')->toContain('Syafahi Ganjil')
        ->and(NotifikasiOutbox::query()->where('jenis', 'tugas_ujian')->where('tujuan_user_id', $s['senior']->id)->exists())->toBeTrue();

    expect(jalankan(KirimPenugasanUjian::class, Actor::system(), ['ujian_event_id' => $e])->data['antre'])->toBe(0);

    $panitia = ustadzUji($s['j']['tmi'], 'Ustadz Panitia');
    jalankan(SimpanKepanitiaan::class, Actor::system(), ['ujian_event_id' => $e, 'panitia' => [['pegawai_id' => $panitia->id, 'jabatan' => 'Ketua']]]);
    jalankan(KirimPenugasanUjian::class, Actor::system(), ['ujian_event_id' => $e]);
    expect(NotifikasiOutbox::query()->where('tujuan_user_id', $panitia->user_id)->where('kanal', 'inapp')->value('isi'))->toContain('Panitia (Ketua)')
        ->and(NotifikasiOutbox::query()->where('jenis', 'tugas_ujian')->where('tujuan_user_id', $s['ketua']->id)->where('kanal', 'inapp')->count())->toBe(1);
});

it('mengingatkan penyusun naskah menjelang dan sesudah tenggat, sekali sehari', function () {
    $s = eventSiapUji();
    jalankan(AturNaskah::class, Actor::system(), ['ujian_tulis_jadwal_id' => $s['jadwal']->id, 'pembuat_id' => $s['pengampu']->id, 'tenggat' => '2026-12-15']);
    $ingat = fn (string $t) => jalankan(IngatkanTenggatNaskah::class, Actor::system(), ['tanggal' => $t])->data['antre'];

    expect($ingat('2026-12-14'))->toBe(0); // event masih draf
    jalankan(UbahStatusEvent::class, Actor::system(), ['ujian_event_id' => $s['event']->id, 'status' => 'persiapan']);

    expect($ingat('2026-12-13'))->toBe(0) // H-2: tidak diingatkan
        ->and($ingat('2026-12-14'))->toBeGreaterThan(0)
        ->and($ingat('2026-12-14'))->toBe(0)
        ->and($ingat('2026-12-17'))->toBeGreaterThan(0)
        ->and(NotifikasiOutbox::query()->where('tujuan_user_id', $s['pengampu']->user_id)->where('kanal', 'inapp')->latest('id')->value('isi'))->toContain('lewat tenggat 2 hari');
});
