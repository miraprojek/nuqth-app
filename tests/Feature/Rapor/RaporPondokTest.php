<?php

use App\Actions\Akademik\Rapor\SimpanCatatanRapor;
use App\Actions\Rapor\CetakDokumenRapor;
use App\Actions\Rapor\TerbitkanAsts;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\RumpunMapel;
use App\Enums\StatusDokumenVerifikasi;
use App\Models\AuditLog;
use App\Models\BidangStudi;
use App\Models\DokumenVerifikasi;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\Rapor;
use App\Queries\Rapor\DataRaporPondok;
use App\Support\Dokumen\DokumenRapor;
use App\Support\Dokumen\FontArab;
use Illuminate\Validation\ValidationException;

/* Tahap 12D-1 (4/8): Buku Rapor Pondok TMI 3 bahasa + ASTS + KHS dengan QR verifikasi R./ASTS./KHS. */

/** Rombel pondok: dua bidang (Bahasa Arab & Dirasah Islamiyah), nilai Ahmad lengkap, kepribadian & catatan 3 bahasa. */
function bukuUji(): array
{
    $k = khsKelas();
    $arab = BidangStudi::query()->create(['kode' => 'BA', 'nama' => 'Bahasa Arab', 'nama_arab' => 'اللغة العربية', 'nama_inggris' => 'Arabic Language', 'jalur' => 'pondok_tmi', 'urutan' => 1]);
    $dirasah = BidangStudi::query()->create(['kode' => 'DI', 'nama' => 'Dirasah Islamiyah', 'nama_arab' => 'الدراسات الإسلامية', 'nama_inggris' => 'Islamic Studies', 'jalur' => 'pondok_tmi', 'urutan' => 2]);
    Mapel::query()->whereKey($k['mk']->mapel_id)->update(['bidang_studi_id' => $arab->id, 'nama_arab' => 'الإملاء', 'nama_inggris' => 'Arabic Dictation']);
    $fiqh = mapelRumpun($k['j']['tmi'], RumpunMapel::KepesantrenanTmi, 'FQH', ['nama' => 'Al-Fiqh', 'nama_arab' => 'الفقه', 'nama_inggris' => 'Islamic Jurisprudence', 'bidang_studi_id' => $dirasah->id]);
    $mkFiqh = MapelKelas::query()->create(['kelas_id' => $k['j']['biasa']->id, 'mapel_id' => $fiqh->id, 'jam_per_minggu' => 2]);

    isiKhs($k, 0, ['harian' => 70, 'pts' => 67, 'pas' => 72]);
    isiKhs([...$k, 'mk' => $mkFiqh], 0, ['harian' => 60, 'pts' => 59, 'pas' => 64]);
    $k['santri'][0]->forceFill(['nama_arab' => 'أحمد'])->save();

    Rapor::query()->create([
        'santri_id' => $k['santri'][0]->id, 'kelas_id' => $k['j']['biasa']->id, 'unit_id' => $k['j']['tmi']->id, 'tahun_ajaran_id' => $k['j']['biasa']->tahun_ajaran_id,
        'semester' => 1, 'template' => 'diniyah', 'status' => 'draft', 'catatan_wali_kelas' => 'Pertahankan semangat belajar.',
        'kepribadian' => ['akhlak' => 'A', 'kedisiplinan' => 'B', 'kerajinan' => 'A', 'kebersihan' => 'B'],
        'catatan_bahasa' => ['ar' => 'حافظ على همتك', 'en' => 'Keep up the enthusiasm.'],
    ]);

    return [...$k, 'fiqh' => $mkFiqh];
}

function cetakBuku(array $k, array $bagian = CetakDokumenRapor::BAGIAN): array
{
    return jalankan(CetakDokumenRapor::class, Actor::system(), ['kelas_id' => $k['j']['biasa']->id, 'semester' => 1, 'bagian' => $bagian, 'santri_ids' => [$k['santri'][0]->id]])->data;
}

