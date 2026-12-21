<?php

use App\Actions\Cbt\DuplikatBank;
use App\Actions\Cbt\DuplikatSoal;
use App\Actions\Cbt\HapusBank;
use App\Actions\Cbt\HapusSoalBank;
use App\Actions\Cbt\ImporSoal;
use App\Actions\Cbt\SalinSoalLama;
use App\Actions\Cbt\SimpanBank;
use App\Actions\Cbt\SimpanSoalBank;
use App\Actions\Cbt\UnggahGambarSoal;
use App\Actions\Cbt\UrutkanSoal;
use App\Agent\ResultStatus;
use App\Enums\JenisSoal;
use App\Filament\Resources\BankSoal\BankSoalResource;
use App\Filament\Resources\BankSoal\Pages\KelolaBankSoal;
use App\Filament\Resources\BankSoal\Pages\ManageBankSoal;
use App\Filament\Resources\Soal\Pages\ListSoal;
use App\Models\AuditLog;
use App\Models\BankSoal;
use App\Models\Pegawai;
use App\Models\Soal;
use App\Models\SoalGambar;
use App\Models\Unit;
use App\Support\Cbt\BerkasSoal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** @return array{bank: BankSoal, guru: Pegawai, mapel_id: int, unit: Unit} */
function bankUji(): array
{
    hariUji();
    $unit = unit();
    $guru = ustadzUji($unit, 'Pengampu');
    $mk = mapelKelasUji(kelasUji($unit), $guru);
    $id = jalankan(SimpanBank::class, $guru->user, ['nama' => 'PAS Fikih', 'mapel_id' => $mk->mapel_id])->data['id'];

    return ['bank' => BankSoal::query()->withoutGlobalScopes()->findOrFail($id), 'guru' => $guru, 'mapel_id' => $mk->mapel_id, 'unit' => $unit];
}

/** @param  array<string, mixed>  $ubah
 * @return array<string, mixed> */
function soalPg(int $bankId, array $ubah = []): array
{
    return ['bank_soal_id' => $bankId, 'jenis' => 'pg', 'pertanyaan' => '<p>Tanya</p>', 'opsi_json' => [['k' => 'A', 't' => 'satu'], ['k' => 'B', 't' => 'dua']], 'kunci_json' => 'B', ...$ubah];
}

it('bank hanya untuk pemilik, pengampu mapel, dan kurikulum', function () {
    ['bank' => $bank, 'guru' => $guru, 'mapel_id' => $mapelId, 'unit' => $unit] = bankUji();
    $lain = ustadzUji($unit, 'Bukan pengampu');
    $sejawat = ustadzUji($unit, 'Sejawat');
    mapelKelasUji(kelasUji($unit, nama: '7B'), $sejawat);

    expect(jalankan(SimpanSoalBank::class, $guru->user, soalPg($bank->id))->status)->toBe(ResultStatus::Ok)
        ->and(jalankan(SimpanSoalBank::class, $sejawat->user, soalPg($bank->id))->status)->toBe(ResultStatus::Ok)
        ->and(jalankan(SimpanSoalBank::class, pengguna('wakil_kurikulum', [$unit]), soalPg($bank->id))->status)->toBe(ResultStatus::Ok)
        ->and(fn () => jalankan(SimpanSoalBank::class, $lain->user, soalPg($bank->id)))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(SimpanSoalBank::class, pengguna('wakil_kurikulum', [unit('SMK', 'smk')]), soalPg($bank->id)))->toThrow(AuthorizationException::class);
    expect(fn () => jalankan(SimpanBank::class, $lain->user, ['nama' => 'X', 'mapel_id' => $mapelId]))->toThrow(ValidationException::class);

    masukSebagai($lain->user);
    $this->get(BankSoalResource::getUrl('kelola', ['record' => $bank->id]))->assertNotFound();
    masukSebagai($guru->user);
    $this->get(BankSoalResource::getUrl('kelola', ['record' => $bank->id]))->assertOk()->assertSee('Tanya');
});

