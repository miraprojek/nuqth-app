<?php

use App\Actions\Ujian\AturUjianTulis;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\HapusJadwalTulis;
use App\Actions\Ujian\SimpanJadwalTulis;
use App\Actions\Ujian\SusunJadwalOtomatis;
use App\Actions\Ujian\UbahStatusEvent;
use App\Agent\Actor;
use App\Enums\RumpunMapel;
use App\Enums\StatusEvent;
use App\Models\KelasSantri;
use App\Models\MapelKelas;
use App\Models\UjianTulisJadwal;
use App\Queries\Ujian\KesiapanEvent;
use App\Queries\Ujian\RadarUjian;
use Illuminate\Validation\ValidationException;

/* Tahap 12C-2 (3/11): jadwal ujian tulis, susun otomatis, Conflict Radar, dan penjaga tahap. */

it('menyusun jadwal otomatis: pratinjau tanpa menyimpan, mapel berat di hari berbeda dan sesi pagi, jadwal terkunci tetap', function () {
    hariUji();
    $j = duaJalurUji();
    santriUji($j['tmi'], $j['biasa']);
    $event = eventTulisUji($j);
    $fqh = mapelTulisUji($j, 'FQH', 'berat');
    $nhw = mapelTulisUji($j, 'NHW', 'berat');
    mapelTulisUji($j, 'AQD', 'ringan');
    mapelTulisUji($j, 'OLR', 'sedang', ['non_tulis' => true]);

    $pratinjau = jalankan(SusunJadwalOtomatis::class, Actor::system(), ['ujian_event_id' => $event->id], dryRun: true);
    expect($pratinjau->data['ditempatkan'])->toBe(3)
        ->and(UjianTulisJadwal::query()->where('ujian_event_id', $event->id)->count())->toBe(0);

    jalankan(SimpanJadwalTulis::class, Actor::system(), ['ujian_event_id' => $event->id, 'mapel_id' => $fqh->id, 'tingkat' => 4, 'tanggal' => '2026-12-17', 'sesi_ke' => 2, 'dikunci' => true]);
    jalankan(SusunJadwalOtomatis::class, Actor::system(), ['ujian_event_id' => $event->id]);

    $jadwal = UjianTulisJadwal::query()->where('ujian_event_id', $event->id)->get()->keyBy('mapel_id');
    expect($jadwal)->toHaveCount(3)
        ->and($jadwal[$fqh->id]->only(['sesi_ke', 'dikunci']))->toBe(['sesi_ke' => 2, 'dikunci' => true])
        ->and($jadwal[$fqh->id]->tanggal->toDateString())->toBe('2026-12-17')
        ->and($jadwal[$nhw->id]->sesi_ke)->toBe(1)
        ->and($jadwal[$nhw->id]->tanggal->toDateString())->not->toBe('2026-12-17')
        ->and($jadwal[$nhw->id]->kelas()->pluck('kelas_id')->all())->toBe([$j['biasa']->id])
        ->and(RadarUjian::untuk($event))->toBe([])
        ->and(KesiapanEvent::untuk($event)['butir'][2])->toMatchArray(['kunci' => 'jadwal', 'rasio' => 1]);
});

it('mendeteksi bentrok peserta lintas rombel pondok dan formal, lalu susun otomatis menghindarinya', function () {
    hariUji();
    $j = duaJalurUji();
    $santri = santriUji($j['tmi'], $j['biasa']);
    KelasSantri::query()->create(['kelas_id' => $j['formal']->id, 'santri_id' => $santri->id, 'tahun_ajaran_id' => $j['formal']->tahun_ajaran_id, 'status' => 'aktif', 'mulai' => '2026-07-13']);

    $pondok = eventTulisUji($j);
    $fqh = mapelTulisUji($j, 'FQH', 'berat');
    $formal = eventTulisUji($j, ['unit_id' => $j['smk']->id, 'tahun_ajaran_id' => $j['formal']->tahun_ajaran_id, 'jalur' => 'formal', 'nama' => 'PAS SMK', 'kelas_ids' => [$j['formal']->id]]);
    $kjr = mapelRumpun($j['smk'], RumpunMapel::KejuruanFormal, 'KJR');
    MapelKelas::query()->create(['kelas_id' => $j['formal']->id, 'mapel_id' => $kjr->id, 'jam_per_minggu' => 2]);
    jalankan(SimpanJadwalTulis::class, Actor::system(), ['ujian_event_id' => $formal->id, 'mapel_id' => $kjr->id, 'tingkat' => 10, 'tanggal' => '2026-12-14', 'sesi_ke' => 1]);

    jalankan(SimpanJadwalTulis::class, Actor::system(), ['ujian_event_id' => $pondok->id, 'mapel_id' => $fqh->id, 'tingkat' => 4, 'tanggal' => '2026-12-14', 'sesi_ke' => 1]);
    $radar = RadarUjian::untuk($pondok);
    expect(array_column($radar, 'kode'))->toBe(['SISWA_DOBEL'])
        ->and($radar[0]['tingkat'])->toBe('merah')
        ->and($radar[0]['pesan'])->toContain('PAS SMK');

    jalankan(DaftarkanPesertaEvent::class, Actor::system(), ['ujian_event_id' => $pondok->id]);
    $pondok->update(['status' => StatusEvent::Persiapan]);
    expect(fn () => jalankan(UbahStatusEvent::class, Actor::system(), ['ujian_event_id' => $pondok->id, 'status' => 'berlangsung']))
        ->toThrow(ValidationException::class, 'bentrok merah');

    jalankan(SusunJadwalOtomatis::class, Actor::system(), ['ujian_event_id' => $pondok->id]);
    $baru = UjianTulisJadwal::query()->where('ujian_event_id', $pondok->id)->sole();
    expect($baru->tanggal->toDateString().'|'.$baru->sesi_ke)->not->toBe('2026-12-14|1')
        ->and(RadarUjian::untuk($pondok))->toBe([])
        ->and(jalankan(UbahStatusEvent::class, Actor::system(), ['ujian_event_id' => $pondok->id, 'status' => 'berlangsung'])->isOk())->toBeTrue();
});

