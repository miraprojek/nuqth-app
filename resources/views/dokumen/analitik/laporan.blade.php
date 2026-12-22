{{-- Laporan Analitik Hasil Belajar lembaga (Tahap 12D-1) + QR ANL.: halaman 1 ringkasan & grafik, halaman 2 peringatan dini & pengesahan. --}}
@php
    use App\Support\Dokumen\NomorPegawai;
    use App\Support\Format\AngkaId;
    use App\Support\Grafik\GrafikSvg as G;
    $L = $laporan; $K = $L['kpi'];
    $f = fn (?float $v): string => AngkaId::nilai($v);
    $kkm = fn (?float $v): string => AngkaId::nilai($v, $v !== null && floor($v) != $v ? 2 : 0);
    // Daftar EWS dibatasi agar laporan tetap dua halaman; yang terberat sudah di atas, daftar penuh ada di halaman web.
    $batas = 22;
    $ews = array_slice($L['ews'], 0, $batas);
    $lain = count($L['ews']) - count($ews);
@endphp
<html>
<head><meta charset="utf-8"><title>Laporan Analitik</title>@include('dokumen._gaya-akademik')@include('dokumen.analitik._gaya')</head>
<body class="padat">
@include('dokumen._layout-bingkai')
<x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$seluruh ? $kop['yayasan'] : $kop['unit']" :atas="$seluruh ? null : $kop['yayasan']" :npsn="$seluruh ? null : $kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
<div class="judul">LAPORAN ANALITIK HASIL BELAJAR</div>
<div class="subjudul">{{ $seluruh ? ucwords($cakupan).' · '.$lembaga : $cakupan.' · '.($jalur === 'pondok_tmi' ? 'Jalur Pondok TMI' : 'Jalur Formal') }} · Tahun Pelajaran {{ $tahun_ajaran }} · Semester {{ $semester === 1 ? 'Ganjil' : 'Genap' }}
    &nbsp;<span class="lencana {{ $L['sementara'] ? 'sementara' : 'final' }}">{{ $L['sementara'] ? 'DATA SEMENTARA' : 'DATA FINAL' }}</span></div>
<table class="kpi"><tr>
    <td><div class="l">Santri dianalisis</div><div class="v">{{ $K['santri'] }}</div><div class="l">{{ $K['rombel'] }} rombel bernilai</div></td>
    <td><div class="l">Rata-rata nilai</div><div class="v">{{ $f($K['rata']) }}</div><div class="l">KKM umum {{ $kkm($L['kkm']) }}</div></td>
    <td><div class="l">Ketuntasan</div><div class="v">{{ AngkaId::persen($K['tuntas_persen']) }}</div><div class="l">nilai mapel ≥ KKM</div></td>
    <td><div class="l">Peringatan dini (EWS)</div><div class="v">{{ $K['ews']['merah'] + $K['ews']['kuning'] }}</div>
        <div class="l">▲ {{ $K['ews']['merah'] }} merah · ● {{ $K['ews']['kuning'] }} kuning · ✓ {{ $K['ews']['hijau'] }} hijau</div></td>
</tr></table>
@if ($K['belum_bernilai'] > 0)
    <div class="catatan">Catatan: {{ $K['belum_bernilai'] }} santri lain pada cakupan ini belum punya nilai, jadi tidak dihitung di angka mana pun pada laporan ini.</div>
@endif

<table class="panel">
    <tr>
        <td><div class="jp">Tren rata-rata per semester</div><img src="{{ G::dataUri(G::garis($L['tren']['label'], [['nama' => 'Rata-rata lembaga', 'nilai' => $L['tren']['nilai']]], $L['kkm'], 360, 180)) }}" alt="" style="width: 86mm"></td>
        <td><div class="jp">Sebaran rata-rata santri</div><img src="{{ G::dataUri(G::distribusi($L['distribusi'], $L['kkm'], 360, 196)) }}" alt="" style="width: 86mm"></td>
    </tr>
    <tr>
        <td><div class="jp">Profil rumpun</div><img src="{{ G::dataUri(G::radar($L['rumpun']['sumbu'], [['nama' => 'Rata-rata', 'nilai' => $L['rumpun']['nilai']]], 260)) }}" alt="" style="width: 74mm"></td>
        <td><div class="jp">Rata-rata per mata pelajaran</div><img src="{{ G::dataUri(G::batang(array_map(fn ($m) => ['label' => $m['nama'], 'nilai' => $m['rata'], 'kkm' => $m['kkm']], $L['mapel']), 400)) }}" alt="" style="width: 86mm"></td>
    </tr>
