{{-- Profil Perkembangan per santri (Tahap 12D-1), satu halaman per santri, QR PRF. --}}
@php
    use App\Support\Dokumen\NomorPegawai;
    use App\Support\Format\AngkaId;
    use App\Support\Grafik\GrafikSvg as G;
    $f = fn (?float $v): string => AngkaId::nilai($v);
    $kkm = fn (?float $v): string => AngkaId::nilai($v, $v !== null && floor($v) != $v ? 2 : 0);
@endphp
<html>
<head><meta charset="utf-8"><title>Profil Perkembangan</title>@include('dokumen._gaya-akademik')@include('dokumen.analitik._gaya')</head>
<body class="padat">
@include('dokumen._layout-bingkai')
@foreach ($profil as $n => $p)
    @php $ubah = $p['kpi']['perubahan']; @endphp
    <div @if ($n > 0) class="halaman-baru" @endif>
        <x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$kop['unit']" :atas="$kop['yayasan']" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
        <div class="judul">PROFIL PERKEMBANGAN HASIL BELAJAR</div>
        <div class="subjudul">{{ $p['jalur']->value === 'pondok_tmi' ? 'Pondok TMI'.($p['program'] ? ' ('.ucfirst($p['program']).')' : '') : 'Jalur Formal' }} · Semester 1–{{ $p['maks'] }}
            &nbsp;<span class="lencana {{ $p['final'] ? 'final' : 'sementara' }}">{{ $p['final'] ? 'DATA FINAL' : 'DATA SEMENTARA' }}</span></div>
        <x-pdf.identitas :kiri="[['Nama Santri', $p['nama']], ['NIS / NISN', ($p['nis'] ?: '–').' / '.($p['nisn'] ?: '–')]]"
            :kanan="[['Kelas / Rombel', $p['kelas']], ['Tahun Pelajaran', $tahun_ajaran.' ('.($semester === 1 ? 'Ganjil' : 'Genap').')']]" />
        <table class="kpi"><tr>
            <td><div class="l">Rata-rata terakhir</div><div class="v">{{ $f($p['kpi']['rata']) }}</div><div class="l">skala 0–100</div></td>
            <td><div class="l">Perubahan</div><div class="v @if (($ubah ?? 0) < 0) merah @endif">{{ $ubah === null ? '—' : (($ubah > 0 ? '▲ +' : ($ubah < 0 ? '▼ ' : '')).$f($ubah)) }}</div><div class="l">{{ count($p['semester']) < 2 ? 'Semester pertama' : 'dari semester sebelumnya' }}</div></td>
            <td><div class="l">Ketuntasan</div><div class="v">{{ AngkaId::persen($p['kpi']['tuntas_persen']) }}</div><div class="l">nilai mapel ≥ KKM</div></td>
            <td><div class="l">Status EWS</div><div class="v">@include('dokumen.analitik._status', ['status' => $p['kpi']['ews']])</div><div class="l">total alpa {{ $p['kpi']['alpa'] }} hari</div></td>
        </tr></table>
        <table class="panel"><tr>
            <td><div class="jp">Tren: santri dan rata-rata rombel</div><img src="{{ G::dataUri(G::garis($p['tren']['label'], [['nama' => 'Santri', 'nilai' => $p['tren']['santri']], ['nama' => 'Rata-rata rombel', 'nilai' => $p['tren']['kelas']]], null, 360, 200)) }}" alt="" style="width: 86mm"></td>
            <td><div class="jp">Rumpun semester terakhir</div><img src="{{ G::dataUri(G::radar($p['radar']['sumbu'], [['nama' => 'Santri', 'nilai' => $p['radar']['santri']], ['nama' => 'Rombel', 'nilai' => $p['radar']['kelas']]], 240)) }}" alt="" style="width: 72mm"></td>
        </tr></table>
        <div class="bar">Nilai lintas semester</div>
        <table class="nilai">
            <thead><tr><th>Mata pelajaran</th><th style="width: 12mm">KKM</th>@foreach ($p['tabel']['kolom'] as $k)<th class="nw">{{ $k }}</th>@endforeach</tr></thead>
            @foreach ($p['tabel']['baris'] as $i => $b)
                <tr @if ($i % 2) class="zebra" @endif><td>{{ $b['nama'] }}</td><td class="n">{{ $kkm($b['kkm']) }}</td>
                    @foreach ($b['nilai'] as $v)<td class="n @if ($v !== null && $v < $b['kkm']) merah @endif">{{ $f($v) }}</td>@endforeach
                </tr>
            @endforeach
        </table>
        <div class="bar">Riwayat semester dan peringatan dini</div>
        <table class="nilai">
            <thead><tr><th>Semester</th><th>Rombel</th><th>TA</th><th>Rata</th><th class="nw">Rata rombel</th><th class="nw">&lt; KKM</th><th>Alpa</th><th>EWS</th><th style="width: 34%">Alasan</th></tr></thead>
            @foreach ($p['semester'] as $i => $s)
                <tr @if ($i % 2) class="zebra" @endif><td class="n">{{ $s['label'] }}</td><td class="n">{{ $s['kelas'] }}</td><td class="n">{{ $s['tahun_ajaran'] }}</td><td class="n">{{ $f($s['rata']) }}</td><td class="n">{{ $f($s['rata_kelas']) }}</td>
                    <td class="n">{{ $s['bawah'] }}</td><td class="n">{{ $s['alpa'] }}</td><td class="n">@include('dokumen.analitik._status', ['status' => $s['ews']['status']])</td><td class="alasan">{{ implode('; ', $s['ews']['alasan']) ?: '–' }}</td></tr>
            @endforeach
        </table>
        <x-pdf.ttd :qr="$p['qr']" :kolom="[['atas' => 'Mengetahui,', 'jabatan' => 'Orang Tua / Wali'], ['atas' => $tanggal, 'jabatan' => 'Wali Kelas', 'nama' => $wali_kelas['nama'], 'nomor' => NomorPegawai::label($wali_kelas['niy'])]]" />
    </div>
@endforeach
</body>
</html>