it('menolak jadwal mapel tidak diujikan tulis, di luar rentang, atau rombel lain, dan menghapus lunak', function () {
    hariUji();
    $j = duaJalurUji();
    santriUji($j['tmi'], $j['biasa']);
    $event = eventTulisUji($j);
    $olr = mapelTulisUji($j, 'OLR', 'sedang', ['non_tulis' => true]);
    $fqh = mapelTulisUji($j, 'FQH', 'sedang');
    $kjr = mapelRumpun($j['smk'], RumpunMapel::KejuruanFormal, 'KJR');

    foreach ([[$olr->id, '2026-12-15'], [$kjr->id, '2026-12-15'], [$fqh->id, '2026-12-30']] as [$mapel, $tanggal]) {
        expect(fn () => jalankan(SimpanJadwalTulis::class, Actor::system(), ['ujian_event_id' => $event->id, 'mapel_id' => $mapel, 'tingkat' => 4, 'tanggal' => $tanggal, 'sesi_ke' => 1]))
            ->toThrow(ValidationException::class);
    }

    $id = jalankan(SimpanJadwalTulis::class, Actor::system(), ['ujian_event_id' => $event->id, 'mapel_id' => $fqh->id, 'tingkat' => 4, 'tanggal' => '2026-12-15', 'sesi_ke' => 2])->data['id'];
    expect(UjianTulisJadwal::query()->find($id)->mulai->format('H:i'))->toBe('09:30');

    jalankan(AturUjianTulis::class, Actor::system(), ['ujian_event_id' => $event->id, 'slot' => [['mulai' => '08:00', 'selesai' => '10:00']], 'maks_sesi_hari' => 1,
        'pengawas_per_ruang' => 2, 'cadangan_per_sesi' => 1, 'mapel_nonaktif' => [$fqh->id], 'pola_kursi' => 'acak']);
    expect(array_column(RadarUjian::untuk($event->refresh()), 'kode'))->toBe(['MAPEL_NON_TULIS']);

    jalankan(HapusJadwalTulis::class, Actor::system(), ['ujian_tulis_jadwal_id' => $id]);
    expect(UjianTulisJadwal::query()->find($id))->toBeNull()
        ->and(UjianTulisJadwal::withTrashed()->find($id))->not->toBeNull();
});

it('menahan event tulis tanpa jadwal masuk berlangsung dan koreksi tanpa nilai terkunci masuk selesai', function () {
    hariUji();
    $j = duaJalurUji();
    santriUji($j['tmi'], $j['biasa']);
    $event = eventTulisUji($j);
    jalankan(DaftarkanPesertaEvent::class, Actor::system(), ['ujian_event_id' => $event->id]);
    $event->update(['status' => StatusEvent::Persiapan]);

    expect(fn () => jalankan(UbahStatusEvent::class, Actor::system(), ['ujian_event_id' => $event->id, 'status' => 'berlangsung']))
        ->toThrow(ValidationException::class, 'Susun jadwal');

    $fqh = mapelTulisUji($j, 'FQH', 'sedang');
    jalankan(SimpanJadwalTulis::class, Actor::system(), ['ujian_event_id' => $event->id, 'mapel_id' => $fqh->id, 'tingkat' => 4, 'tanggal' => '2026-12-15', 'sesi_ke' => 1]);
    $event->update(['status' => StatusEvent::Koreksi]);

    expect(fn () => jalankan(UbahStatusEvent::class, Actor::system(), ['ujian_event_id' => $event->id, 'status' => 'selesai']))
        ->toThrow(ValidationException::class, 'belum dikunci');

    UjianTulisJadwal::query()->where('ujian_event_id', $event->id)->update(['nilai_dikunci_pada' => now()]);
    expect(jalankan(UbahStatusEvent::class, Actor::system(), ['ujian_event_id' => $event->id, 'status' => 'selesai'])->isOk())->toBeTrue();
});
