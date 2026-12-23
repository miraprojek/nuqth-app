<?php

use App\Actions\Tahfidz\BatalkanSetoran;
use App\Actions\Tahfidz\CatatSetoranHafalan;
use App\Actions\Tahfidz\HapusAudioSetoran;
use App\Actions\Tahfidz\SimpanAudioSetoran;
use App\Agent\Risk;
use App\Filament\Pages\Pembinaan\ProgresTahfidz;
use App\Filament\Pages\Pembinaan\SetoranHafalan as HalamanSetoran;
use App\Models\AsramaGedung;
use App\Models\AuditLog;
use App\Models\Halaqah;
use App\Models\HalaqahAnggota;
use App\Models\Kamar;
use App\Models\KamarPenghuni;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\SetoranAudio;
use App\Models\SetoranHafalan;
use App\Models\User;
use App\Support\Settings;
use App\Support\Tahfidz\BerkasAudio;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    hariUji();
    Storage::fake('local');
});

/** @return array{santri: Santri, ustadz: Pegawai, setoran: SetoranHafalan} */
function setoranUji(string $kode = 'TMI'): array
{
    $unit = unit($kode);
    $santri = santriUji($unit, kelasUji($unit, nama: '1A', tingkat: 1));
    $ustadz = ustadzUji($unit);
    $h = Halaqah::query()->create(['unit_id' => $unit->id, 'nama' => "Halaqah {$kode}", 'jenis' => 'tahfidz', 'pembimbing_id' => $ustadz->id, 'is_aktif' => true]);
    HalaqahAnggota::query()->create(['halaqah_id' => $h->id, 'santri_id' => $santri->id, 'jenis' => 'tahfidz', 'mulai' => '2026-07-01']);
    $id = jalankan(CatatSetoranHafalan::class, $ustadz->user, ['tanggal' => '2026-12-14', 'jenis' => 'ziyadah', 'halaqah_id' => $h->id, 'entri' => [
        ['santri_id' => $santri->id, 'surah_awal' => 67, 'ayat_awal' => 1, 'surah_akhir' => 67, 'ayat_akhir' => 5, 'nilai_kelancaran' => 85, 'nilai_tajwid' => 80, 'catatan' => 'Perhatikan mad.'],
    ]])->data['ids'][0];

    return ['santri' => $santri, 'ustadz' => $ustadz, 'setoran' => SetoranHafalan::query()->withoutGlobalScopes()->findOrFail($id)];
}

function wavUji(int $detik = 2): string
{
    $n = 8000 * $detik;

    return 'RIFF'.pack('V', 36 + $n).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8).'data'.pack('V', $n).str_repeat("\x80", $n);
}

/** Matroska seminimal rekaman MediaRecorder: kepala EBML berdoctype webm, lalu CodecID trek. */
function webmUji(string ...$codec): string
{
    $trek = implode('', array_map(fn (string $c): string => "\x86".chr(0x80 | strlen($c)).$c, $codec));

    return "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02\x18\x53\x80\x67\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF".$trek.str_repeat("\0", 400);
}

function mp4Uji(string $merek, string ...$jenis): string
{
    $kotak = fn (string $nama, string $isi): string => pack('N', 8 + strlen($isi)).$nama.$isi;
    $trek = implode('', array_map(fn (string $j): string => $kotak('trak', $kotak('mdia', $kotak('hdlr', str_repeat("\0", 8).$j.str_repeat("\0", 13)))), $jenis));

    return $kotak('ftyp', $merek."\0\0\2\0".$merek.'iso2mp41').$kotak('moov', $trek).$kotak('mdat', str_repeat("\1", 200));
}

function taruhAudio(string $isi): string
{
    $path = BerkasAudio::FOLDER.'/'.bin2hex(random_bytes(8));
    Storage::disk('local')->put($path, $isi);

    return $path;
}

function rekam(SetoranHafalan $s, User $oleh, ?string $isi = null, ?int $durasi = null)
{
    return jalankan(SimpanAudioSetoran::class, $oleh, ['setoran_id' => $s->id, 'path' => taruhAudio($isi ?? wavUji()), 'durasi_detik' => $durasi]);
}

function musyrifKamar(Santri $santri): User
{
    $pegawai = ustadzUji($santri->unit, 'Musyrif Uji');
    $pegawai->user->syncRoles(['musyrif']);
    $gedung = AsramaGedung::query()->create(['nama' => 'Gedung Uji', 'jk' => 'L', 'unit_id' => $santri->unit_id]);
    $kamar = Kamar::query()->create(['asrama_gedung_id' => $gedung->id, 'nama' => 'A1', 'kapasitas' => 10, 'musyrif_id' => $pegawai->id]);
    KamarPenghuni::query()->create(['kamar_id' => $kamar->id, 'santri_id' => $santri->id, 'mulai' => '2026-07-01']);

    return $pegawai->user->fresh();
}

