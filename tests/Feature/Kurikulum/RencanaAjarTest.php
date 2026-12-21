<?php

use App\Actions\Kurikulum\AjukanRencanaAjar;
use App\Actions\Kurikulum\PutuskanRencanaAjar;
use App\Actions\Kurikulum\SimpanRencanaAjar;
use App\Actions\Kurikulum\SimpanSilabus;
use App\Enums\JenisRencanaAjar;
use App\Enums\RumpunMapel;
use App\Enums\StatusRencanaAjar;
use App\Filament\Resources\RencanaAjar\Pages\CreateRencanaAjar;
use App\Filament\Resources\RencanaAjar\Pages\ListRencanaAjar;
use App\Models\AuditLog;
use App\Models\MapelKelas;
use App\Models\RencanaAjar;
use App\Models\Silabus;
use App\Support\Dokumen\ArabPdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Tahap 12B, D-141: RPP & I'dad Tadris, alur persetujuan, dan PDF. */

/** Silabus + pengampu untuk mapel TMI (4 TMI A) dan mapel kejuruan (X TKJ 1). */
function rencanaUji(): array
{
    $d = duaJalurUji();
    $guru = ustadzUji($d['tmi'], 'Ust. Umar');
    $guru->user->units()->syncWithoutDetaching([$d['smk']->id]);
    $hasil = [...$d, 'guru' => $guru];

    foreach ([['idad', $d['biasa'], $d['tmi'], RumpunMapel::KepesantrenanTmi, 'biasa', 4], ['rpp', $d['formal'], $d['smk'], RumpunMapel::KejuruanFormal, 'formal', 10]] as [$k, $kelas, $unit, $rumpun, $jalur, $tingkat]) {
        $mapel = mapelRumpun($unit, $rumpun, mb_strtoupper($k));
        $hasil[$k] = MapelKelas::query()->create(['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id, 'pegawai_id' => $guru->id, 'jam_per_minggu' => 2]);
        $id = jalankan(SimpanSilabus::class, admin(), ['mapel_id' => $mapel->id, 'tahun_ajaran' => '2026/2027', 'jalur' => $jalur, 'tingkat' => $tingkat,
            'butir' => [['semester' => 1, 'materi' => $k === 'idad' ? 'كان وأخواتها' : 'Pengalamatan IPv4'], ['semester' => 2, 'materi' => 'Materi semester dua']]])->data['id'];
        $hasil["butir_{$k}"] = Silabus::query()->withoutGlobalScopes()->findOrFail($id)->butir;
    }

    return $hasil;
}

function isiLengkap(JenisRencanaAjar $jenis, string $teks = 'أن يفهم الطلاب'): array
{
    return array_map(fn (): string => $teks, $jenis->bagian());
}

it('menentukan format dari rumpun mapel dan menjalankan alur draf sampai disetujui', function () {
    $d = rencanaUji();
    $guru = $d['guru']->user;
    $dasar = ['mapel_kelas_id' => $d['idad']->id, 'semester' => 1, 'judul' => 'كان وأخواتها', 'jumlah_pertemuan' => 2, 'butir_ids' => [$d['butir_idad'][0]->id], 'isi' => ['tujuan_umum' => 'الفهم', 'tujuan' => 'kunci RPP diabaikan']];

    $id = jalankan(SimpanRencanaAjar::class, $guru, $dasar)->data['id'];
    $r = RencanaAjar::query()->findOrFail($id);
    expect($r->jenis)->toBe(JenisRencanaAjar::Idad)->and($r->status)->toBe(StatusRencanaAjar::Draf)->and($r->isi)->not->toHaveKey('tujuan');

    // Belum lengkap → ditolak; butir semester lain → ditolak.
    expect(fn () => jalankan(AjukanRencanaAjar::class, $guru, ['rencana_ajar_id' => $id]))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(SimpanRencanaAjar::class, $guru, [...$dasar, 'butir_ids' => [$d['butir_idad'][1]->id]]))->toThrow(ValidationException::class);

    jalankan(SimpanRencanaAjar::class, $guru, [...$dasar, 'rencana_ajar_id' => $id, 'isi' => isiLengkap(JenisRencanaAjar::Idad)]);
    jalankan(AjukanRencanaAjar::class, $guru, ['rencana_ajar_id' => $id]);
    expect($r->refresh()->status)->toBe(StatusRencanaAjar::Diajukan)
        ->and(fn () => jalankan(SimpanRencanaAjar::class, $guru, [...$dasar, 'rencana_ajar_id' => $id]))->toThrow(ValidationException::class);

    $waka = pengguna('wakil_kurikulum', [$d['tmi']]);
    expect(fn () => jalankan(PutuskanRencanaAjar::class, $waka, ['rencana_ajar_id' => $id, 'keputusan' => 'dikembalikan']))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(PutuskanRencanaAjar::class, $guru, ['rencana_ajar_id' => $id, 'keputusan' => 'disetujui']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(PutuskanRencanaAjar::class, pengguna('wakil_kurikulum', [$d['smk']]), ['rencana_ajar_id' => $id, 'keputusan' => 'disetujui']))->toThrow(AuthorizationException::class);

    jalankan(PutuskanRencanaAjar::class, $waka, ['rencana_ajar_id' => $id, 'keputusan' => 'dikembalikan', 'catatan' => 'Tambah latihan']);
    jalankan(AjukanRencanaAjar::class, $guru, ['rencana_ajar_id' => $id]);
    jalankan(PutuskanRencanaAjar::class, $waka, ['rencana_ajar_id' => $id, 'keputusan' => 'disetujui']);
    expect($r->refresh()->status)->toBe(StatusRencanaAjar::Disetujui)->and($r->diputuskan_oleh)->toBe($waka->id)
        ->and(AuditLog::query()->where('subject_type', $r->getMorphClass())->where('subject_id', $id)->count())->toBe(6);
});

it('penyusun tidak dapat menyetujui miliknya sendiri dan guru lain tidak dapat menyusun', function () {
    $d = rencanaUji();
    $guru = $d['guru']->user;
    $guru->assignRole('wakil_kurikulum');
    $id = jalankan(SimpanRencanaAjar::class, $guru->fresh(), ['mapel_kelas_id' => $d['rpp']->id, 'semester' => 1, 'judul' => 'IPv4', 'butir_ids' => [$d['butir_rpp'][0]->id], 'isi' => isiLengkap(JenisRencanaAjar::Rpp, 'Isi')])->data['id'];
    jalankan(AjukanRencanaAjar::class, $guru->fresh(), ['rencana_ajar_id' => $id]);

    expect(RencanaAjar::query()->findOrFail($id)->jenis)->toBe(JenisRencanaAjar::Rpp)
        ->and(fn () => jalankan(PutuskanRencanaAjar::class, $guru->fresh(), ['rencana_ajar_id' => $id, 'keputusan' => 'disetujui']))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(SimpanRencanaAjar::class, ustadzUji($d['smk'], 'Ust. Lain')->user, ['mapel_kelas_id' => $d['rpp']->id, 'semester' => 1, 'judul' => 'X', 'butir_ids' => [], 'isi' => []]))->toThrow(AuthorizationException::class);
});

