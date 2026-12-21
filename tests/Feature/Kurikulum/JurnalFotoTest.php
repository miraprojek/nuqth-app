<?php

use App\Actions\Absensi\IsiJurnalMengajar;
use App\Actions\Absensi\VerifikasiJurnal;
use App\Actions\Kurikulum\SimpanSilabus;
use App\Agent\Actor;
use App\Enums\Ketercapaian;
use App\Enums\RumpunMapel;
use App\Enums\StatusRencanaAjar;
use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\IsiJurnal;
use App\Filament\Resources\JurnalMengajar\JurnalMengajarResource;
use App\Filament\Resources\JurnalMengajar\Pages\ListJurnalMengajar;
use App\Models\AuditLog;
use App\Models\JurnalMengajar;
use App\Models\RencanaAjar;
use App\Models\Silabus;
use App\Support\Akademik\StempelFoto;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Tahap 12B, D-142: jurnal dengan konteks terkunci, foto berstempel GPS + waktu server, dan butir silabus. */

beforeEach(function () {
    hariUji();
    Storage::fake('local');
});

function fotoKelasUji(int $w = 900, int $h = 600): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, (int) imagecolorallocate($img, 235, 235, 235));
    ob_start();
    imagejpeg($img, null, 85);

    return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
}

/** Guru yang mengajar Nahwu di 4 TMI A, dengan silabus Kelas IV & V. */
function jurnalUji(): array
{
    $d = duaJalurUji();
    $guru = ustadzUji($d['tmi'], 'Ust. Umar Syarif');
    $mapel = mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'NHW');
    $jadwal = slotUji($d['biasa'], $mapel, '07:00', '07:40', 1, $guru);

    foreach ([4, 5] as $t) {
        $id = jalankan(SimpanSilabus::class, admin(), ['mapel_id' => $mapel->id, 'tahun_ajaran' => '2026/2027', 'jalur' => 'biasa', 'tingkat' => $t,
            'butir' => [['semester' => 1, 'materi' => "كان وأخواتها {$t}"], ['semester' => 1, 'materi' => "إن وأخواتها {$t}"], ['semester' => 2, 'materi' => "الحال {$t}"]]])->data['id'];
        $d["butir{$t}"] = Silabus::query()->withoutGlobalScopes()->findOrFail($id)->butir;
    }

    return [...$d, 'guru' => $guru, 'user' => $guru->user, 'mapel' => $mapel, 'jadwal' => $jadwal];
}

it('mengunci rombel, guru, jam, dan teks stempel walau klien mengirim nilai lain', function () {
    aturGeofence();
    $d = jurnalUji();

    jalankan(IsiJurnalMengajar::class, $d['user'], [
        'jadwal_id' => $d['jadwal']->id, 'butir_ids' => [$d['butir4'][0]->id], 'ketercapaian' => 'tuntas',
        'foto' => fotoKelasUji(), 'latitude' => LAT_PONDOK, 'longitude' => LNG_PONDOK, 'akurasi' => 12.4,
        // Kiriman palsu: harus diabaikan server.
        'kelas_id' => $d['formal']->id, 'rombel_label' => 'X TKJ 1', 'pegawai_id' => ustadzUji($d['smk'], 'Ust. Palsu')->id, 'foto_waktu' => '2020-01-01 00:00:00',
    ]);
    $j = JurnalMengajar::query()->withoutGlobalScopes()->sole();

    expect($j->kelas_id)->toBe($d['biasa']->id)->and($j->rombel_label)->toBe('4 TMI A — TMI')
        ->and($j->pegawai_id)->toBe($d['guru']->id)
        ->and($j->foto_waktu?->toDateTimeString())->toBe('2026-12-14 08:00:00')
        ->and([$j->akurasi_m, $j->jarak_m, $j->tanpaGps()])->toBe([12, 0, false])
        ->and($j->ketercapaian)->toBe(Ketercapaian::Tuntas)
        ->and($j->materi)->toBe('كان وأخواتها 4') // ringkasan otomatis dari butir
        ->and($j->butir->modelKeys())->toBe([$d['butir4'][0]->id]);

    $img = imagecreatefromstring((string) Storage::disk('local')->get((string) $j->foto));
    $terang = fn (int $x, int $y): int => (imagecolorat($img, $x, $y) >> 8) & 0xFF;
    expect($j->foto)->toStartWith('jurnal-mengajar/')->and(imagesx($img))->toBe(900)
        ->and($terang(36, 566))->toBeLessThan(140) // alas stempel di sudut kiri bawah (antara garis dan huruf)
        ->and($terang(880, 20))->toBeGreaterThan(220) // sisanya utuh
        ->and(AuditLog::query()->where('subject_type', $j->getMorphClass())->where('subject_id', $j->id)->sole()->after['rombel_label'])->toBe('4 TMI A — TMI');
});

