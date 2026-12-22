{{--
    QR verifikasi dokumen (Tahap 12D-1, D-164) — wajib di setiap PDF 12D-1. QR dibuat di server (bacon-qr-code, tanpa layanan luar),
    kode dicetak JetBrains Mono, panduan pindai tiga bahasa. Butuh gaya `table.qr-verif`, `.qr-kode`, `.qr-teks` dari _gaya-akademik.
--}}
@props(['kode', 'url' => null, 'bahasa' => 'id', 'lebar' => null])
@php
    $url ??= route('verifikasi.dokumen', ['kode' => $kode]);
    $gambar = app(\App\Support\Dokumen\DokumenSantri::class)->qr($url, 320, 2);
    $panduan = [
        'id' => 'Pindai QR untuk memeriksa keaslian dokumen ini di situs resmi lembaga.',
        'ar' => 'امسح رمز QR للتحقق من صحة هذه الوثيقة عبر الموقع الرسمي للمؤسسة.',
        'en' => 'Scan the QR code to verify the authenticity of this document on the institution’s official site.',
    ];
@endphp
<table class="qr-verif" @if ($lebar) style="width: {{ $lebar }}" @endif @if ($bahasa === 'ar') dir="rtl" @endif>
    <tr>
        <td style="width: 24mm"><img src="{{ $gambar }}" alt="QR verifikasi"></td>
        <td @if ($bahasa === 'ar') style="text-align: right" @endif>
            <div class="qr-kode" dir="ltr">{{ $kode }}</div>
            @if ($bahasa === 'ar')
                <div class="ar-kecil" lang="ar">{{ \App\Support\Dokumen\ArabPdf::tampil($panduan['ar'], $lebar ? 30 : 48) }}</div>
            @else
                <div class="qr-teks">{{ $panduan[$bahasa] ?? $panduan['id'] }}</div>
            @endif
            <div class="qr-teks" dir="ltr">{{ preg_replace('#^https?://#', '', $url) }}</div>
        </td>
    </tr>
</table>
