{{-- Kop surat dokumen akademik 12D-1: logo kiri, nama lembaga, alamat lengkap, garis ganda Zamrud + Kuningan. --}}
@props(['logo' => null, 'nama', 'atas' => null, 'arab' => null, 'npsn' => null, 'alamat' => '', 'kontak' => '', 'bismillah' => false])
@php use App\Support\Dokumen\ArabPdf; @endphp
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
            <div class="kop-an-ket">{{ $alamat }}@if ($kontak || $npsn)<br>{{ collect([$npsn ? 'NPSN '.$npsn : null, $kontak])->filter()->implode(' · ') }}@endif</div>
        </td>
        <td class="kop-an-logo"></td>
    </tr>
</table>
<div class="kop-an-garis"></div>