it('menyusun baris stempel dan aman tanpa GPS maupun koordinat pondok', function () {
    $waktu = CarbonImmutable::parse('2026-12-14 08:05:09');

    // Koordinat pondok belum diatur: tanpa baris jarak.
    expect(StempelFoto::baris($waktu, -7.9, 111.5, 9, 'Ust. Umar', '4 TMI A — TMI'))
        ->toBe(['Senin, 14 Desember 2026 · 08:05:09 WIB', 'GPS -7.90000, 111.50000 (±9 m)', 'Ust. Umar', '4 TMI A — TMI'])
        ->and(StempelFoto::jarak(-7.9, 111.5))->toBeNull()
        ->and(StempelFoto::baris($waktu, null, null, null, 'Ust. Umar', 'X'))->toContain('GPS tidak tersedia');

    aturGeofence();
    expect(StempelFoto::baris($waktu, LAT_PONDOK + 0.05, LNG_PONDOK, null, 'A', 'B')[2])->toBe('5,6 km dari Kompleks pondok')
        ->and(StempelFoto::baris($waktu, LAT_PONDOK, LNG_PONDOK, null, 'A', 'B')[2])->toBe('Di area Kompleks pondok')
        ->and(StempelFoto::terapkan('bukan gambar', ['A']))->toBeNull()
        // Foto sangat kecil dengan nama panjang tetap berhasil.
        ->and(StempelFoto::terapkan((string) base64_decode(explode(',', fotoKelasUji(120, 90))[1]), [str_repeat('Nama panjang ', 12)]))->not->toBeNull();

    // GPS ditolak: jurnal tetap tersimpan dan ditandai.
    $d = jurnalUji();
    jalankan(IsiJurnalMengajar::class, $d['user'], ['jadwal_id' => $d['jadwal']->id, 'materi' => 'Materi', 'foto' => fotoKelasUji()]);
    $j = JurnalMengajar::query()->withoutGlobalScopes()->sole();
    expect($j->tanpaGps())->toBeTrue()->and($j->jarak_m)->toBeNull();
});

it('uji coba tidak menulis berkas; foto baru menggantikan yang lama; simpan tanpa foto tidak menghapusnya', function () {
    $d = jurnalUji();
    $dasar = ['jadwal_id' => $d['jadwal']->id, 'materi' => 'Materi'];

    jalankan(IsiJurnalMengajar::class, $d['user'], [...$dasar, 'foto' => fotoKelasUji()], dryRun: true);
    expect(Storage::disk('local')->allFiles())->toBe([])->and(JurnalMengajar::query()->withoutGlobalScopes()->count())->toBe(0);

    jalankan(IsiJurnalMengajar::class, $d['user'], [...$dasar, 'butir_ids' => [$d['butir4'][1]->id], 'ketercapaian' => 'sebagian', 'foto' => fotoKelasUji()]);
    $lama = JurnalMengajar::query()->withoutGlobalScopes()->sole()->foto;

    // Jalur lama (layar absen, API, MCP) hanya mengirim materi: butir & foto dipertahankan.
    jalankan(IsiJurnalMengajar::class, $d['user'], [...$dasar, 'materi' => 'Materi lanjutan']);
    $j = JurnalMengajar::query()->withoutGlobalScopes()->sole();
    expect([$j->foto, $j->ketercapaian, $j->butir->count()])->toBe([$lama, Ketercapaian::Sebagian, 1]);

    jalankan(IsiJurnalMengajar::class, $d['user'], [...$dasar, 'foto' => fotoKelasUji()]);
    expect(Storage::disk('local')->allFiles())->toBe([$j->fresh()->foto])->not->toBe([$lama]);

    expect(fn () => jalankan(IsiJurnalMengajar::class, $d['user'], [...$dasar, 'foto' => 'data:image/jpeg;base64,'.base64_encode('bukan gambar')]))->toThrow(ValidationException::class);
});