</table>

<div class="bar">Tabel per mata pelajaran</div>
<table class="nilai">
    <thead><tr><th>Mata pelajaran</th><th style="width: 12mm">KKM</th><th style="width: 20mm">Rata-rata</th><th style="width: 18mm">Terendah</th><th style="width: 18mm">Tertinggi</th><th style="width: 17mm">Tuntas</th><th class="nw" style="width: 26mm">Di bawah KKM</th></tr></thead>
    @foreach ($L['mapel'] as $i => $m)
        <tr @if ($i % 2) class="zebra" @endif>
            <td>{{ $m['nama'] }}</td><td class="n">{{ $kkm($m['kkm']) }}</td>
            <td class="n @if ($m['rata'] !== null && $m['rata'] < $m['kkm']) merah @endif">{{ $f($m['rata']) }}@if ($m['rata'] !== null && $m['rata'] < $m['kkm']) ▼@endif</td>
            <td class="n">{{ $f($m['min']) }}</td><td class="n">{{ $f($m['maks']) }}</td><td class="n">{{ AngkaId::persen($m['tuntas_persen']) }}</td><td class="n">{{ $m['bawah'] }}</td>
        </tr>
    @endforeach
</table>

<div class="@if (count($L['mapel']) <= 11) halaman-baru @endif bar">Peringatan dini (EWS)</div>
<table class="nilai">
    <thead><tr><th style="width: 7mm">No</th><th style="width: 48mm">Santri</th><th style="width: 13mm">Rombel</th><th class="nw" style="width: 14mm">Rata-rata</th><th style="width: 15mm">Status</th><th>Alasan</th></tr></thead>
    @forelse ($ews as $i => $e)
        <tr @if ($i % 2) class="zebra" @endif><td class="n">{{ $i + 1 }}</td><td>{{ $e['nama'] }}</td><td class="n">{{ $e['kelas'] }}</td><td class="n">{{ $f($e['rata']) }}</td><td class="n">@include('dokumen.analitik._status', ['status' => $e['status']])</td><td class="alasan">{{ implode('; ', $e['alasan']) }}</td></tr>
    @empty
        <tr><td colspan="6">✓ Tidak ada santri berstatus merah/kuning.</td></tr>
    @endforelse
    @if ($lain > 0) <tr class="rekap"><td colspan="6">dan {{ $lain }} santri lain; daftar lengkap ada di halaman Analitik Hasil Belajar.</td></tr> @endif
</table>
<div class="catatan">Merah = rata-rata turun melewati ambang + minimal satu alasan lain. Kuning = minimal satu alasan (turun, mapel di bawah KKM, alpa). Hijau = tanpa alasan. Ambang diatur di Pengaturan Rapor.</div>

<div class="utuh">
    <div class="bar">5 besar rata-rata</div>
    <table class="nilai">
        <thead><tr><th style="width: 7mm">No</th><th>Santri</th><th style="width: 30mm">Rombel</th><th style="width: 24mm">Rata-rata</th></tr></thead>
        @foreach ($L['top'] as $i => $t)
            <tr @if ($i % 2) class="zebra" @endif><td class="n">{{ $i + 1 }}</td><td>{{ $t['nama'] }}</td><td class="n">{{ $t['kelas'] }}</td><td class="n">{{ $f($t['rata']) }}</td></tr>
        @endforeach
    </table>
    <x-pdf.ttd :qr="$qr" :kolom="[['atas' => $tanggal, 'jabatan' => $kop['jabatan'], 'nama' => $kop['kepala'], 'nomor' => NomorPegawai::label($kop['nomor'])]]">&nbsp;</x-pdf.ttd>
</div>
</body>
</html>