it('mencetak PDF RPP & I\'dad, mencatat unduhan, dan menutup akses guru lain', function () {
    $d = rencanaUji();
    $guru = $d['guru']->user;

    foreach (['idad' => JenisRencanaAjar::Idad, 'rpp' => JenisRencanaAjar::Rpp] as $k => $jenis) {
        $id = jalankan(SimpanRencanaAjar::class, $guru, ['mapel_kelas_id' => $d[$k]->id, 'semester' => 1, 'judul' => 'Topik', 'butir_ids' => [$d["butir_{$k}"][0]->id], 'isi' => isiLengkap($jenis)])->data['id'];
        masukSebagai($guru);
        $pdf = $this->get(route('filament.admin.akademik.rencana-ajar', $id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect(substr((string) $pdf->getContent(), 0, 5))->toBe('%PDF-');
    }

    expect(AuditLog::query()->where('after->jenis', 'rencana_ajar')->count())->toBe(2);
    masukSebagai(ustadzUji($d['smk'], 'Ust. Lain')->user);
    expect($this->get(route('filament.admin.akademik.rencana-ajar', $id))->status())->toBeIn([403, 404]);
});

it('memecah kalimat Arab panjang di PDF secara logis: kata pertama tetap di baris pertama', function () {
    $html = view('dokumen._teks-campuran', ['teks' => 'أن يقدر الطلاب على ذكر القواعد، والإتيان بالأمثلة، وتطبيقها في الجمل المفيدة.'])->render();
    $baris = explode('<br>', $html);

    // Teks sudah dibalik ke urutan visual, jadi kata pertama berada di ujung kanan baris pertama.
    expect($baris)->toHaveCount(2)->and($baris[0])->toEndWith(ArabPdf::visual('أن'))->and($baris[1])->not->toContain(ArabPdf::visual('أن').'<');
});

it('menyusun I\'dad lewat form kanan-ke-kiri dan hanya melihat miliknya', function () {
    $d = rencanaUji();
    masukSebagai($d['guru']->user);

    Livewire::test(CreateRencanaAjar::class)
        ->fillForm(['mapel_kelas_id' => $d['idad']->id, 'semester' => 1])
        ->assertSee('الغرض العام')->assertSeeHtml('dir="rtl"')
        ->fillForm(['judul' => 'كان', 'jumlah_pertemuan' => 1, 'butir_ids' => [$d['butir_idad'][0]->id], 'isi' => ['tujuan_umum' => 'الفهم']])
        ->call('create')->assertHasNoFormErrors();

    $r = RencanaAjar::query()->sole();
    expect($r->isi['tujuan_umum'])->toBe('الفهم')->and($r->butir->modelKeys())->toBe([$d['butir_idad'][0]->id]);
    Livewire::test(ListRencanaAjar::class)->assertCanSeeTableRecords([$r]);

    masukSebagai(ustadzUji($d['tmi'], 'Ust. Lain')->user);
    Livewire::test(ListRencanaAjar::class)->assertCanNotSeeTableRecords([$r]);
});