it('tiap perubahan soal menaikkan versi bank dan kunci tidak masuk audit', function () {
    ['bank' => $bank, 'guru' => $guru] = bankUji();
    $versi = [$bank->updated_at->format('U.u')];
    $catat = function () use ($bank, &$versi): void {
        $versi[] = $bank->refresh()->updated_at->format('U.u');
    };

    foreach (range(1, 3) as $i) {
        $ids[] = jalankan(SimpanSoalBank::class, $guru->user, soalPg($bank->id, ['pertanyaan' => "Soal {$i}"]))->data['id'];
        $catat();
    }

    jalankan(SimpanSoalBank::class, $guru->user, soalPg($bank->id, ['soal_id' => $ids[0], 'pertanyaan' => 'Soal 1', 'kunci_json' => 'A']));
    $catat();
    jalankan(UrutkanSoal::class, $guru->user, ['bank_soal_id' => $bank->id, 'soal_ids' => [$ids[2], $ids[0], $ids[1]]]);
    $catat();
    jalankan(DuplikatSoal::class, $guru->user, ['bank_soal_id' => $bank->id, 'soal_id' => $ids[2]]);
    $catat();
    jalankan(HapusSoalBank::class, $guru->user, ['bank_soal_id' => $bank->id, 'soal_id' => $ids[0]]);
    $catat();

    $audit = AuditLog::query()->where('subject_type', (new Soal)->getMorphClass())->where('subject_id', $ids[0])->get();
    expect($audit->pluck('meta.input.kunci_json')->filter()->unique()->all())->toBe(['[disembunyikan]'])->and($audit[1]->after['kunci_json'])->toBe('[disembunyikan]');
    $urut = $versi;
    sort($urut);
    expect($versi)->toBe($urut)->and(array_unique($versi))->toHaveCount(8)
        ->and($bank->soal()->pluck('nomor')->all())->toBe([1, 2, 3])
        ->and($bank->soal()->pluck('pertanyaan')->map(fn ($p) => strip_tags($p))->all())->toBe(['Soal 3', 'Soal 3', 'Soal 2']);
});

it('bank terkunci menolak semua perubahan tetapi bisa diduplikat', function () {
    Storage::fake(SoalGambar::DISK);
    ['bank' => $bank, 'guru' => $guru] = bankUji();
    $gambar = jalankan(UnggahGambarSoal::class, $guru->user, ['bank_soal_id' => $bank->id, 'berkas_gambar' => UploadedFile::fake()->image('a.png', 30, 30)])->data['id'];
    $id = jalankan(SimpanSoalBank::class, $guru->user, soalPg($bank->id, ['pertanyaan' => "<p>Lihat <img data-id=\"{$gambar}\" alt=\"x\"></p>"]))->data['id'];
    $bank->forceFill(['dikunci_pada' => now()])->save();

    foreach ([
        [SimpanSoalBank::class, soalPg($bank->id)],
        [HapusSoalBank::class, ['bank_soal_id' => $bank->id, 'soal_id' => $id]],
        [UrutkanSoal::class, ['bank_soal_id' => $bank->id, 'soal_ids' => [$id]]],
        [DuplikatSoal::class, ['bank_soal_id' => $bank->id, 'soal_id' => $id]],
        [ImporSoal::class, ['bank_soal_id' => $bank->id, 'mode' => 'ganti', 'baris_soal' => [['tipe' => 'ESAI', 'pertanyaan' => 'x', 'kunci' => 'y']]]],
        [HapusBank::class, ['bank_soal_id' => $bank->id]],
        [UnggahGambarSoal::class, ['bank_soal_id' => $bank->id, 'berkas_gambar' => UploadedFile::fake()->image('b.png')]],
    ] as [$aksi, $isi]) {
        expect(fn () => jalankan($aksi, $guru->user, $isi))->toThrow(ValidationException::class, 'terkunci');
    }

    $baru = BankSoal::query()->withoutGlobalScopes()->findOrFail(jalankan(DuplikatBank::class, $guru->user, ['bank_soal_id' => $bank->id, 'nama' => 'Versi 2'])->data['id']);
    $salinan = $baru->soal()->sole();
    expect($baru->terkunci())->toBeFalse()->and($salinan->kunci_json)->toBe('B')
        ->and($salinan->pertanyaan)->toContain('data-id="'.$baru->gambar()->sole()->id.'"')->not->toContain("data-id=\"{$gambar}\"");
});

