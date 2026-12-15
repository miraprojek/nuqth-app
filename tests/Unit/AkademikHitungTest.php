<?php

use App\Support\Akademik\AnalisisButir;
use App\Support\Akademik\HitungNilai;
use App\Support\Akademik\Rumus;
use App\Support\Akademik\SkorJawaban;
use App\Support\Akademik\TeksSoal;
use App\Support\Dokumen\ArabPdf;

/*
| Unit test kalkulasi akademik murni (tanpa DB): bobot nilai, predikat, ketuntasan, remedial,
| peringkat, analisis butir, rumus → MathML, teks soal Arab, dan pembentuk huruf Arab untuk PDF.
*/

describe('HitungNilai', function () {
    it('menghitung nilai akhir berbobot hanya dari komponen yang berlaku', function () {
        $hasil = HitungNilai::akhir(['harian' => 80, 'pts' => 70, 'pas' => 90], ['harian' => 20, 'pts' => 30, 'pas' => 50]);

        // (80×20 + 70×30 + 90×50) / 100 = 82
        expect($hasil)->toBe(['akhir' => 82.0, 'lengkap' => true, 'terisi' => 3, 'wajib' => 3]);
    });

    it('menormalkan bobot bila sebagian komponen belum diisi dan menandai belum lengkap', function () {
        $hasil = HitungNilai::akhir(['harian' => 80, 'pts' => null, 'pas' => ''], ['harian' => 20, 'pts' => 30, 'pas' => 50]);

        expect($hasil['akhir'])->toBe(80.0)->and($hasil['lengkap'])->toBeFalse()->and($hasil['terisi'])->toBe(1);
        expect(HitungNilai::akhir([], ['harian' => 20])['akhir'])->toBeNull();
    });

    it('membulatkan 2 desimal setengah ke atas tanpa galat pecahan biner', function () {
        // (85,55×1 + 85,56×1)/2 = 85,555 → 85,56
        expect(HitungNilai::akhir(['a' => 85.55, 'b' => 85.56], ['a' => 1, 'b' => 1])['akhir'])->toBe(85.56)
            ->and(HitungNilai::bulat(1.005))->toBe(1.01)
            ->and(HitungNilai::bulat(69.995))->toBe(70.0);
    });

    it('memilih predikat dari ambang tertinggi dan menilai ketuntasan terhadap KKM', function () {
        $tabel = [
            ['min' => 0, 'kode' => 'D', 'label' => 'Kurang'],
            ['min' => 90, 'kode' => 'A', 'label' => 'Sangat baik'],
            ['min' => 75, 'kode' => 'B', 'label' => 'Baik'],
        ];

        expect(HitungNilai::predikat(90.0, $tabel)['kode'])->toBe('A')
            ->and(HitungNilai::predikat(89.99, $tabel)['kode'])->toBe('B')
            ->and(HitungNilai::predikat(10.0, $tabel)['kode'])->toBe('D')
            ->and(HitungNilai::predikat(null, $tabel))->toBeNull()
            ->and(HitungNilai::tuntas(70.0, 70))->toBeTrue()
            ->and(HitungNilai::tuntas(69.99, 70))->toBeFalse()
            ->and(HitungNilai::tuntas(null, 70))->toBeNull();
    });

    it('remedial dibatasi KKM dan tidak pernah menurunkan nilai awal (D-056)', function () {
        expect(HitungNilai::setelahRemedial(60, 95, 75))->toBe(75.0)
            ->and(HitungNilai::setelahRemedial(60, 68, 75))->toBe(68.0)
            ->and(HitungNilai::setelahRemedial(72, 50, 75))->toBe(72.0);
    });

    it('memberi peringkat bersama untuk nilai sama dan melompati urutan berikutnya', function () {
        expect(HitungNilai::peringkat(['a' => 90.0, 'b' => 85.0, 'c' => 90.0, 'd' => null, 'e' => 70.0]))
            ->toBe(['a' => 1, 'b' => 3, 'c' => 1, 'd' => null, 'e' => 4]);
    });
});

