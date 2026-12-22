{{--
    Strip QR verifikasi dokumen (D-164, docs/STANDAR-PDF.md): satu kali di kaki halaman terakhir tiap dokumen, di bawah tanda tangan.
    QR dibuat di server (bacon-qr-code, tanpa layanan luar). Alamat URL tidak dicetak; isinya hanya ada di dalam QR.
--}}
@props(['kode', 'url' => null, 'bahasa' => 'id'])
@php
    use App\Support\Dokumen\ArabPdf;
    $url ??= route('verifikasi.dokumen', ['kode' => $kode]);
    $gambar = app(\App\Support\Dokumen\DokumenSantri::class)->qr($url, 320, 1);
    $panduan = [
        'id' => 'Pindai QR untuk verifikasi keaslian dokumen ini di situs resmi lembaga',
        'ar' => 'امسح رمز الاستجابة السريعة للتحقق من صحة هذه الوثيقة في الموقع الرسمي للمؤسسة',
        'en' => 'Scan the QR code to verify this document on the institution\'s official website',
    ];
@endphp
<table class="qr-verif">
    <tr>
        <td class="qr-gambar"><img src="{{ $gambar }}" alt="QR verifikasi"></td>
        <td style="text-align: left">
            @if ($bahasa === 'ar')
                <div class="ar-strip" lang="ar" dir="rtl" style="text-align: left">{{ ArabPdf::tampil($panduan['ar']) }}</div>
            @else
                <div class="qr-teks">{{ $panduan[$bahasa] ?? $panduan['id'] }}</div>
            @endif
            <div class="qr-kode" dir="ltr">{{ $kode }}</div>
        </td>
        <td class="qr-lencana-sel"><span class="qr-lencana">✓ TERVERIFIKASI DIGITAL</span></td>
    </tr>
</table>