it('ustadz pengampu dan musyrif kamar menyimpan rekaman; durasi WAV dihitung server', function () {
    $u = setoranUji();
    $musyrif = musyrifKamar($u['santri']);

    rekam($u['setoran'], $u['ustadz']->user, wavUji(3), 999);
    $a = $u['setoran']->audio()->sole();
    expect($a->durasi_detik)->toBe(3)->and($a->mime)->toBe('audio/wav')->and($a->sha256)->toBe(hash('sha256', wavUji(3)))->and($a->direkam_oleh)->toBe($u['ustadz']->user->id);

    $hasil = rekam($u['setoran'], $musyrif);
    expect($hasil->data['diganti'])->toBeTrue()
        ->and(SetoranAudio::query()->withoutGlobalScopes()->whereNull('deleted_at')->count())->toBe(1)
        ->and($a->fresh()?->trashed())->toBeTrue()->and($a->fresh()->alasan_hapus)->toBe('Diganti rekaman baru');
    Storage::disk('local')->assertExists($a->path);
    expect(AuditLog::query()->where('action', 'tahfidz.simpan_audio_setoran')->count())->toBe(2);
});

it('menolak santri, wali, ustadz lain, musyrif kamar lain, unit lain, dan AI agent', function () {
    $u = setoranUji();
    $lain = setoranUji('SMP');
    $santri = pengguna('santri', [$u['santri']->unit_id]);
    Permission::findOrCreate('tahfidz.rekam');
    // Izin yang salah diberikan ke akun portal tetap tidak cukup.
    $santri->givePermissionTo('tahfidz.rekam');
    $wali = pengguna('wali_santri');
    $wali->givePermissionTo('tahfidz.rekam');

    foreach ([$santri, $wali, $lain['ustadz']->user, ustadzUji($u['santri']->unit, 'Ustadz Lain')->user, musyrifKamar($lain['santri'])] as $orang) {
        expect(fn () => rekam($u['setoran'], $orang->fresh()))->toThrow(AuthorizationException::class);
    }

    expect(fn () => jalankan(SimpanAudioSetoran::class, agentActor(Risk::R3), ['setoran_id' => $u['setoran']->id, 'path' => taruhAudio(wavUji())]))->toThrow(AuthorizationException::class)
        ->and(SetoranAudio::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('menerima WebM dan MP4 yang hanya berisi audio, seperti hasil perekam browser', function (string $isi, string $mime) {
    $u = setoranUji();
    rekam($u['setoran'], $u['ustadz']->user, $isi, 42);

    expect($u['setoran']->audio()->sole())->mime->toBe($mime)->durasi_detik->toBe(42);
})->with([
    'webm opus' => [fn () => webmUji('A_OPUS'), 'audio/webm'],
    'mp4 isom' => [fn () => mp4Uji('isom', 'soun'), 'audio/mp4'],
    'mp4 terfragmen' => [fn () => mp4Uji('iso5', 'soun'), 'audio/mp4'],
    'm4a' => [fn () => mp4Uji('M4A ', 'soun'), 'audio/mp4'],
]);

it('menolak berkas palsu, berisi video, terlalu besar, dan terlalu panjang', function () {
    $u = setoranUji();
    $oleh = $u['ustadz']->user;

    foreach ([webmUji('V_VP9', 'A_OPUS'), webmUji('V_VP8'), mp4Uji('isom', 'vide', 'soun'), '<?php echo 1;', "\x89PNG\r\n\x1a\n".str_repeat('x', 50)] as $isi) {
        expect(fn () => rekam($u['setoran'], $oleh, $isi, 10))->toThrow(ValidationException::class);
    }

    expect(fn () => rekam($u['setoran'], $oleh, webmUji('A_OPUS'), 311))->toThrow(ValidationException::class, 'Durasi');
    app(Settings::class)->set('tahfidz.audio_maks_mb', 1);
    expect(fn () => rekam($u['setoran'], $oleh, wavUji(140)))->toThrow(ValidationException::class, 'Ukuran')
        ->and(fn () => jalankan(SimpanAudioSetoran::class, $oleh, ['setoran_id' => $u['setoran']->id, 'path' => 'santri/foto.jpg']))->toThrow(ValidationException::class)
        ->and(SetoranAudio::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('batas perekam mengikuti nilai terkecil antara durasi dan ukuran', function () {
    app(Settings::class)->set('tahfidz.audio_maks_menit', 30);
    app(Settings::class)->set('tahfidz.audio_maks_mb', 1);
    $b = BerkasAudio::batas();

    expect($b['byte'])->toBe(1048576)->and($b['detik'])->toBe(1800)->and($b['rekam'])->toBe(167)
        ->and($b['rekam'] * BerkasAudio::BITRATE / 8)->toBeLessThan($b['byte']);
});

it('menghapus rekaman R2 dengan alasan dan audit', function () {
    $u = setoranUji();
    $id = rekam($u['setoran'], $u['ustadz']->user)->data['id'];

    expect(fn () => jalankan(HapusAudioSetoran::class, $u['ustadz']->user, ['audio_id' => $id]))->toThrow(ValidationException::class);
    jalankan(HapusAudioSetoran::class, $u['ustadz']->user, ['audio_id' => $id, 'alasan' => 'Suara tidak jelas']);
    expect($u['setoran']->audio()->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'tahfidz.hapus_audio_setoran')->sole()->after)->toMatchArray(['alasan' => 'Suara tidak jelas']);
});

it('memutar dengan Range 206 tanpa cache, hanya untuk wali dan santri pemiliknya', function () {
    $u = setoranUji();
    rekam($u['setoran'], $u['ustadz']->user);
    $url = "/portal/hafalan/{$u['setoran']->id}/audio";
    $wali = User::query()->findOrFail(waliUji($u['santri'])->userId);

    $r = $this->actingAs($wali)->get($url, ['Range' => 'bytes=0-99'])->assertStatus(206)
        ->assertHeader('Accept-Ranges', 'bytes')->assertHeader('Content-Length', '100')->assertHeader('Content-Type', 'audio/wav')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($r->headers->get('Content-Range'))->toStartWith('bytes 0-99/')
        ->and($r->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')->not->toContain('public');
    $this->get($url)->assertOk();
    $this->get('/portal/hafalan')->assertOk()->assertSee($url, false)->assertSee('controlsList="nodownload', false)->assertSee('Perhatikan mad.')->assertDontSee('nqPerekam');
    // Portal tidak punya jalur tulis.
    $this->post($url)->assertStatus(405);

    $lain = setoranUji('SMP');
    $this->actingAs(User::query()->findOrFail(waliUji($lain['santri'])->userId))->get($url)->assertForbidden();
});

it('memutar di panel menurut cakupan, dan setoran batal tidak bisa diputar', function () {
    $u = setoranUji();
    rekam($u['setoran'], $u['ustadz']->user);
    $url = "/admin/pembinaan/setoran/{$u['setoran']->id}/audio";

    masukSebagai($u['ustadz']->user);
    $this->get($url)->assertOk();
    masukSebagai(setoranUji('SMP')['ustadz']->user);
    $this->get($url)->assertForbidden();

    jalankan(BatalkanSetoran::class, $u['ustadz']->user, ['id' => $u['setoran']->id, 'alasan' => 'Salah santri']);
    masukSebagai($u['ustadz']->user);
    $this->get($url)->assertNotFound();
});

it('formulir setoran menyimpan rekaman bersama barisnya; audio rusak tidak membatalkan setoran', function () {
    $u = setoranUji();
    masukSebagai($u['ustadz']->user);
    $sid = $u['santri']->id;
    $isi = fn ($c, string $audio) => $c->set("isian.{$sid}", ['surah_awal' => 67, 'ayat_awal' => 6, 'surah_akhir' => 67, 'ayat_akhir' => 9, 'nilai_kelancaran' => 80, 'nilai_tajwid' => 80])
        ->set("audio.{$sid}", UploadedFile::fake()->createWithContent('setoran.wav', $audio))->call('simpan');

    $c = Livewire::test(HalamanSetoran::class, ['halaqahId' => $u['setoran']->halaqah_id])->assertSee('nqPerekam', false);
    $isi($c, wavUji());
    expect(SetoranAudio::query()->withoutGlobalScopes()->count())->toBe(1)->and($c->get('audio'))->toBe([]);

    $isi($c, 'bukan audio')->assertNotified('Setoran tersimpan, tetapi 1 rekaman gagal');
    expect(SetoranHafalan::query()->withoutGlobalScopes()->count())->toBe(3)->and(SetoranAudio::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(Storage::disk('local')->files(BerkasAudio::FOLDER))->toHaveCount(1);

    // Rekaman tanpa ayat akhir tidak hilang diam-diam.
    $c->set("isian.{$sid}.ayat_akhir", null)->set("audio.{$sid}", UploadedFile::fake()->createWithContent('a.wav', wavUji()))->call('simpan')->assertSee('ayat akhir belum diisi');
    expect(SetoranHafalan::query()->withoutGlobalScopes()->count())->toBe(3);
});

it('musyrif menambah rekaman dari Progres Tahfidz tanpa hak mencatat setoran', function () {
    $u = setoranUji();
    masukSebagai(musyrifKamar($u['santri']));

    expect(HalamanSetoran::canAccess())->toBeFalse();
    Livewire::test(ProgresTahfidz::class, ['santriId' => $u['santri']->id])->assertSee('Tambah rekaman')->call('bukaPerekam', $u['setoran']->id)
        ->set('audioBaru', UploadedFile::fake()->createWithContent('a.wav', wavUji()))->call('simpanRekaman')->assertSee('Ganti rekaman');
    expect($u['setoran']->audio()->exists())->toBeTrue();
});