describe('AnalisisButir', function () {
    it('menghitung kesukaran, daya beda 27% atas-bawah, dan pengecoh yang tidak berfungsi', function () {
        // 10 peserta: soal 1 dijawab benar oleh 6 teratas; soal 2 benar oleh semua.
        $skor = [];
        $pilihan = [];

        for ($i = 1; $i <= 10; $i++) {
            $skor[$i] = [1 => $i <= 6 ? 1.0 : 0.0, 2 => 1.0, 3 => $i <= 3 ? 0.0 : 0.5];
            $pilihan[$i] = [1 => $i <= 6 ? 'A' : 'B'];
        }

        $hasil = AnalisisButir::hitung($skor, $pilihan, [
            1 => ['kunci' => 'A', 'opsi' => ['A', 'B', 'C']],
            2 => [],
            3 => [],
        ]);

        expect($hasil['peserta'])->toBe(10)
            ->and($hasil['butir'][1]['p'])->toBe(0.6)
            ->and($hasil['butir'][1]['kesukaran'])->toBe('sedang')
            ->and($hasil['butir'][1]['d'])->toBe(1.0)
            ->and($hasil['butir'][1]['daya_beda'])->toBe('sangat_baik')
            ->and($hasil['butir'][1]['pengecoh']['B'])->toBe(['proporsi' => 0.4, 'berfungsi' => true])
            ->and($hasil['butir'][1]['pengecoh']['C'])->toBe(['proporsi' => 0.0, 'berfungsi' => false])
            ->and($hasil['butir'][2]['kesukaran'])->toBe('mudah')
            ->and($hasil['butir'][2]['daya_beda'])->toBe('buruk');
    });

    it('belum menghitung daya beda untuk peserta kurang dari 4', function () {
        $hasil = AnalisisButir::hitung([1 => [9 => 1.0], 2 => [9 => 0.0]], [], [9 => []]);

        expect($hasil['butir'][9]['d'])->toBeNull()->and($hasil['butir'][9]['daya_beda'])->toBe('belum')
            ->and(AnalisisButir::kesukaran(0.2))->toBe('sukar');
    });
});

describe('Rumus & TeksSoal', function () {
    it('mengubah subset LaTeX menjadi MathML yang aman', function () {
        $mathml = Rumus::keMathml('\\frac{1}{8} \\times x^2');

        expect($mathml)->toStartWith('<math')
            ->toContain('<mfrac>')
            ->toContain('<msup>')
            ->toContain('×');

        expect(Rumus::keMathml('<script>alert(1)</script>'))->not->toContain('<script>');
    });

    it('menandai teks soal Arab sebagai RTL dan me-render rumus di antara $…$', function () {
        expect(TeksSoal::arah('ما هو الفعل؟'))->toBe('rtl')
            ->and(TeksSoal::arah('Hitunglah luas'))->toBe('auto')
            ->and(TeksSoal::adaArab('Arti كتاب adalah'))->toBeTrue()
            ->and(TeksSoal::dominanArab('Arti كتاب adalah buku tulis'))->toBeFalse();

        $html = (string) TeksSoal::html('Nilai $\\sqrt{16}$ adalah <b>?</b>');
        expect($html)->toContain('<msqrt>')->not->toContain('<b>');
    });
});

describe('SkorJawaban', function () {
    it('menormalkan isian Arab: harakat, tatwil, dan variasi alif diabaikan', function () {
        expect(SkorJawaban::normal('  الْكِتَـــابُ '))->toBe(SkorJawaban::normal('الكتاب'))
            ->and(SkorJawaban::normal('أحمد'))->toBe(SkorJawaban::normal('احمد'))
            ->and(SkorJawaban::normal('  Buku   Tulis '))->toBe('buku tulis');
    });
});

describe('ArabPdf', function () {
    it('membentuk huruf Arab sambung dan mengubah angka ke angka Arab-Hindi', function () {
        $bentuk = ArabPdf::bentuk('كتب');

        // Huruf sambung memakai bentuk presentasi (U+FE70–U+FEFF), bukan huruf dasar.
        expect($bentuk)->not->toBe('كتب')
            ->and(preg_match('/[\x{FE70}-\x{FEFF}]/u', $bentuk))->toBe(1)
            ->and(ArabPdf::angkaArab('85.5'))->toBe('٨٥٫٥');
    });

    it('memecah teks Arab panjang menjadi baris tanpa memotong kata', function () {
        $baris = ArabPdf::pecah('طلب العلم فريضة على كل مسلم ومسلمة', 12);

        expect($baris)->toBeArray()->and(count($baris))->toBeGreaterThan(1);

        foreach ($baris as $b) {
            expect(mb_strlen($b))->toBeLessThanOrEqual(14);
        }
    });
});
