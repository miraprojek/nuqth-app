<?php

use App\Actions\Akademik\Rapor\SimpanCatatanRapor;
use App\Actions\Rapor\CetakDokumenRapor;
use App\Agent\Actor;
use App\Enums\KelompokMapel;
use App\Enums\RumpunMapel;
use App\Models\DokumenVerifikasi;
use App\Models\Ekskul;
use App\Models\EkskulAnggota;
use App\Models\MapelKelas;
use App\Models\Rapor;
use App\Models\Silabus;
use App\Models\SilabusButir;
use App\Support\Dokumen\DokumenRapor;
use App\Support\Dokumen\FontArab;
use Illuminate\Validation\ValidationException;

/* Tahap 12D-1 (5/8): Rapor Umum Kurikulum Merdeka SMP/SMA/SMK dengan QR verifikasi R. */

/** Rombel SMK: Umum (PAI), Kejuruan (Konsentrasi), Muatan Lokal (Bahasa Sunda); identitas sekolah, capaian, P5, PKL, ekskul. */
function raporSmkUji(): array
{
    hariUji();
    $j = duaJalurUji();
    $kelas = $j['formal'];
    $kelas->forceFill(['fase' => 'E', 'program_keahlian' => 'Teknik Jaringan Komputer dan Telekomunikasi', 'konsentrasi_keahlian' => 'Teknik Komputer dan Jaringan'])->save();
    $j['smk']->forceFill(['identitas' => ['kode_pos' => '16915', 'desa' => 'Pakansari', 'kecamatan' => 'Cibinong', 'kabupaten' => 'Kabupaten Bogor', 'provinsi' => 'Jawa Barat', 'email' => 'info@smk.test']])->save();
    $s = santriUji($j['smk'], $kelas, ['nama' => 'Wildan Ramadhan', 'agama' => 'Islam', 'status_keluarga' => 'Anak Kandung', 'anak_ke' => 4]);
    $komponen = komponenBawaan($j['smk']->id);
    $mk = [];

    foreach ([['PAI', RumpunMapel::UmumTerintegrasi, 'Pendidikan Agama Islam', []], ['KK', RumpunMapel::KejuruanFormal, 'Konsentrasi Keahlian', []], ['SUN', RumpunMapel::UmumTerintegrasi, 'Bahasa Sunda', ['kelompok' => KelompokMapel::MuatanLokal]]] as [$kode, $rumpun, $nama, $attr]) {
        $mapel = mapelRumpun($j['smk'], $rumpun, $kode, ['nama' => $nama, ...$attr]);
        $mk[$kode] = MapelKelas::query()->create(['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id, 'jam_per_minggu' => 2]);
    }

    $k = ['santri' => [$s], 'komponen' => $komponen];
    isiKhs([...$k, 'mk' => $mk['PAI']], 0, ['harian' => 90, 'tugas' => 88, 'pts' => 89, 'pas' => 90]);
    isiKhs([...$k, 'mk' => $mk['KK']], 0, ['harian' => 60, 'tugas' => 62, 'pts' => 61, 'pas' => 60]);

    Rapor::query()->create([
        'santri_id' => $s->id, 'kelas_id' => $kelas->id, 'unit_id' => $j['smk']->id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id,
        'semester' => 1, 'template' => 'nasional', 'status' => 'draft', 'catatan_wali_kelas' => 'Teruslah membaca.',
        'capaian' => [(string) $mk['PAI']->mapel_id => 'Menunjukkan penguasaan yang sangat baik dalam memahami Al-Qur\'an dan Hadis.'],
        'kokurikuler' => [['judul' => 'Bazar Produk Kreatif Siswa', 'tema' => 'Kewirausahaan', 'deskripsi' => 'Berkembang sangat baik dalam dimensi Kemandirian.']],
        'pkl' => [['mitra' => 'CV Jaringan Data Mandiri', 'lokasi' => 'Bogor', 'bulan' => 4, 'keterangan' => 'Disiplin dan teliti.']],
    ]);
    $ekskul = Ekskul::query()->create(['unit_id' => $j['smk']->id, 'nama' => 'Pramuka', 'bidang' => 'olahraga', 'is_aktif' => true]);
    EkskulAnggota::query()->create(['ekskul_id' => $ekskul->id, 'santri_id' => $s->id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id, 'nilai_ganjil' => 'A', 'deskripsi' => 'Sangat aktif.']);

    return ['j' => $j, 'kelas' => $kelas, 'santri' => $s, 'mk' => $mk];
}

it('menyusun rapor SMK per kelompok Kurikulum Merdeka dengan capaian, P5, ekskul, PKL dan kode R. formal', function () {
    $r = raporSmkUji();
    $data = jalankan(CetakDokumenRapor::class, Actor::system(), ['kelas_id' => $r['kelas']->id, 'semester' => 1, 'bagian' => CetakDokumenRapor::BAGIAN_FORMAL])->data;
    $b = $data['buku'][0];

    expect($data['versi'])->toBe('formal')
        ->and(array_column($b['grup'], 'label'))->toBe(['A. Kelompok Mata Pelajaran Umum', 'B. Kelompok Mata Pelajaran Kejuruan', 'C. Muatan Lokal'])
        ->and($b['grup'][0]['mapel'][0]['capaian'])->toStartWith('Menunjukkan penguasaan yang sangat baik')
        ->and($b['grup'][1]['mapel'][0]['merah'])->toBeTrue()
        ->and($b['grup'][1]['mapel'][0]['capaian'])->toContain('Perlu peningkatan')
        ->and($b['grup'][2]['mapel'][0]['capaian'])->toBe('–')
        ->and($b['jenjang'])->toBe(['SEKOLAH MENENGAH KEJURUAN', 'SMK'])
        ->and($b['ekskul'][0])->toBe(['nama' => 'Pramuka', 'predikat' => 'Sangat Baik', 'keterangan' => 'Sangat aktif.'])
        ->and($b['pkl'][0]['mitra'])->toBe('CV Jaringan Data Mandiri')
        ->and($b['peserta']['agama'])->toBe('Islam')
        ->and($b['peserta'])->not->toHaveKey('nik')
        ->and($b['sekolah']['kabupaten'])->toBe('Kabupaten Bogor')
        ->and($b['qr']['rapor']['kode'])->toStartWith('R.2026-1.')
        ->and(DokumenVerifikasi::query()->sole()->jenis_dokumen->value)->toBe('rapor_formal');

    $html = view('dokumen.rapor-formal.buku', ['buku' => $data['buku'], 'bagian' => $data['bagian'], 'pondok' => ['nama' => 'P', 'alamat' => '', 'telepon' => '', 'email' => '', 'kota' => '', 'logo' => null, 'yayasan' => null], 'fontArab' => FontArab::berkas()])->render();

    expect($html)->toContain('HASIL BELAJAR PESERTA DIDIK', 'Program Keahlian', 'Teknik Komputer dan Jaringan', 'IDENTITAS SEKOLAH', 'Pakansari',
        'IDENTITAS PESERTA DIDIK', 'Anak Kandung', 'Capaian Kompetensi', 'Kokurikuler', 'Bazar Produk Kreatif Siswa', 'Praktik Kerja Lapangan',
        'Tanggapan Orang Tua/Wali Peserta Didik', $b['qr']['rapor']['kode'])
        ->and(substr_count($html, 'class="qr-verif"'))->toBe(1)
        ->and(halamanPdf(app(DokumenRapor::class)->formal($data['buku'], $data['bagian'])))->toBe(4);
});

it('capaian memakai materi silabus: yang dikuasai dan yang perlu dikuatkan; isian wali kelas tetap utama', function () {
    $r = raporSmkUji();
    $ta = $r['kelas']->tahunAjaran->nama;

    foreach (['PAI', 'KK'] as $kode) {
        $silabus = Silabus::query()->create(['unit_id' => $r['j']['smk']->id, 'mapel_id' => $r['mk'][$kode]->mapel_id, 'tahun_ajaran' => $ta, 'jalur' => 'formal', 'tingkat' => $r['kelas']->tingkat, 'tingkat_akhir' => $r['kelas']->tingkat]);

        foreach (['Topologi jaringan', 'HTML dasar'] as $i => $materi) {
            SilabusButir::query()->create(['silabus_id' => $silabus->id, 'urutan' => $i + 1, 'materi' => $materi]);
        }
    }

    $grup = jalankan(CetakDokumenRapor::class, Actor::system(), ['kelas_id' => $r['kelas']->id, 'semester' => 1, 'bagian' => ['hasil-belajar']])->data['buku'][0]['grup'];

    expect($grup[0]['mapel'][0]['capaian'])->toStartWith('Menunjukkan penguasaan yang sangat baik dalam memahami')
        ->and($grup[1]['mapel'][0]['capaian'])->toBe('Perlu peningkatan pada materi HTML dasar; mulai memahami materi topologi jaringan.');
});

it('rapor SMP tanpa PKL & program keahlian; bagian pondok ditolak untuk rombel formal; unduhan admin lewat rute dokumen', function () {
    $r = raporSmkUji();
    $r['j']['smk']->forceFill(['jenjang' => 'smp'])->save();
    $b = jalankan(CetakDokumenRapor::class, Actor::system(), ['kelas_id' => $r['kelas']->id, 'semester' => 1, 'bagian' => ['hasil-belajar']])->data['buku'][0];

    expect($b['smk'])->toBeFalse()->and($b['pkl'])->toBe([])->and($b['jenjang'][1])->toBe('SMP');

    $html = view('dokumen.rapor-formal.buku', ['buku' => [[...$b, 'qr' => ['rapor' => ['kode' => 'R.X', 'url' => 'http://x']]]], 'bagian' => ['sampul', 'hasil-belajar'], 'pondok' => ['nama' => 'P', 'alamat' => '', 'telepon' => '', 'email' => '', 'kota' => '', 'logo' => null, 'yayasan' => null], 'fontArab' => FontArab::berkas()])->render();
    expect($html)->not->toContain('Praktik Kerja Lapangan')->not->toContain('Program Keahlian');

    $this->actingAs(admin())->get(route('filament.admin.akademik.rapor-dokumen', ['kelas' => $r['kelas']->id, 'semester' => 1]))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs(admin())->get(route('filament.admin.akademik.rapor-dokumen', ['kelas' => $r['kelas']->id, 'semester' => 1, 'bagian' => 'pas-ar']))
        ->assertStatus(422);
});

it('wali kelas mengisi capaian, kokurikuler & PKL lewat SimpanCatatanRapor tanpa menghapus kolom lain', function () {
    $r = raporSmkUji();
    $kk = (string) $r['mk']['KK']->mapel_id;

    jalankan(SimpanCatatanRapor::class, Actor::system(), [
        'kelas_id' => $r['kelas']->id, 'semester' => 1, 'santri_id' => $r['santri']->id, 'catatan_wali_kelas' => 'Tetap semangat.',
        'capaian' => [$kk => 'Perlu peningkatan dalam administrasi server.', '999' => ''],
        'pkl' => [['mitra' => 'PT Net', 'lokasi' => 'Cibinong', 'bulan' => 3, 'keterangan' => 'Baik', 'nik' => '3201']],
    ]);

    $rapor = Rapor::query()->sole();
    expect($rapor->capaian)->toBe([$kk => 'Perlu peningkatan dalam administrasi server.'])
        ->and($rapor->pkl)->toEqual([['mitra' => 'PT Net', 'lokasi' => 'Cibinong', 'bulan' => 3, 'keterangan' => 'Baik']])
        ->and($rapor->kokurikuler[0]['judul'])->toBe('Bazar Produk Kreatif Siswa');

    expect(fn () => jalankan(SimpanCatatanRapor::class, Actor::system(), [
        'kelas_id' => $r['kelas']->id, 'semester' => 1, 'santri_id' => $r['santri']->id, 'kokurikuler' => [['tema' => 'tanpa judul']],
    ]))->toThrow(ValidationException::class);
});