it('menyusun buku rapor pondok per bidang dengan predikat 3 bahasa, terbilang, ASTS, KHS, dan kode R./ASTS./KHS.', function () {
    $k = bukuUji();
    $data = cetakBuku($k);
    $b = $data['buku'][0];

    expect(array_column($b['grup'], 'id'))->toBe(['Bahasa Arab', 'Dirasah Islamiyah'])
        ->and(array_column($b['grup'], 'kode_ar'))->toBe(['أ', 'ب'])
        ->and($b['grup'][1]['en'])->toBe('Islamic Studies');

    // Al-Imla': PH 70, NK tidak dinilai (tanpa absensi) → (70×20 + 67×30 + 72×40)/90 = 69,89.
    $imla = $b['grup'][0]['mapel'][0];
    expect($imla['nilai'])->toBe(69.89)
        ->and($imla['terbilang'])->toBe('Enam puluh sembilan koma delapan sembilan')
        ->and($imla['merah'])->toBeTrue()
        ->and($imla['khs']['sumbangan']['asts'])->toBe(22.33)
        ->and($b['grup'][1]['mapel'][0]['no'])->toBe(2)
        ->and($b['asts']['grup'][0]['mapel'][0]['nilai'])->toBe(67.0)
        ->and($b['asts']['grup'][1]['mapel'][0]['tuntas'])->toBeFalse()
        ->and($b['kepribadian'][0]['nilai_ar'])->toBe('ممتاز')
        ->and($b['catatan']['en'])->toBe('Keep up the enthusiasm.')
        ->and($b['santri']['nama_arab'])->toBe('أحمد')
        ->and($b['draf'])->toBeTrue();

    expect($b['qr']['rapor']['kode'])->toStartWith('R.2026-1.')
        ->and($b['qr']['asts']['kode'])->toStartWith('ASTS.2026-1.')
        ->and($b['qr']['khs']['kode'])->toStartWith('KHS.2026-1.')
        ->and(DokumenVerifikasi::query()->count())->toBe(3)
        ->and(DokumenVerifikasi::query()->where('jenis_dokumen', 'asts')->sole()->final)->toBeFalse();

    // Metadata publik hanya nama tersamar, tanpa nilai.
    expect(DokumenVerifikasi::query()->where('jenis_dokumen', 'khs')->sole()->metadata_publik_json)
        ->toEqual(['lembaga' => (string) pengaturan('pondok.nama', 'Pondok Pesantren'), 'pemilik' => 'Ahmad', 'kelas' => $k['j']['biasa']->nama]);
});

it('merender seluruh bagian buku (ID/AR/EN, ASTS, KHS) menjadi PDF ber-QR', function () {
    $k = bukuUji();
    $data = cetakBuku($k);
    $b = $data['buku'][0];

    $html = view('dokumen.rapor-pondok.buku', ['buku' => $data['buku'], 'bagian' => $data['bagian'], 'pondok' => ['nama' => 'P', 'alamat' => '', 'telepon' => '', 'email' => '', 'kota' => '', 'logo' => null, 'yayasan' => null], 'fontArab' => FontArab::berkas()])->render();

    expect($html)->toContain('BUKU LAPORAN', 'DATA LEMBAGA', 'IDENTITAS SANTRI', 'LAPORAN HASIL BELAJAR SANTRI', 'STUDENT ACADEMIC REPORT',
        'Semester GPA (4.00 scale)', 'ASESMEN SUMATIF TENGAH SEMESTER', 'KARTU HASIL STUDI (KHS)', 'Cara menghitung nilai akhir',
        $b['qr']['rapor']['kode'], $b['qr']['asts']['kode'], $b['qr']['khs']['kode'], 'Arabic Dictation', 'A. BAHASA ARAB', 'DRAF')
        ->and(substr_count($html, 'class="qr-verif"'))->toBe(5) // PAS ID/AR/EN, ASTS, KHS; sampul & identitas tanpa QR
        ->and($html)->not->toContain('NIY. NIY', 'localhost');

    $pdf = app(DokumenRapor::class)->pondok($data['buku'], $data['bagian']);
    expect($pdf)->toStartWith('%PDF')->and(halamanPdf($pdf))->toBe(8);
});

