{{-- Data Lembaga (بيانات المعهد). --}}
@php
    use App\Support\Dokumen\ArabPdf;
    $L = $b['lembaga'];
    $baris = [
        ['Nama Pesantren', $L['nama']],
        ['Nama (Arab)', $L['nama_arab'], true],
        ['Nama (Inggris)', $L['nama_inggris']],
        ['NPSN / NSM', $L['npsn']],
        ['Alamat', $L['alamat']],
        ['Kota', $L['kota']],
        ['Telepon', $L['telepon']],
        ['Email', $L['email']],
        ['Website', $L['website']],
        [$L['jabatan'].' / Kepala', $L['mudir']['nama']],
        ['NIP / NIY', $L['mudir']['niy']],
    ];
@endphp
@include('dokumen.rapor-pondok._kop')
<div class="judul">DATA LEMBAGA</div>
<div class="ar tengah" lang="ar" dir="rtl">{{ ArabPdf::tampil('بيانات المعهد') }}</div>
<table class="daftar">
    @foreach ($baris as $i => $r)
        <tr>
            <td class="no">{{ $i + 1 }}.</td><td class="l">{{ $r[0] }}</td><td class="t">:</td>
            <td @if (($r[2] ?? false) && $r[1]) class="ar-kecil" lang="ar" dir="rtl" style="text-align: left" @endif>{{ ($r[2] ?? false) && $r[1] ? ArabPdf::tampil($r[1]) : ($r[1] ?: '-') }}</td>
        </tr>
    @endforeach
</table>
<div class="qr-bawah"><x-pdf.qr-verifikasi :kode="$b['qr']['rapor']['kode']" :url="$b['qr']['rapor']['url']" /></div>
