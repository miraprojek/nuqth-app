<?php

use App\Support\Akademik\BidangPondok;
use App\Support\Dokumen\KopLembaga;
use App\Support\Dokumen\MonogramPdf;
use App\Support\Dokumen\NomorPegawai;
use App\Support\Format\AngkaId;

/* Pembantu cetak rapor/KHS/analitik (D-172, D-174) — murni. */

it('memformat angka dengan koma dan desimal tetap', function () {
    expect(AngkaId::nilai(75.1))->toBe('75,10')
        ->and(AngkaId::nilai(86.9))->toBe('86,90')
        ->and(AngkaId::nilai(1495.61))->toBe('1.495,61')
        ->and(AngkaId::persen(66.7))->toBe('66,7%')
        ->and(AngkaId::persen(65.0))->toBe('65,0%')
        ->and(AngkaId::nilai(null))->toBe('–')
        ->and(AngkaId::persen(null))->toBe('–');
});

it('tidak menggandakan awalan NIY/NIP', function () {
    expect(NomorPegawai::label('NIY-0006'))->toBe('NIY-0006')
        ->and(NomorPegawai::label('NIP. 1980'))->toBe('NIP. 1980')
        ->and(NomorPegawai::label('0006'))->toBe('NIY. 0006')
        ->and(NomorPegawai::label(null))->toBe('');
});

it('melengkapi alamat tanpa mengulang bagian yang sudah tertulis', function () {
    $identitas = ['desa' => 'Gontor', 'kecamatan' => 'Mlarak', 'kabupaten' => 'Kabupaten Ponorogo', 'provinsi' => 'Jawa Timur', 'kode_pos' => '63472'];

    expect(KopLembaga::alamat('Jl. Pesantren No. 1, Desa Gontor, Kec. Mlarak', $identitas))
        ->toBe('Jl. Pesantren No. 1, Desa Gontor, Kec. Mlarak, Kabupaten Ponorogo, Jawa Timur 63472')
        ->and(KopLembaga::alamat(null, []))->toBe('');
});

it('mengelompokkan mapel pondok per bidang; mapel tunggal ikut induknya', function () {
    $grup = BidangPondok::kelompok(array_map(fn (string $n): array => ['nama' => $n], ['Bahasa Arab', 'Al-Mahfudzot', 'Al-Tauhid', 'Bahasa Inggris']));

    expect(array_column($grup, 'id'))->toBe(['Bahasa Arab', 'Dirasah Islamiyah', 'Bahasa Inggris'])
        ->and(array_column($grup[0]['mapel'], 'nama'))->toBe(['Bahasa Arab', 'Al-Mahfudzot'])
        ->and($grup[2]['ar'])->toBe('اللغة الإنجليزية');
});

it('membuat monogram PNG dari nama lembaga', function () {
    $uri = MonogramPdf::dataUri('Pondok Pesantren Darul Nuqth');

    expect($uri)->toStartWith('data:image/png;base64,')
        ->and(getimagesizefromstring((string) base64_decode(substr($uri, 22)))[2])->toBe(IMAGETYPE_PNG);
});
