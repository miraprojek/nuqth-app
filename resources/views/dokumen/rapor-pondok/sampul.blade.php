{{-- Sampul Buku Laporan Hasil Belajar Santri (3 bahasa). --}}
@php
    use App\Support\Dokumen\ArabPdf;
    $L = $b['lembaga'];
    $S = $b['santri'];
@endphp
<div class="sampul">
    <div class="bismillah ar" lang="ar" dir="rtl">{{ ArabPdf::tampil('بسم الله الرحمن الرحيم') }}</div>
    <div class="judul-besar">BUKU LAPORAN<br>HASIL BELAJAR SANTRI</div>
    <div class="ar" lang="ar" dir="rtl" style="font-size: 20pt">{{ ArabPdf::tampil('دفتر التقرير الدراسي') }}</div>
    <div class="miring" style="font-size: 10pt">Student Academic Report Book</div>
    <div style="margin: 4mm 0 10mm">{{ $b['jenjang_label'] ?? '' }}</div>
    <div class="kecil">Nama Santri</div>
    <table class="isian">
        <tr><td><strong>{{ $S['nama'] }}</strong></td></tr>
        @if ($S['nama_arab'])
            <tr><td class="ar" lang="ar" dir="rtl" style="text-align: center">{{ ArabPdf::tampil($S['nama_arab']) }}</td></tr>
        @endif
    </table>
    <div class="kecil" style="margin-top: 2mm">NIS / NISN</div>
    <table class="isian"><tr><td><strong class="nq-angka">{{ $S['nis'] }} / {{ $S['nisn'] ?? '–' }}</strong></td></tr></table>
    <div style="margin-top: 16mm"><strong style="font-size: 11pt">{{ $L['nama'] }}</strong></div>
    @if ($L['nama_arab'])
        <div class="ar" lang="ar" dir="rtl">{{ ArabPdf::tampil($L['nama_arab']) }}</div>
    @endif
    <div class="kecil">{{ $L['alamat'] }}</div>
    <div style="margin: 14mm auto 0; width: 120mm">
        <x-pdf.qr-verifikasi :kode="$b['qr']['rapor']['kode']" :url="$b['qr']['rapor']['url']" lebar="120mm" />
    </div>
</div>
