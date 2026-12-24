<?php

use App\Actions\Surat\CatatSuratMasuk;
use App\Actions\Surat\DisposisikanSurat;
use App\Actions\Surat\TindakLanjutDisposisi;
use App\Agent\Actor;
use App\Checkers\Kerja\DisposisiSaya;
use App\Enums\StatusLayanan;
use App\Filament\Pages\Surat\SuratSaya;
use App\Models\AuditLog;
use App\Models\Disposisi;
use App\Models\NotifikasiOutbox;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Support\Surat\AksesSurat;
use App\Support\Surat\EksporAgenda;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

/** @param  array<string, mixed>  $isi */
function suratMasukUji(array $o, array $isi = []): SuratMasuk
{
    return SuratMasuk::query()->withoutGlobalScopes()->findOrFail(jalankan(CatatSuratMasuk::class, $o['sekretaris'], ['tanggal_terima' => '2026-08-03', 'nomor_surat' => '12/K/2026', 'pengirim' => 'Kantor Uji', 'perihal' => 'Undangan rapat', 'sifat' => 'penting', 'klasifikasi' => 'Undangan', ...$isi])->data['id']);
}

function disposisiUji(array $o, SuratMasuk $s, array $isi): Disposisi
{
    return Disposisi::query()->findOrFail(jalankan(DisposisikanSurat::class, $o['mudir'], ['surat_masuk_id' => $s->id, 'instruksi' => 'Mohon ditindaklanjuti', 'batas_waktu' => '2026-08-10', ...$isi])->data['disposisi_ids'][0]);
}

/** @return list<list<mixed>> */
function bacaAgenda(string $arah, User $u): array
{
    $path = EksporAgenda::buat($arah, Actor::fromUser($u));
    $r = new Reader;
    $r->open($path);
    $baris = [];

    foreach ($r->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $baris[] = $row->toArray();
        }
    }
    $r->close();
    @unlink($path);

    return $baris;
}

it('meneruskan disposisi berjenjang dan menahan penyelesaian sampai turunannya selesai', function (): void {
    $o = suratResmiUji();
    $s = suratMasukUji($o);
    $a = disposisiUji($o, $s, ['divisi_id' => $o['divisi']['pendidikan']]);
    expect($a->kepada_user_id)->toBe($o['hudzaifah']->user_id)->and($a->divisi_id)->toBe($o['divisi']['pendidikan']);

    $h = jalankan(DisposisikanSurat::class, $o['hudzaifah']->user, ['surat_masuk_id' => $s->id, 'induk_id' => $a->id, 'kepada' => [$o['salman']->user_id], 'instruksi' => 'Hadiri rapatnya']);
    $b = Disposisi::query()->findOrFail($h->data['disposisi_ids'][0]);
    expect($b->induk_id)->toBe($a->id)->and($a->fresh()->status)->toBe(StatusLayanan::Diproses);

    $tolak = jalankan(TindakLanjutDisposisi::class, $o['hudzaifah']->user, ['disposisi_id' => $a->id, 'catatan' => 'Sudah']);
    expect($tolak->isOk())->toBeFalse()->and($tolak->message)->toContain('belum selesai');

    foreach ([[$o['salman'], $b], [$o['hudzaifah'], $a]] as [$p, $d]) {
        expect(jalankan(TindakLanjutDisposisi::class, $p->user, ['disposisi_id' => $d->id, 'catatan' => 'Sudah dihadiri'])->isOk())->toBeTrue();
    }
    expect($s->fresh()->status)->toBe(StatusLayanan::Selesai)
        ->and(jalankan(DisposisikanSurat::class, $o['hudzaifah']->user, ['surat_masuk_id' => $s->id, 'induk_id' => $a->id, 'kepada' => [$o['salman']->user_id], 'instruksi' => 'Lagi'])->isOk())->toBeFalse();
});

