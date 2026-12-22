{{-- Pas foto 3×4 (27×36 mm) dari FotoSantriPdf; bingkai kosong berlabel bila foto belum ada. --}}
@props(['src' => null, 'arab' => false])
<table class="foto"><tr><td>
    @if ($src)
        <img src="{{ $src }}" alt="Pas foto">
    @else
        Pas foto 3×4
        @if ($arab) <div class="ar-kecil" lang="ar" dir="rtl">{{ \App\Support\Dokumen\ArabPdf::tampil('صورة صاحب الشهادة', 12) }}</div> @endif
    @endif
</td></tr></table>
