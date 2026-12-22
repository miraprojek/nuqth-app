<?php

use App\Actions\Transkrip\SimpanNilaiUjianSekolah;
use App\Actions\Transkrip\TarikNilaiUjianSekolah;
use App\Actions\Transkrip\TerbitkanTranskrip;
use App\Agent\Actor;
use App\Enums\ProgramTmi;
use App\Enums\RumpunMapel;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusSantri;
use App\Filament\Pages\TranskripNilai;
use App\Models\AuditLog;
use App\Models\DokumenVerifikasi;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\MapelKelas;
use App\Models\NilaiUjianSekolah;
use App\Models\Rapor;
use App\Models\Transkrip;
use App\Models\UjianNilaiGabungan;
use App\Support\Dokumen\DokumenKelulusan;
use App\Support\Transkrip\HitungTranskrip;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Tahap 12D-2 (3/8): Transkrip Pondok & Formal, Nilai Ujian Sekolah, kode verifikasi T. */

/** @return array{0: Transkrip, 1: string} transkrip & PDF-nya */
function terbitTranskrip(int $santri, int $unit, string $jalur, ?string $lulus = '2026-06-20'): array
{
    $h = jalankan(TerbitkanTranskrip::class, Actor::system(), ['santri_id' => $santri, 'unit_id' => $unit, 'jalur' => $jalur, 'tanggal_lulus' => $lulus]);
    $t = Transkrip::query()->findOrFail($h->data['transkrip_id']);

    return [$t, app(DokumenKelulusan::class)->transkrip($t)];
}

it('menghitung nilai akhir 60/40, memakai rata rapor bila tidak diujikan, dan melewati semester kosong', function () {
    expect(HitungTranskrip::nilaiAkhir(76.67, 72))->toBe(74.8)
        ->and(HitungTranskrip::nilaiAkhir(80.0, 90, 50))->toBe(85.0)
        ->and(HitungTranskrip::nilaiAkhir(87.5, null))->toBe(87.5)
        ->and(HitungTranskrip::rata([80, null, 90]))->toBe(85.0)
        ->and(HitungTranskrip::rata([null]))->toBeNull();

    // Mapel berganti id tetapi bernama sama tetap satu baris; ganti nama ber-id sama juga.
    $m = HitungTranskrip::gabung([1 => [['mapel_id' => 1, 'nama' => 'Al-Imla\'', 'nilai' => 70]], 2 => [['mapel_id' => 9, 'nama' => 'al imla', 'nilai' => 80]], 3 => [['mapel_id' => 9, 'nama' => 'Dikte Arab', 'nilai' => 90]]]);
    expect($m)->toHaveCount(1)->and($m[0]['nilai_semester'])->toBe([1 => 70.0, 2 => 80.0, 3 => 90.0])->and($m[0]['mapel_ids'])->toBe([1, 9]);
});

it('menyusun transkrip Pondok 12 kolom untuk Biasa dan 6 kolom untuk Intensif', function () {
    $tmi = unit('TMI', 'tmi');
    $mapel = [mapelRumpun($tmi, RumpunMapel::KepesantrenanTmi, 'NHW', ['nama' => 'Nahwu']), mapelRumpun($tmi, RumpunMapel::KepesantrenanTmi, 'FIQ', ['nama' => 'Fiqih'])];
    $biasa = lulusanUji($tmi, [2020 => 1, 2021 => 2, 2022 => 3, 2023 => 4, 2024 => 5, 2025 => 6], $mapel, ProgramTmi::Biasa);
    $int = lulusanUji($tmi, [2023 => 1, 2024 => 3, 2025 => 6], $mapel, ProgramTmi::Intensif, santriUji($tmi, null, ['nama' => 'Zahra']), fn (int $m, int $i): ?float => $m === 1 && $i > 4 ? null : 90.0);

    // Rombel tahun 2023 & 2025 dipakai program berbeda, jadi Intensif memakai rombelnya sendiri.
    expect(Kelas::query()->where('program', ProgramTmi::Intensif->value)->count())->toBeGreaterThan(0);

    [$t, $pdf] = terbitTranskrip($biasa->id, $tmi->id, 'pondok_tmi');
    expect($t->nomor)->toBe('0001/TR/'.($tmi->npsn ?: 'TMI').'/2026')
        ->and($t->data['semester_maks'])->toBe(12)->and($t->data['semester_terisi'])->toBe(12)->and($t->data['kolom'])->toBe([1, 2, 3, 4, 5, 6])
        ->and($t->data['rata'])->toBe(80.5)->and((float) $t->data['ipk'])->toBe(3.0)
        ->and($t->verifikasi->kode)->toStartWith('T.')->and($t->verifikasi->final)->toBeTrue()
        ->and(halamanPdf($pdf))->toBe(1);

    [$t2] = terbitTranskrip($int->id, $tmi->id, 'pondok_tmi');
    $fiqih = collect($t2->data['grup'])->flatMap(fn (array $g): array => $g['mapel'])->firstWhere('nama', 'Fiqih');
    expect($t2->nomor)->toStartWith('0002/TR/')->and($t2->data['semester_maks'])->toBe(6)->and($t2->data['kolom'])->toBe([1, 3, 6])
        ->and($fiqih['nilai'])->toHaveCount(4)->and((float) $fiqih['rata'])->toBe(90.0); // semester kosong tidak dihitung nol
});