it('≤ 20 mapel satu halaman per bagian; 21–29 mapel dua halaman berimbang dengan satu QR', function (int $jumlah, int $halaman) {
    $b = cetakBuku(bukuUji())['buku'][0];
    $contoh = $b['grup'][0]['mapel'][0];
    $b['grup'] = [[...$b['grup'][0], 'mapel' => array_map(fn (int $no): array => [...$contoh, 'no' => $no], range(1, $jumlah))]];

    foreach (['pas-id', 'pas-ar', 'pas-en', 'khs'] as $bagian) {
        expect(halamanPdf(app(DokumenRapor::class)->pondok([$b], [$bagian])))->toBe($halaman, "{$bagian} {$jumlah} mapel");
    }

    $baris = array_map(fn (array $grup): int => array_sum(array_map(fn (array $g): int => count($g['mapel']), $grup)), DataRaporPondok::halaman($b['grup']));
    expect($baris)->toHaveCount($halaman)->and(array_sum($baris))->toBe($jumlah)->and(min($baris))->toBeGreaterThanOrEqual(8);
})->with([[20, 1], [21, 2], [29, 2]]);

it('kode verifikasi idempoten; nilai berubah → kode baru dan yang lama DIGANTI', function () {
    $k = bukuUji();
    $kode = cetakBuku($k, ['pas-id'])['buku'][0]['qr']['rapor']['kode'];

    expect(cetakBuku($k, ['pas-id'])['buku'][0]['qr']['rapor']['kode'])->toBe($kode);

    isiKhs($k, 0, ['pas' => 90]);
    $baru = cetakBuku($k, ['pas-id'])['buku'][0]['qr']['rapor']['kode'];

    expect($baru)->not->toBe($kode)
        ->and(DokumenVerifikasi::query()->where('kode', $kode)->sole()->status)->toBe(StatusDokumenVerifikasi::Diganti);
});

it('menolak rombel formal dan pengguna tanpa izin cetak; unduhan admin diaudit', function () {
    $k = bukuUji();

    expect(fn () => jalankan(CetakDokumenRapor::class, Actor::system(), ['kelas_id' => $k['j']['formal']->id, 'semester' => 1, 'bagian' => ['pas-id']]))
        ->toThrow(ValidationException::class, 'hanya untuk rombel Pondok TMI');

    $url = route('filament.admin.akademik.rapor-dokumen', ['kelas' => $k['j']['biasa']->id, 'semester' => 1, 'bagian' => 'pas-id,khs', 'santri' => $k['santri'][0]->id]);
    $this->actingAs(pengguna('santri'))->get($url)->assertForbidden();

    $r = $this->actingAs(admin())->get($url);
    $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($r->headers->get('Cache-Control'))->toContain('no-store')
        ->and(AuditLog::query()->where('action', app(CetakDokumenRapor::class)->key())->exists())->toBeTrue();
});

it('wali kelas mengisi kepribadian & catatan AR/EN tanpa menghapus yang tidak dikirim; ASTS diterbitkan R2 sekali', function () {
    $k = bukuUji();
    $kelas = $k['j']['biasa'];
    $rapor = Rapor::query()->sole();

    jalankan(SimpanCatatanRapor::class, Actor::system(), [
        'kelas_id' => $kelas->id, 'semester' => 1, 'santri_id' => $k['santri'][0]->id,
        'catatan_wali_kelas' => 'Baik.', 'kepribadian' => ['akhlak' => 'B', 'bukan_aspek' => 'A'],
    ]);
    expect($rapor->fresh()->kepribadian)->toBe(['akhlak' => 'B'])
        ->and($rapor->fresh()->catatan_bahasa)->toBe(['ar' => 'حافظ على همتك', 'en' => 'Keep up the enthusiasm.']);

    expect(fn () => jalankan(SimpanCatatanRapor::class, Actor::system(), [
        'kelas_id' => $kelas->id, 'semester' => 1, 'santri_id' => $k['santri'][0]->id, 'kepribadian' => ['akhlak' => 'Z'],
    ]))->toThrow(ValidationException::class);

    $hasil = jalankan(TerbitkanAsts::class, Actor::system(), ['kelas_id' => $kelas->id, 'semester' => 1]);
    expect($hasil->data['diterbitkan'])->toBe(2)
        ->and(app(TerbitkanAsts::class)->risk())->toBe(Risk::R2)
        ->and(Rapor::query()->whereNotNull('asts_diterbitkan_pada')->count())->toBe(2)
        ->and(jalankan(TerbitkanAsts::class, Actor::system(), ['kelas_id' => $kelas->id, 'semester' => 1])->data['diterbitkan'])->toBe(0);
});