it('gambar soal privat, hanya lewat URL bertanda tangan', function () {
    Storage::fake(SoalGambar::DISK);
    ['bank' => $bank, 'guru' => $guru] = bankUji();
    $id = jalankan(UnggahGambarSoal::class, $guru->user, ['bank_soal_id' => $bank->id, 'berkas_gambar' => UploadedFile::fake()->image('a.jpg', 1600, 900)])->data['id'];
    $url = SoalGambar::url($id);

    $this->get("/cbt/gambar/{$id}")->assertForbidden();
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(str_replace("/{$id}?", '/'.($id + 1).'?', $url))->assertForbidden();
    $this->travel(7)->hours();
    $this->get($url)->assertForbidden();
    expect(fn () => jalankan(UnggahGambarSoal::class, $guru->user, ['bank_soal_id' => $bank->id, 'berkas_gambar' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')]))->toThrow(ValidationException::class);
});

it('template Excel terbaca lagi dan impor bersifat semua atau tidak sama sekali', function () {
    ['bank' => $bank, 'guru' => $guru] = bankUji();
    $path = tempnam(sys_get_temp_dir(), 'uji');
    BerkasSoal::tulisTemplate($path);
    $baris = BerkasSoal::baca($path, 'soal.xlsx');
    unlink($path);

    expect(jalankan(ImporSoal::class, $guru->user, ['bank_soal_id' => $bank->id, 'mode' => 'tambah', 'baris_soal' => $baris])->data)->toBe(['diimpor' => 5, 'total' => 5]);
    [$pg, $pgk, $bs, $jodoh, $esai] = $bank->soal()->get()->all();
    expect($pg->kunci_json)->toBe('B')->and($pgk->kunci_json)->toBe(['A', 'C'])->and((float) $pgk->bobot)->toBe(2.0)
        ->and($bs->kunci_json)->toBe([1 => 'S', 2 => 'B'])
        ->and($jodoh->opsi_json['kanan'])->toHaveCount(3)->and($jodoh->kunci_json)->toBe([1 => 'a', 2 => 'b'])
        ->and($esai->kunci_json['kata_kunci'][0])->toEqual(['k' => ['takwa', 'taqwa'], 'b' => 2])->and($esai->opsi_json)->toBeNull();

    $rusak = [...$baris, ['_baris' => 7, 'tipe' => 'PG', 'pertanyaan' => 'x', 'opsi_a' => '1', 'opsi_b' => '2', 'kunci' => 'E'], ['_baris' => 8, 'tipe' => 'BS', 'pertanyaan' => 'x', 'opsi_a' => '1', 'kunci' => 'B,S']];

    try {
        jalankan(ImporSoal::class, $guru->user, ['bank_soal_id' => $bank->id, 'mode' => 'ganti', 'baris_soal' => $rusak]);
        $this->fail('Impor rusak harus ditolak.');
    } catch (ValidationException $e) {
        expect(implode(' ', $e->errors()['baris_soal']))->toContain('Baris 7: ')->toContain('Baris 8: ')->toContain('Tidak ada soal yang disimpan');
    }

    expect($bank->soal()->count())->toBe(5);
    jalankan(ImporSoal::class, $guru->user, ['bank_soal_id' => $bank->id, 'mode' => 'ganti', 'baris_soal' => [$baris[0]]]);
    expect($bank->soal()->pluck('nomor')->all())->toBe([1])->and(Soal::withTrashed()->withoutGlobalScopes()->where('bank_soal_id', $bank->id)->count())->toBe(6);
});

it('soal lama disalin ke bank dan tidak tercampur', function () {
    ['bank' => $bank, 'guru' => $guru, 'mapel_id' => $mapelId, 'unit' => $unit] = bankUji();
    $lama = Soal::query()->create(['unit_id' => $unit->id, 'mapel_id' => $mapelId, 'pegawai_id' => $guru->id, 'jenis' => JenisSoal::Isian, 'pertanyaan' => 'Isian <lama>', 'kunci' => ['buku', 'kitab']]);
    jalankan(SalinSoalLama::class, $guru->user, ['bank_soal_id' => $bank->id, 'soal_ids' => [$lama->id]]);
    $baru = $bank->soal()->sole();

    expect($baru->jenis)->toBe(JenisSoal::Esai)->and($baru->pertanyaan)->toBe('<p>Isian &lt;lama&gt;</p>')->and($baru->kunci_json['kata_kunci'][0]['k'])->toBe(['buku', 'kitab']);
    expect(fn () => jalankan(SalinSoalLama::class, $guru->user, ['bank_soal_id' => $bank->id, 'soal_ids' => [$baru->id]]))->toThrow(ValidationException::class);
    masukSebagai($guru->user);
    Livewire::test(ListSoal::class)->assertCanSeeTableRecords([$lama])->assertCanNotSeeTableRecords([$baru]);
});

it('guru membuat bank dan menulis lima tipe soal dari layar', function () {
    ['guru' => $guru, 'mapel_id' => $mapelId] = bankUji();
    masukSebagai($guru->user);
    Livewire::test(ManageBankSoal::class)->callAction('create', ['nama' => 'Bank layar', 'mapel_id' => $mapelId])->assertHasNoActionErrors();
    $bank = BankSoal::query()->where('nama', 'Bank layar')->sole();
    $hal = Livewire::test(KelolaBankSoal::class, ['record' => $bank->id])->assertSee('Bank ini masih kosong');

    foreach ([
        ['jenis' => 'pg', 'pertanyaan' => '<p>مَا هُوَ الْكِتَابُ؟</p>', 'pilihan' => [['t' => '<p>buku</p>', 'benar' => true], ['t' => '<p>pena</p>', 'benar' => false]]],
        ['jenis' => 'pg_kompleks', 'pertanyaan' => '<p>PGK</p>', 'pilihan' => [['t' => '<p>a</p>', 'benar' => true], ['t' => '<p>b</p>', 'benar' => true]]],
        ['jenis' => 'bs', 'pertanyaan' => '<p>BS</p>', 'pernyataan' => [['t' => 'satu', 'nilai' => 'B'], ['t' => 'dua', 'nilai' => 'S']]],
        ['jenis' => 'menjodohkan', 'pertanyaan' => '<p>Jodoh</p>', 'pasangan' => [['kiri' => 'كتاب', 'kanan' => 'buku'], ['kiri' => 'قلم', 'kanan' => 'pena']], 'pengecoh' => [['t' => 'meja']]],
        ['jenis' => 'esai', 'pertanyaan' => '<p>Esai</p>', 'rubrik' => '<p>Rubrik</p>', 'kata_kunci' => 'sabar=2'],
    ] as $isi) {
        $hal->callAction('tambah', $isi)->assertHasNoActionErrors();
    }

    $soal = $bank->soal()->get();
    expect($soal->pluck('jenis.value')->all())->toBe(['pg', 'pg_kompleks', 'bs', 'menjodohkan', 'esai'])
        ->and($soal[3]->kunci_json)->toBe([1 => 'a', 2 => 'b'])->and($soal[3]->opsi_json['kanan'])->toHaveCount(3);
    $hal->assertSee('Kunci')->assertSee('Pengecoh')->assertSeeHtml('dir="rtl"');

    // Buka lalu simpan tanpa perubahan: isi tidak bergeser.
    foreach ($soal as $s) {
        $hal->callAction('ubah', arguments: ['soal' => $s->id])->assertHasNoActionErrors();
        expect($s->fresh()->only(['opsi_json', 'kunci_json', 'pertanyaan']))->toBe($s->only(['opsi_json', 'kunci_json', 'pertanyaan']));
    }

    $hal->call('geser', $soal[1]->id, -1);
    expect($bank->soal()->pluck('id')->first())->toBe($soal[1]->id);
    $bank->forceFill(['dikunci_pada' => now()])->save();
    Livewire::test(KelolaBankSoal::class, ['record' => $bank->id])->assertActionHidden('tambah')->assertActionHidden('impor')->assertSee('Terkunci');
});
