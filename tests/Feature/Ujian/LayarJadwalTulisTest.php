<?php

use App\Filament\Resources\UjianEvent\Pages\JadwalTulisEvent;
use App\Filament\Resources\UjianEvent\Pages\KelolaUjianEvent;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Models\UjianEvent;
use App\Models\UjianTulisJadwal;
use Livewire\Livewire;

/* Tahap 12C-2 (3/11): layar jadwal ujian tulis dan ringkasan kesiapan. */

it('panitia menyusun jadwal dari layar lewat pratinjau, dan ringkasan menampilkan kesiapan', function () {
    hariUji();
    $j = duaJalurUji();
    santriUji($j['tmi'], $j['biasa']);
    $event = eventTulisUji($j);
    mapelTulisUji($j, 'FQH', 'berat');
    mapelTulisUji($j, 'AQD', 'ringan');
    masukSebagai(pengguna('admin_unit', [$j['tmi']]));

    $this->get(UjianEventResource::getUrl('jadwal-tulis', ['record' => $event]))->assertOk()->assertSee('Jadwal tulis');

    $hal = Livewire::test(JadwalTulisEvent::class, ['record' => $event->id])->assertOk()->assertSee('Belum terjadwal')->assertSee('Mapel FQH');
    $hal->callAction('susun', ['ulang' => true])->assertHasNoActionErrors()->assertSee('Pratinjau susun otomatis');
    expect(UjianTulisJadwal::query()->count())->toBe(0);

    $hal->call('terapkan')->assertSee('Bersih')->assertDontSee('Pratinjau susun otomatis');
    $fqh = UjianTulisJadwal::query()->whereHas('mapel', fn ($q) => $q->where('kode', 'FQH'))->sole();
    $hal->call('pindahkan', $fqh->id, '2026-12-18', 2);
    expect($fqh->refresh()->tanggal->toDateString().'|'.$fqh->sesi_ke)->toBe('2026-12-18|2');

    Livewire::test(KelolaUjianEvent::class, ['record' => $event->id])->assertOk()->assertSee('Kesiapan')->assertSee('Jadwal tulis lengkap');
});

it('layar jadwal tulis tidak tersedia untuk event CBT dan hanya-baca bagi mudir', function () {
    hariUji();
    $j = duaJalurUji();
    $cbt = UjianEvent::query()->create(['unit_id' => $j['tmi']->id, 'tahun_ajaran_id' => $j['biasa']->tahun_ajaran_id, 'semester' => 1, 'jenis_ujian' => 'PAS', 'nama' => 'X',
        'moda_utama' => 'cbt', 'jalur' => 'pondok_tmi', 'pola_no_peserta' => '{URUT}', 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-15', 'status' => 'draft']);
    $tulis = eventTulisUji($j);

    masukSebagai(pengguna('admin_unit', [$j['tmi']]));
    $this->get(UjianEventResource::getUrl('jadwal-tulis', ['record' => $cbt]))->assertForbidden();

    masukSebagai(pengguna('mudir'));
    Livewire::test(JadwalTulisEvent::class, ['record' => $tulis->id])->assertOk()->assertActionHidden('susun')->assertActionHidden('atur')->assertActionHidden('tambah');
});