it('menyusun transkrip Formal tepat dua halaman dengan nilai ujian sekolah', function () {
    $smp = unit('SMP', 'smp');
    $mapel = array_map(fn (string $k): mixed => mapelRumpun($smp, RumpunMapel::UmumTerintegrasi, $k), ['PAI', 'BIN', 'MTK']);
    $s = lulusanUji($smp, [2023 => 7, 2024 => 8, 2025 => 9], $mapel);
    $kelas = Kelas::query()->where('unit_id', $smp->id)->where('tingkat', 9)->firstOrFail();

    foreach ($mapel as $m) {
        MapelKelas::query()->create(['kelas_id' => $kelas->id, 'mapel_id' => $m->id, 'jam_per_minggu' => 2]);
    }

    $simpan = fn (int $mapelId, mixed $n) => jalankan(SimpanNilaiUjianSekolah::class, Actor::system(), ['kelas_id' => $kelas->id, 'mapel_id' => $mapelId, 'nilai' => [['santri_id' => $s->id, 'nilai' => $n]]]);
    $simpan($mapel[0]->id, 90);
    $simpan($mapel[1]->id, null);

    [$t, $pdf] = terbitTranskrip($s->id, $smp->id, 'formal');
    $baris = $t->data['grup'][0]['mapel'];
    expect(halamanPdf($pdf))->toBe(2)
        ->and($baris[0])->toMatchArray(['rata' => 80, 'us' => 90, 'akhir' => 84])
        ->and($baris[1]['us'])->toBeNull()->and((float) $baris[1]['akhir'])->toBe(81.0)
        ->and($t->tanggal_lulus?->toDateString())->toBe('2026-06-20');

    // Terbit ulang dengan nilai berubah: nomor tetap, kode lama DIGANTI.
    $kodeLama = $t->verifikasi->kode;
    $simpan($mapel[1]->id, 60);
    [$ulang] = terbitTranskrip($s->id, $smp->id, 'formal');
    expect($ulang->id)->toBe($t->id)->and($ulang->nomor)->toBe($t->nomor)->and($ulang->verifikasi->kode)->not->toBe($kodeLama)
        ->and(DokumenVerifikasi::query()->where('kode', $kodeLama)->sole()->status)->toBe(StatusDokumenVerifikasi::Diganti);

    // Halaman publik: sah, tanpa nilai, nama lengkap, atau NISN.
    $this->get($ulang->verifikasi->url())->assertOk()->assertSee('Ahmad F. H.')->assertDontSee('Ahmad Fauzan Hidayat')->assertDontSee('0081234567');
});

it('menjaga transkrip Pondok dan Formal satu santri sama-sama sah', function () {
    $tmi = unit('TMI', 'tmi');
    $smk = unit('SMK', 'smk');
    $s = lulusanUji($tmi, [2025 => 6], [mapelRumpun($tmi, RumpunMapel::KepesantrenanTmi, 'NHW')], ProgramTmi::Biasa);
    lulusanUji($smk, [2025 => 12], [mapelRumpun($smk, RumpunMapel::KejuruanFormal, 'KK')], santri: $s);
    [$p] = terbitTranskrip($s->id, $tmi->id, 'pondok_tmi');
    [$f] = terbitTranskrip($s->id, $smk->id, 'formal');

    expect($p->verifikasi->fresh()->status)->toBe(StatusDokumenVerifikasi::Sah)->and($f->verifikasi->fresh()->status)->toBe(StatusDokumenVerifikasi::Sah)
        ->and($p->verifikasi->final)->toBeFalse(); // baru 2 dari 12 semester
});

