{{-- Identitas Santri (بيانات الطالب) + pas foto 3×4 + tanda tangan Mudir. --}}
@php
    use App\Support\Dokumen\ArabPdf;
    $S = $b['santri'];
    $baris = [
        ['Nama Lengkap', $S['nama']],
        ['Nama (Arab)', $S['nama_arab'], true],
        ['NIS', $S['nis']],
        ['NISN', $S['nisn']],
        ['Tempat, Tanggal Lahir', trim(($S['tempat_lahir'] ?? '').', '.($S['tanggal_lahir'] ?? ''), ', ')],
        ['Jenis Kelamin', $S['jk']['id']],
        ['Tahun Masuk', $S['tahun_masuk']],
        ['Kelas Saat Ini', $b['kelas']['nama']],
        ['Nama Ayah', $S['ayah']],
        ['Nama Ibu', $S['ibu']],
        ['Alamat', $S['alamat']],
    ];
@endphp
@include('dokumen.rapor-pondok._kop')
<div class="judul">IDENTITAS SANTRI</div>
<div class="ar tengah" lang="ar" dir="rtl">{{ ArabPdf::tampil('بيانات الطالب') }}</div>
<table class="daftar">
    @foreach ($baris as $i => $r)
        <tr>
            <td class="no">{{ $i + 1 }}.</td><td class="l">{{ $r[0] }}</td><td class="t">:</td>
            <td @if (($r[2] ?? false) && $r[1]) class="ar-kecil" lang="ar" dir="rtl" style="text-align: left" @endif>{{ ($r[2] ?? false) && $r[1] ? ArabPdf::tampil($r[1]) : ($r[1] ?: '-') }}</td>
        </tr>
    @endforeach
</table>
<table class="ttd-rp">
    <tr>
        <td><table style="margin: 0 auto"><tr><td class="foto">@if ($S['foto'])<img src="{{ $S['foto'] }}" alt="">@else Pas foto<br>3 × 4 @endif</td></tr></table></td>
        <td>{{ $b['tanggal']['id'] }}<br>{{ $b['lembaga']['jabatan'] }},<div class="ruang"></div>
            <span class="tebal-garis">{{ $b['mudir']['nama'] ?? '...................................' }}</span><br>
            @if ($b['mudir']['niy']) NIY. {{ $b['mudir']['niy'] }} @endif
        </td>
    </tr>
</table>
<div class="qr-bawah"><x-pdf.qr-verifikasi :kode="$b['qr']['rapor']['kode']" :url="$b['qr']['rapor']['url']" /></div>
