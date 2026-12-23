<?php

use App\Actions\Mutu\CabutSop;
use App\Actions\Mutu\KonfirmasiSop;
use App\Actions\Mutu\SimpanSop;
use App\Actions\Mutu\TerbitkanVersiSop;
use App\Agent\Actor;
use App\Agent\ResultStatus;
use App\Checkers\Kerja\SopBelumDikonfirmasi;
use App\Filament\Pages\Organisasi\AmanahSaya;
use App\Filament\Resources\Sop\Pages\ManageSop;
use App\Models\AuditLog;
use App\Models\Pegawai;
use App\Models\Sop;
use App\Models\SopKonfirmasi;
use App\Models\SopVersi;
use App\Queries\Organisasi\SopPegawai;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** SOP berlaku versi 1. @return array{sop: int, versi: int} */
function sopUji(array $o, array $input = [], ?string $berkas = null): array
{
    $sop = (int) jalankan(SimpanSop::class, $o['sekretaris'], ['kode' => 'SOP-'.(Sop::query()->count() + 1), 'judul' => 'Penerimaan tamu', 'bidang' => 'kesiswaan', ...$input])->data['id'];

    return ['sop' => $sop, 'versi' => terbitSopUji($o, $sop, $berkas)];
}

function terbitSopUji(array $o, int $sop, ?string $berkas = null): int
{
    return (int) jalankan(TerbitkanVersiSop::class, $o['sekretaris'], ['sop_id' => $sop, 'isi' => 'Sambut tamu.', 'berlaku_mulai' => '2026-08-03', ...($berkas === null ? [] : ['berkas' => $berkas])])->data['id'];
}

function belumUji(Pegawai $p): array
{
    return SopPegawai::belum($p)->orderBy('sop.id')->pluck('id')->all();
}

it('sasaran SOP mengikuti unit, divisi, dan jabatan di masa khidmat aktif', function () {
    $o = organisasiUji();
    [$a, $b] = $o['pegawai'];
    $lain = ustadzUji(unit('SMP', 'smp'), 'Ust. SMP');
    tugaskanUji($o, 'staf', $a);
    $pondok = sopUji($o)['sop'];
    $unit = sopUji($o, ['unit_id' => $o['unit']->id])['sop'];
    $divisi = sopUji($o, ['divisi_ids' => [$o['divisi']['pendidikan']]])['sop'];
    $jabatan = sopUji($o, ['jabatan_ids' => [$o['jabatan']['direktur']]])['sop'];

    expect(belumUji($a))->toBe([$pondok, $unit, $divisi])->and(belumUji($b))->toBe([$pondok, $unit])->and(belumUji($lain))->toBe([$pondok]);

    tugaskanUji($o, 'direktur', $a);
    expect(belumUji($a))->toBe([$pondok, $unit, $divisi, $jabatan]);
});

it('konfirmasi teraudit sekali, idempoten, dan gugur saat versi baru terbit', function () {
    $o = organisasiUji();
    [$a, $b] = $o['pegawai'];
    ['sop' => $sop, 'versi' => $v1] = sopUji($o);
    $actor = Actor::fromUser($a->user);
    $hitung = fn (): int => app(SopBelumDikonfirmasi::class)->count($actor);
    $konfirmasi = fn (int $v) => jalankan(KonfirmasiSop::class, $a->user, ['sop_versi_id' => $v]);

    expect($hitung())->toBe(1);
    expect($konfirmasi($v1)->isOk())->toBeTrue()->and($konfirmasi($v1)->isOk())->toBeTrue()->and($hitung())->toBe(0)
        ->and(SopKonfirmasi::query()->count())->toBe(1)->and(AuditLog::query()->where('action', 'mutu.konfirmasi_sop')->count())->toBe(1)
        ->and(SopPegawai::rekap(Sop::query()->findOrFail($sop))->pluck('dikonfirmasi', 'nama')->map(fn (?string $x): bool => $x !== null)->all())->toBe(['Ust. Hudzaifah' => false, 'Ust. Salman' => true]);

    $v2 = terbitSopUji($o, $sop);
    expect($hitung())->toBe(1)->and($konfirmasi($v1)->status)->toBe(ResultStatus::Rejected)->and($konfirmasi($v2)->isOk())->toBeTrue();

    jalankan(CabutSop::class, $o['sekretaris'], ['sop_id' => $sop, 'alasan' => 'Diganti SOP baru']);
    expect(belumUji($b))->toBe([])->and(Sop::query()->findOrFail($sop)->alasan_cabut)->toBe('Diganti SOP baru')
        ->and(jalankan(CabutSop::class, $o['sekretaris'], ['sop_id' => $sop, 'alasan' => 'Diganti lagi'])->status)->toBe(ResultStatus::Rejected)
        ->and(SopKonfirmasi::query()->count())->toBe(2);
});

it('bukan sasaran, bukan pegawai, dan pegawai nonaktif tidak bisa mengonfirmasi', function () {
    $o = organisasiUji();
    ['versi' => $v] = sopUji($o, ['jabatan_ids' => [$o['jabatan']['direktur']]]);

    expect(jalankan(KonfirmasiSop::class, $o['pegawai'][0]->user, ['sop_versi_id' => $v])->message)->toContain('tidak ditujukan')
        ->and(jalankan(KonfirmasiSop::class, $o['sekretaris'], ['sop_versi_id' => $v])->message)->toContain('data pegawai');

    tugaskanUji($o, 'direktur', $o['pegawai'][0]);
    $o['pegawai'][0]->update(['is_aktif' => false]);
    expect(jalankan(KonfirmasiSop::class, $o['pegawai'][0]->user, ['sop_versi_id' => $v])->status)->toBe(ResultStatus::Rejected)->and(SopKonfirmasi::query()->count())->toBe(0);
});