it('menolak transkrip tanpa rapor final dan formal tanpa tanggal lulus', function () {
    $smp = unit('SMP', 'smp');
    $kosong = santriUji($smp);
    expect(fn () => terbitTranskrip($kosong->id, $smp->id, 'formal'))->toThrow(ValidationException::class, 'Belum ada rapor final');

    $s = lulusanUji($smp, [2025 => 9], [mapelRumpun($smp, RumpunMapel::UmumTerintegrasi, 'PAI')]);
    DB::table('kelas_santri')->where('santri_id', $s->id)->update(['status' => 'naik']);
    expect(fn () => terbitTranskrip($s->id, $smp->id, 'formal', null))->toThrow(ValidationException::class, 'tanggal lulus');

    Rapor::query()->where('santri_id', $s->id)->update(['status' => 'draft']);
    expect(fn () => terbitTranskrip($s->id, $smp->id, 'formal'))->toThrow(ValidationException::class);
});

it('menarik nilai ujian sekolah dari event tanpa menimpa isian manual', function () {
    $j = duaJalurUji();
    $a = santriUji($j['smk'], $j['formal']);
    $b = santriUji($j['smk'], $j['formal']);
    $mapel = mapelRumpun($j['smk'], RumpunMapel::KejuruanFormal, 'KK');
    $mk = MapelKelas::query()->create(['kelas_id' => $j['formal']->id, 'mapel_id' => $mapel->id, 'jam_per_minggu' => 2]);
    $event = eventTulisUji($j);
    $komponen = komponenBawaan($j['smk']->id)['pas'];

    foreach ([[$a, 77], [$b, 88]] as [$s, $n]) {
        UjianNilaiGabungan::query()->create(['ujian_event_id' => $event->id, 'santri_id' => $s->id, 'mapel_kelas_id' => $mk->id, 'komponen_nilai_id' => $komponen, 'gabungan' => $n, 'bobot' => [], 'disinkron_pada' => now()]);
    }

    jalankan(SimpanNilaiUjianSekolah::class, Actor::system(), ['kelas_id' => $j['formal']->id, 'mapel_id' => $mapel->id, 'nilai' => [['santri_id' => $a->id, 'nilai' => 95]]]);
    $h = jalankan(TarikNilaiUjianSekolah::class, Actor::system(), ['kelas_id' => $j['formal']->id, 'ujian_event_id' => $event->id]);

    expect($h->data)->toBe(['diisi' => 1, 'dilewati' => 1])
        ->and(NilaiUjianSekolah::query()->pluck('nilai', 'santri_id')->all())->toBe([$a->id => '95.00', $b->id => '88.00']);
});

it('membatasi transkrip menurut izin dan unit, serta mencatat unduhan', function () {
    $smp = unit('SMP', 'smp');
    $s = lulusanUji($smp, [2025 => 9], [mapelRumpun($smp, RumpunMapel::UmumTerintegrasi, 'PAI')]);
    [$t] = terbitTranskrip($s->id, $smp->id, 'formal');
    $url = route('filament.admin.akademik.transkrip', ['transkrip' => $t->id]);

    $tu = pengguna('admin_unit', [$smp]);
    masukSebagai($tu);
    $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect(AuditLog::query()->where('action', 'akademik.rapor.catat_unduh_akademik')->where('user_id', $tu->id)->exists())->toBeTrue();
    Livewire::test(TranskripNilai::class, ['jalur' => 'formal'])->set('santriId', $s->id)->assertOk()->assertSee($t->nomor)
        ->call('pilihTab', 'us')->assertSee('Nilai Ujian Sekolah');

    masukSebagai(pengguna('admin_unit', [unit('SMK', 'smk')]));
    $this->get($url)->assertNotFound();
    masukSebagai(pengguna('ustadz', [$smp]));
    $this->get($url)->assertForbidden();
});

it('membuka transkrip santri dari rombel yang berisi beberapa santri', function () {
    $tmi = unit('TMI', 'tmi');
    $mapel = [mapelRumpun($tmi, RumpunMapel::KepesantrenanTmi, 'NHW')];
    $s = lulusanUji($tmi, [2025 => 6], $mapel, ProgramTmi::Intensif);
    lulusanUji($tmi, [2025 => 6], $mapel, ProgramTmi::Intensif, santriUji($tmi, null, ['nama' => 'Zaid', 'status' => StatusSantri::Lulus]));
    masukSebagai(pengguna('admin_unit', [$tmi]));

    Livewire::withQueryParams(['jalur' => 'pondok_tmi', 'kelas' => KelasSantri::query()->where('santri_id', $s->id)->value('kelas_id'), 'santri' => $s->id])
        ->test(TranskripNilai::class)->assertOk()->assertSee('Zaid')->assertSee('Rata-rata kumulatif');
});
