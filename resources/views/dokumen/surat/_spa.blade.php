@php
    use App\Support\Dokumen\ArabPdf;
    $p = $i['penerima'];
    $ttd = $d['penandatangan'];
@endphp
<div class="ar tengah" lang="ar" dir="rtl" style="line-height: .9">{{ ArabPdf::tampil('بسم الله الرحمن الرحيم') }}</div>
<div class="judul-garis">SURAT PENGANGKATAN DAN PEMBERIAN AMANAH</div>
<div class="nomor-surat">Nomor: {{ $nomor }}</div>
<p>Pada hari ini, {{ $i['hari'] }}, tanggal {{ $d['tanggal']['masehi'] }} M, bertepatan dengan {{ $d['tanggal']['hijriah'] }}, di {{ $d['kop']['kota'] }}, yang bertanda tangan di bawah ini:</p>
<table class="data">
    <tr><td class="l">Nama</td><td class="t">:</td><td><strong>{{ $ttd['nama'] }}</strong></td></tr>
    <tr><td class="l">Jabatan</td><td class="t">:</td><td>{{ $ttd['jabatan'] }}</td></tr>
    <tr><td class="l">Lembaga</td><td class="t">:</td><td>{{ $d['kop']['lembaga'] }}</td></tr>
    <tr><td class="l">Alamat</td><td class="t">:</td><td>{{ $d['kop']['alamat'] ?: '–' }}</td></tr>
</table>
<p>selanjutnya disebut <strong>PIHAK PERTAMA</strong>, mengangkat dan memberi amanah kepada:</p>
<table class="data">
    <tr><td class="l">Nama</td><td class="t">:</td><td><strong>{{ $p['nama'] }}</strong></td></tr>
    <tr><td class="l">Konsulat/Asal Daerah</td><td class="t">:</td><td>{{ $p['asal'] ?: '................................................' }}</td></tr>
    <tr><td class="l">Amanah/Jabatan</td><td class="t">:</td><td><strong>{{ $p['amanah'] ?: '–' }}</strong></td></tr>
    <tr><td class="l">Unsur/Divisi</td><td class="t">:</td><td>{{ $p['divisi'] ?: '–' }}</td></tr>
    <tr><td class="l">Tempat Pengabdian</td><td class="t">:</td><td>{{ $p['tempat'] }}</td></tr>
</table>
<p>selanjutnya disebut <strong>PIHAK KEDUA</strong>. Amanah ini berdasarkan Surat Keputusan Nomor {{ $i['sk']['nomor'] }}@if ($i['sk']['tanggal']) tanggal {{ $i['sk']['tanggal']['masehi'] }} M / {{ $i['sk']['tanggal']['hijriah'] }}@endif tentang {{ $i['sk']['tentang'] }}, dengan ketentuan sebagai berikut.</p>
@foreach ($i['pasal'] as $n => $s)
    <div class="utuh"><div class="pasal">Pasal {{ $n + 1 }}<br>{{ $s['judul'] }}</div><p>{!! nl2br(e($s['isi'])) !!}</p></div>
@endforeach
<div class="utuh" style="margin-top: 3mm">
    <x-pdf.ttd :kolom="[['jabatan' => 'PIHAK PERTAMA', 'nama' => $ttd['nama'], 'nomor' => $ttd['nomor']], ['jabatan' => 'PIHAK KEDUA', 'nama' => $p['nama']]]" />
    @if ($i['saksi'] !== [])
        <div class="tengah" style="margin-top: 1mm">Saksi-saksi</div>
        <x-pdf.ttd :kolom="$i['saksi']" />
    @endif
    @if ($qr)<x-pdf.qr-verifikasi :kode="$qr['kode']" :url="$qr['url']" />@endif
</div>