it('admin unit tidak bisa membuat, menyasar, menerbitkan, atau mencabut SOP di luar unitnya', function () {
    $o = organisasiUji();
    $admin = pengguna('admin_unit', [$o['unit']]);
    ['sop' => $pondok] = sopUji($o);
    $dasar = ['kode' => 'SOP-X', 'judul' => 'X', 'bidang' => 'kesiswaan'];

    foreach ([
        [SimpanSop::class, $dasar],
        [SimpanSop::class, [...$dasar, 'sop_id' => $pondok]],
        [TerbitkanVersiSop::class, ['sop_id' => $pondok, 'isi' => 'x', 'berlaku_mulai' => '2026-08-03']],
        [CabutSop::class, ['sop_id' => $pondok, 'alasan' => 'Alasan uji']],
    ] as [$aksi, $input]) {
        expect(fn () => jalankan($aksi, $admin, $input))->toThrow(AuthorizationException::class);
    }

    expect(jalankan(SimpanSop::class, $admin, [...$dasar, 'unit_id' => $o['unit']->id, 'jabatan_ids' => [$o['jabatan']['staf']]])->message)->toContain('unit SOP ini')
        ->and(jalankan(SimpanSop::class, $admin, [...$dasar, 'unit_id' => $o['unit']->id])->isOk())->toBeTrue();
});

it('berkas SOP privat: isi wajib PDF, tidak bisa memakai berkas SOP lain, dan hanya terbuka untuk sasaran', function () {
    Storage::fake('local');
    Storage::disk('local')->put('sop-berkas/a.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    Storage::disk('local')->put('sop-berkas/b.pdf', 'bukan pdf');
    $o = organisasiUji();
    ['sop' => $sop, 'versi' => $v] = sopUji($o, ['jabatan_ids' => [$o['jabatan']['direktur']]], 'sop-berkas/a.pdf');
    tugaskanUji($o, 'direktur', $o['pegawai'][0]);

    expect(fn () => terbitSopUji($o, $sop, 'sop-berkas/b.pdf'))->toThrow(ValidationException::class, 'bukan PDF yang sah')
        ->and(fn () => terbitSopUji($o, $sop, 'sop-berkas/a.pdf'))->toThrow(ValidationException::class);

    $url = route('filament.admin.organisasi.sop', ['versi' => $v]);
    masukSebagai($o['pegawai'][0]->user);
    $r = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($r->headers->get('Cache-Control'))->toContain('no-store');
    masukSebagai($o['pegawai'][1]->user);
    $this->get($url)->assertForbidden();
});

it('halaman Amanah & SOP Saya menampilkan milik sendiri dan mengonfirmasi versi yang dibaca', function () {
    $o = organisasiUji();
    [$a, $b] = $o['pegawai'];
    tugaskanUji($o, 'pimpinan', $a);
    tugaskanUji($o, 'staf', $b);
    ['sop' => $sop, 'versi' => $v] = sopUji($o);
    ['sop' => $bukan] = sopUji($o, ['judul' => 'Khusus direktur', 'jabatan_ids' => [$o['jabatan']['direktur']]]);

    masukSebagai($a->user);
    $h = Livewire::test(AmanahSaya::class)->assertOk()->assertSee(['Pimpinan', 'Jabatan utama', 'Penerimaan tamu', '1 SOP belum dibaca'])->assertDontSee('Staf TMI')->assertDontSee('Khusus direktur')
        ->mountAction('baca', ['sop' => $sop, 'versi' => $v])->assertMountedActionModalSee(['Sambut tamu.', 'Saya sudah membaca dan memahami'])->callMountedAction();
    $h->assertSee('Semua SOP sudah dibaca');
    expect(SopKonfirmasi::query()->sole()->pegawai_id)->toBe($a->id);
    Livewire::test(AmanahSaya::class)->mountAction('baca', ['sop' => $bukan])->assertNotFound();

    masukSebagai($o['sekretaris']);
    $this->get('/admin/amanah-saya')->assertForbidden();
    $record = Sop::query()->findOrFail($sop);
    Livewire::test(ManageSop::class)->mountAction(TestAction::make('rekap')->table($record))->assertMountedActionModalSee(['1/2', 'Ust. Hudzaifah', 'Belum'])->unmountAction()
        ->callAction(TestAction::make('ubah')->table($record), ['divisi_ids' => [$o['divisi']['pendidikan']]])->assertHasNoFormErrors()
        ->callAction(TestAction::make('cabut')->table($record), ['alasan' => 'Diganti SOP baru'])->assertHasNoFormErrors();
    expect($record->sasaran()->pluck('divisi_id')->all())->toBe([$o['divisi']['pendidikan']])->and($record->refresh()->status->value)->toBe('dicabut')
        ->and(SopVersi::query()->where('sop_id', $sop)->count())->toBe(1);
});