it('membatasi disposisi ke penerimanya', function (): void {
    $o = suratResmiUji();
    Storage::disk('local')->put('surat-masuk/a.pdf', "%PDF-1.4\n%%EOF");
    $s = suratMasukUji($o, ['berkas' => 'surat-masuk/a.pdf']);
    $lain = suratMasukUji($o, ['perihal' => 'Surat lain']);
    $a = disposisiUji($o, $s, ['kepada' => [$o['hudzaifah']->user_id]]);
    $salman = $o['salman']->user;

    expect(fn () => jalankan(DisposisikanSurat::class, $salman, ['surat_masuk_id' => $s->id, 'induk_id' => $a->id, 'kepada' => [$o['pimpinan']->user_id], 'instruksi' => 'X']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(DisposisikanSurat::class, $o['hudzaifah']->user, ['surat_masuk_id' => $lain->id, 'induk_id' => $a->id, 'kepada' => [$salman->id], 'instruksi' => 'X']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(TindakLanjutDisposisi::class, $salman, ['disposisi_id' => $a->id, 'catatan' => 'X']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(DisposisikanSurat::class, $o['hudzaifah']->user, ['surat_masuk_id' => $s->id, 'induk_id' => $a->id, 'kepada' => [$o['mudir']->id], 'instruksi' => 'X']))->toThrow(ValidationException::class, 'pegawai lain');

    $url = route('filament.admin.surat.masuk', $s->id);
    $this->actingAs($salman)->get($url)->assertForbidden();
    $this->actingAs($o['hudzaifah']->user)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect(app(DisposisiSaya::class)->berlakuUntuk(Actor::fromUser($salman)))->toBeTrue()
        ->and(app(DisposisiSaya::class)->count(Actor::fromUser($salman)))->toBe(0)
        ->and(app(DisposisiSaya::class)->count(Actor::fromUser($o['hudzaifah']->user)))->toBe(1);
});

it('halaman Surat & Disposisi Saya hanya menampilkan dan menindak milik sendiri', function (): void {
    $o = suratResmiUji();
    $a = disposisiUji($o, suratMasukUji($o), ['kepada' => [$o['hudzaifah']->user_id]]);
    disposisiUji($o, suratMasukUji($o, ['perihal' => 'Rahasia Salman', 'sifat' => 'rahasia']), ['kepada' => [$o['salman']->user_id]]);
    masukSebagai($o['hudzaifah']->user);

    Livewire::test(SuratSaya::class)->assertOk()->assertSee('Undangan rapat')->assertDontSee('Rahasia Salman')
        ->callAction('teruskan', ['kepada' => [$o['salman']->user_id], 'instruksi' => 'Tolong wakili'], ['id' => $a->id])->assertHasNoFormErrors()->assertSee('Diteruskan ke');
    masukSebagai($o['salman']->user);
    Livewire::test(SuratSaya::class)->callAction('selesai', ['catatan' => 'Sudah hadir'], ['id' => Disposisi::query()->where('induk_id', $a->id)->value('id')])->assertHasNoFormErrors();
    expect(Disposisi::query()->where('induk_id', $a->id)->first()->status)->toBe(StatusLayanan::Selesai);
});

it('menjaga isi surat rahasia dari petugas lain, notifikasi, audit, dan ekspor', function (): void {
    $o = suratResmiUji();
    $s = suratMasukUji($o, ['perihal' => 'Perkara Khusus', 'sifat' => 'rahasia']);
    disposisiUji($o, $s, ['kepada' => [$o['hudzaifah']->user_id], 'instruksi' => 'Bahas Perkara Khusus']);
    $petugas = pengguna('ustadz', [$o['unit']]);
    $petugas->givePermissionTo('surat.view');

    expect(AksesSurat::bacaMasuk(Actor::fromUser($petugas), $s))->toBeFalse()
        ->and(json_encode(bacaAgenda('masuk', $o['sekretaris'])))->not->toContain('Perkara Khusus')->toContain('(rahasia)')
        ->and(json_encode(bacaAgenda('masuk', $petugas)))->not->toContain($s->nomor_agenda)
        ->and(json_encode(AuditLog::query()->get()->toArray()))->not->toContain('Perkara Khusus')
        ->and(json_encode(DB::table((new NotifikasiOutbox)->getTable())->get()))->not->toContain('Perkara Khusus');
});

it('mengekspor agenda tanpa formula dan hanya untuk cakupan petugas', function (): void {
    $o = suratResmiUji();
    suratMasukUji($o, ['perihal' => '=HYPERLINK("http://jahat.test")', 'pengirim' => '+62 kantor']);
    $s = skUji($o);
    $baris = bacaAgenda('masuk', $o['sekretaris'])[1];

    expect($baris[5])->toBe('\'=HYPERLINK("http://jahat.test")')->and($baris[4])->toStartWith("'+")
        ->and(json_encode(bacaAgenda('keluar', $o['sekretaris']), JSON_UNESCAPED_SLASHES))->toContain($s->nomor)
        ->and(json_encode(bacaAgenda('keluar', pengguna('admin_unit', [$o['unit']])), JSON_UNESCAPED_SLASHES))->not->toContain($s->nomor);

    $this->actingAs($o['sekretaris'])->get(route('filament.admin.surat.agenda', ['arah' => 'keluar']))->assertOk();
    $this->actingAs($o['salman']->user)->get(route('filament.admin.surat.agenda', ['arah' => 'masuk']))->assertForbidden();
    expect(AuditLog::query()->where('action', 'surat.catat_ekspor_agenda')->count())->toBe(1);
});

it('menolak pindaian yang bukan PDF atau foto', function (): void {
    $o = suratResmiUji();
    Storage::disk('local')->put('surat-masuk/a.pdf', '<?php echo 1;');
    Storage::disk('local')->put('lain/b.pdf', "%PDF-1.4\n%%EOF");

    foreach (['surat-masuk/a.pdf', 'lain/b.pdf', 'surat-masuk/../lain/b.pdf'] as $berkas) {
        expect(fn () => suratMasukUji($o, ['berkas' => $berkas]))->toThrow(ValidationException::class);
    }
});