it('hanya menerima butir silabus rombel & semester ini dan rencana ajar yang sudah disetujui', function () {
    $d = jurnalUji();
    $dasar = ['jadwal_id' => $d['jadwal']->id, 'materi' => 'Materi', 'ketercapaian' => 'tuntas'];
    $r = RencanaAjar::query()->create(['mapel_kelas_id' => $d['jadwal']->mapel_kelas_id, 'kelas_id' => $d['biasa']->id, 'pegawai_id' => $d['guru']->id, 'jenis' => 'idad', 'semester' => 1,
        'judul' => 'كان', 'jumlah_pertemuan' => 1, 'isi' => [], 'status' => 'draf']);
    $r->butir()->attach($d['butir4'][0]->id);

    expect(fn () => jalankan(IsiJurnalMengajar::class, $d['user'], [...$dasar, 'butir_ids' => [$d['butir5'][0]->id]]))->toThrow(ValidationException::class, 'bukan materi 4 TMI A')
        ->and(fn () => jalankan(IsiJurnalMengajar::class, $d['user'], [...$dasar, 'butir_ids' => [$d['butir4'][2]->id]]))->toThrow(ValidationException::class, 'semester Ganjil')
        ->and(fn () => jalankan(IsiJurnalMengajar::class, $d['user'], [...$dasar, 'ketercapaian' => null, 'butir_ids' => [$d['butir4'][0]->id]]))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(IsiJurnalMengajar::class, $d['user'], [...$dasar, 'rencana_ajar_id' => $r->id]))->toThrow(ValidationException::class, 'sudah disetujui')
        ->and(fn () => jalankan(IsiJurnalMengajar::class, ustadzUji($d['tmi'], 'Lain')->user, $dasar))->toThrow(AuthorizationException::class);

    $r->update(['status' => StatusRencanaAjar::Disetujui]);
    masukSebagai($d['user']);
    Livewire::withQueryParams(['jadwal' => $d['jadwal']->id])->test(IsiJurnal::class)
        ->assertSee('4 TMI A — TMI')->assertSee('Ust. Umar Syarif')->assertSeeHtml('dir="rtl" lang="ar"')
        ->set('rencana', $r->id)->assertSet('butir', [(string) $d['butir4'][0]->id])->assertSet('materi', 'كان')
        ->set('ketercapaian', 'tuntas')
        ->call('simpan', fotoKelasUji(), LAT_PONDOK, LNG_PONDOK, 8.0)->assertDispatched('nq-jurnal-tersimpan');

    $j = JurnalMengajar::query()->withoutGlobalScopes()->sole();
    expect($j->rencana_ajar_id)->toBe($r->id)->and($j->foto)->not->toBeNull();

    jalankan(VerifikasiJurnal::class, Actor::system(), ['jurnal_ids' => [$j->id]]);
    expect(fn () => jalankan(IsiJurnalMengajar::class, $d['user'], [...$dasar, 'foto' => fotoKelasUji()]))->toThrow(ValidationException::class, 'sudah diverifikasi');
});

it('foto hanya terbuka lewat tautan bertanda tangan untuk yang berhak', function () {
    $d = jurnalUji();
    jalankan(IsiJurnalMengajar::class, $d['user'], ['jadwal_id' => $d['jadwal']->id, 'materi' => 'Materi', 'foto' => fotoKelasUji()]);
    $j = JurnalMengajar::query()->withoutGlobalScopes()->sole();
    $url = (string) JurnalMengajarResource::urlFoto($j);

    masukSebagai($d['user']);
    $this->get($url)->assertOk();
    $this->get(route('filament.admin.akademik.jurnal-foto', $j->id))->assertForbidden();
    Livewire::test(AbsenSaya::class)->assertSee('Buka jurnal');

    $lain = ustadzUji($d['tmi'], 'Lain');
    masukSebagai($lain->user);
    $this->get($url)->assertNotFound();
    Livewire::withQueryParams(['jadwal' => $d['jadwal']->id])->test(IsiJurnal::class)->assertForbidden();

    masukSebagai(admin());
    Livewire::test(ListJurnalMengajar::class)->assertSee('4 TMI A — TMI')->assertSee('GPS tidak tersedia')
        ->mountTableAction('rincian', $j)->assertSee('Rombel');
});
