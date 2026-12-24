{{-- Kop surat dokumen akademik 12D-1: logo kiri, yayasan, nama lembaga, lalu alamat + kontak satu baris, ditutup garis ganda (docs/STANDAR-PDF.md). Surat resmi (12G-2) menambah subjudul, identitas izin, dan logo kanan. --}}
@props(['logo' => null, 'nama', 'atas' => null, 'arab' => null, 'npsn' => null, 'alamat' => '', 'kontak' => '', 'bismillah' => false, 'subjudul' => null, 'identitas' => null, 'logoKanan' => null])
@php
    use App\Support\Dokumen\ArabPdf;
    $ket = implode(' · ', array_filter([$alamat, $npsn ? 'NPSN '.$npsn : null, $kontak]));
    // Teks dikecilkan (paling kecil 5,6 pt) supaya tetap satu baris; yang lebih panjang lagi dibungkus.
    $pt = max(5.6, min(7.6, round(715 / max(1, mb_strlen($ket)), 1)));
@endphp
@if ($bismillah)
    <div class="ar tengah kop-basmalah" lang="ar" dir="rtl">{{ ArabPdf::tampil('بسم الله الرحمن الرحيم') }}</div>
@endif
<table class="kop-an">
    <tr>
        <td class="kop-an-logo"><x-pdf.logo :src="$logo" :nama="$nama" :mm="18" /></td>
        <td class="kop-an-teks">
            @if ($atas) <div class="kop-an-atas">{{ $atas }}</div> @endif
            @if ($arab) <div class="kop-an-arab" lang="ar" dir="rtl">{{ ArabPdf::tampil($arab) }}</div> @endif
            <div class="kop-an-nama">{{ $nama }}</div>
            @if ($subjudul) <div class="kop-an-ket" style="font-size: 8pt">{{ $subjudul }}</div> @endif
            @if ($identitas) <div class="kop-an-ket" style="font-size: 7.2pt">{{ $identitas }}</div> @endif
            <div class="kop-an-ket" style="font-size: {{ $pt }}pt">{{ $ket }}</div>
        </td>
        <td class="kop-an-logo">@if ($logoKanan)<x-pdf.logo :src="$logoKanan" :nama="$nama" :mm="18" />@endif</td>
    </tr>
</table>
<div class="kop-an-garis"></div>
