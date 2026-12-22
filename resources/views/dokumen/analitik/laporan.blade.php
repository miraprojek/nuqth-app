{{-- Laporan Analitik Hasil Belajar lembaga (Tahap 12D-1) + QR ANL. --}}
@php
    use App\Support\Grafik\GrafikSvg as G;
    $L = $laporan; $K = $L['kpi'];
    $f = fn (?float $v): string => $v === null ? '–' : rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
@endphp
<html>
<head><meta charset="utf-8"><title>Laporan Analitik</title>@include('dokumen._gaya-akademik')@include('dokumen.analitik._gaya')</head>
<body>
<div class="kepala">
    <div class="lembaga">{{ $lembaga }}</div>
    <div class="sub">Laporan Analitik Hasil Belajar · {{ $jalur === 'pondok_tmi' ? 'Jalur Pondok TMI' : 'Jalur Formal' }} · {{ $cakupan }} · TA {{ $tahun_ajaran }} Semester {{ $semester }}</div>
</div>
<div class="judul-an">Ringkasan Kinerja
    <span class="lencana {{ $L['sementara'] ? 'sementara' : 'final' }}">{{ $L['sementara'] ? 'DATA SEMENTARA' : 'DATA FINAL' }}</span>
</div>
<table class="kpi"><tr>
    <td><div class="l">Santri dianalisis</div><div class="v">{{ $K['santri'] }}</div><div class="l">{{ count($L['rombel']) }} rombel</div></td>
    <td><div class="l">Rata-rata nilai</div><div class="v">{{ $f($K['rata']) }}</div><div class="l">KKM umum {{ $f($L['kkm']) }}</div></td>
    <td><div class="l">Ketuntasan</div><div class="v">{{ $f($K['tuntas_persen']) }}%</div><div class="l">sel nilai ≥ KKM</div></td>
    <td><div class="l">Peringatan dini (EWS)</div><div class="v">{{ $K['ews']['merah'] + $K['ews']['kuning'] }}</div>
        <div class="l">▲ {{ $K['ews']['merah'] }} merah · ● {{ $K['ews']['kuning'] }} kuning · ✓ {{ $K['ews']['hijau'] }} hijau</div></td>
</tr></table>

<table class="dua-kol"><tr>
    <td><div class="kartu"><h3>Tren rata-rata per semester</h3><img src="{{ G::dataUri(G::garis($L['tren']['label'], [['nama' => 'Rata-rata lembaga', 'nilai' => $L['tren']['nilai']]], $L['kkm'], 360, 190)) }}" alt=""></div></td>
    <td><div class="kartu"><h3>Sebaran rata-rata santri</h3><img src="{{ G::dataUri(G::distribusi($L['distribusi'], $L['kkm'], 360, 200)) }}" alt=""></div></td>
</tr><tr>
    <td><div class="kartu"><h3>Profil rumpun</h3><img src="{{ G::dataUri(G::radar($L['rumpun']['sumbu'], [['nama' => 'Rata-rata', 'nilai' => $L['rumpun']['nilai']]], 280)) }}" alt="" style="width: 75%"></div></td>
    <td><div class="kartu"><h3>Rata-rata per mata pelajaran</h3><img src="{{ G::dataUri(G::batang(array_map(fn ($m) => ['label' => $m['nama'], 'nilai' => $m['rata'], 'kkm' => $m['kkm']], $L['mapel']), 360)) }}" alt=""></div></td>
</tr></table>

<div class="kartu">
    <h3>Tabel per mata pelajaran</h3>
    <table class="data">
        <thead><tr><th>Mata pelajaran</th><th class="n">KKM</th><th class="n">Rata-rata</th><th class="n">Terendah</th><th class="n">Tertinggi</th><th class="n">Tuntas</th><th class="n">Di bawah KKM</th></tr></thead>
        @foreach ($L['mapel'] as $m)
            <tr>
                <td>{{ $m['nama'] }}</td><td class="n">{{ $f($m['kkm']) }}</td>
                <td class="n @if ($m['rata'] !== null && $m['rata'] < $m['kkm']) merah @endif">{{ $f($m['rata']) }}@if ($m['rata'] !== null && $m['rata'] < $m['kkm']) ▼@endif</td>
                <td class="n">{{ $f($m['min']) }}</td><td class="n">{{ $f($m['maks']) }}</td><td class="n">{{ $f($m['tuntas_persen']) }}%</td><td class="n">{{ $m['bawah'] }}</td>
            </tr>
        @endforeach
    </table>
</div>

<table class="dua-kol"><tr>
    <td><div class="kartu">
        <h3>Peringatan dini (EWS)</h3>
        <table class="data">
            <thead><tr><th>Santri</th><th>Rombel</th><th class="n">Rata</th><th>Status</th><th>Alasan</th></tr></thead>
            @forelse ($L['ews'] as $e)
                <tr><td>{{ $e['nama'] }}</td><td>{{ $e['kelas'] }}</td><td class="n">{{ $f($e['rata']) }}</td><td>@include('dokumen.analitik._status', ['status' => $e['status']])</td><td>{{ implode('; ', $e['alasan']) }}</td></tr>
            @empty
                <tr><td colspan="5">✓ Tidak ada santri berstatus merah/kuning.</td></tr>
            @endforelse
        </table>
    </div></td>
    <td><div class="kartu">
        <h3>5 besar rata-rata</h3>
        <table class="data">
            <thead><tr><th>#</th><th>Santri</th><th>Rombel</th><th class="n">Rata</th></tr></thead>
            @foreach ($L['top'] as $i => $t)
                <tr><td>{{ $i + 1 }}</td><td>{{ $t['nama'] }}</td><td>{{ $t['kelas'] }}</td><td class="n">{{ $f($t['rata']) }}</td></tr>
            @endforeach
        </table>
    </div></td>
</tr></table>
<p class="catatan">EWS: Merah = rata-rata turun melewati ambang + minimal satu alasan lain; Kuning = minimal satu alasan (turun, mapel di bawah KKM, alpa); Hijau = tanpa alasan. Ambang diatur di Pengaturan Rapor.</p>
<x-pdf.qr-verifikasi :kode="$qr['kode']" :url="$qr['url']" />
</body>
</html>
