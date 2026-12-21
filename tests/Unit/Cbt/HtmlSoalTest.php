<?php

use App\Support\Cbt\HtmlSoal;

it('membuang skrip, atribut berbahaya, dan gambar yang bukan milik bank', function () {
    $html = HtmlSoal::bersih('<p onclick="x()" style="color:red">Halo <strong>dunia</strong></p><script>alert(1)</script><a href="javascript:x">tautan</a><img src="https://jahat.test/a.png" data-id="7" alt="Peta" onerror="x()"><img data-id="8"><iframe src="x"></iframe>', [7]);

    expect($html)->toContain('<strong>dunia</strong>')->toContain('tautan')->toContain('<img data-id="7" alt="Peta">')
        ->not->toContain('onclick')->not->toContain('style')->not->toContain('script')->not->toContain('alert')->not->toContain('javascript')
        ->not->toContain('jahat.test')->not->toContain('data-id="8"')->not->toContain('iframe')->not->toContain('onerror');
});

it('teks Arab tampil RTL dengan lang ar, teks bolak-balik utuh', function () {
    $html = HtmlSoal::dariTeks("ما هو <الإسلام>؟\nbaris dua");
    expect(HtmlSoal::keTeks($html))->toBe("ما هو <الإسلام>؟\nbaris dua")
        ->and((string) HtmlSoal::tampil('<p>مَا هِيَ أَرْكَانُ الْإِسْلَامِ؟</p><p>Sebutkan!</p>'))->toContain('dir="rtl"')->toContain('lang="ar"')->toContain('<p dir="auto">Sebutkan!</p>')
        ->and((string) HtmlSoal::tampil('<p>Latin</p>', 'rtl'))->toContain('<p dir="rtl">Latin</p>')
        ->and(HtmlSoal::kosong('<p> <br></p>'))->toBeTrue()
        ->and(HtmlSoal::kosong('<p><img data-id="1" alt=""></p>'))->toBeFalse();
});
