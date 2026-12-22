{{--
    Strip QR verifikasi dokumen (D-164, D-172): satu kali di kaki halaman terakhir tiap dokumen, di bawah tanda tangan.
    QR dibuat di server (bacon-qr-code, tanpa layanan luar). Domain hanya dicetak bila bukan alamat lokal.
--}}
@props(['kode', 'url' => null, 'bahasa' => 'id'])
@php
    use App\Support\Dokumen\ArabPdf;
    $url ??= route('verifikasi.dokumen', ['kode' => $kode]);
    $gambar = app(\App\Support\Dokumen\DokumenSantri::class)->qr($url, 320, 1);
    $host = (string) parse_url($url, PHP_URL_HOST);
    $lokal = $host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) || preg_match('/\.(test|localhost|local)$/', $host);
    $panduan = [
        'id' => 'Pindai QR untuk memeriksa keaslian dokumen ini.',
        'ar' => 'امسح رمز الاستجابة السريعة للتحقق من صحة هذه الوثيقة.',
        'en' => 'Scan the QR code to verify this document.',
    ];
    $rtl = $bahasa === 'ar';
@endphp
<table class="qr-verif">
    <tr>
        @if ($rtl)
            <td class="kanan">
                <div class="ar-strip" lang="ar" dir="rtl">{{ ArabPdf::tampil($panduan['ar']) }}</div>
                <div class="qr-kode"><span dir="ltr" style="unicode-bidi: isolate;">{{ $kode }}</span>@unless ($lokal) <span class="qr-teks" dir="ltr">· {{ $host }}</span>@endunless</div>
            </td>
            <td class="qr-gambar"><img src="{{ $gambar }}" alt="QR verifikasi"></td>
        @else
            <td class="qr-gambar"><img src="{{ $gambar }}" alt="QR verifikasi"></td>
            <td>
                <div class="qr-kode">{{ $kode }}@unless ($lokal) <span class="qr-teks">· {{ $host }}</span>@endunless</div>
                <div class="qr-teks">{{ $panduan[$bahasa] ?? $panduan['id'] }}</div>
            </td>
        @endif
    </tr>
</table>
