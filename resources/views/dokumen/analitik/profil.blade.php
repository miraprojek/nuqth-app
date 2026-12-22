{{-- Profil Perkembangan per santri (Tahap 12D-1), satu halaman+ per santri, QR PRF. --}}
@php
    use App\Support\Grafik\GrafikSvg as G;
    $f = fn (?float $v): string => $v === null ? '–' : rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
@endphp
<html>
<head><meta charset="utf-8"><title>Profil Perkembangan</title>@include('dokumen._gaya-akademik')@include('dokumen.analitik._gaya')</head>
<body>
@foreach ($profil as $n => $p)
    <div @if ($n > 0) class="halaman-baru" @endif>
        <div class="kepala">
            <div class="lembaga">{{ $lembaga }}</div>
            <div class="sub">Profil Perkembangan Hasil Belajar · {{ $p['jalur']->value === 'pondok_tmi' ? 'Pondok TMI'.($p['program'] ? ' ('.ucfirst($p['program']).')' : '') : 'Formal' }} · Sem 1–{{ $p['maks'] }} · TA {{ $tahun_ajaran }} Semester {{ $semester }}</div>
        </div>
        <div class="judul-an">{{ $p['nama'] }} <span class="catatan">NIS {{ $p['nis'] ?? '–' }} · {{ $p['kelas'] }}</span>
            <span class="lencana {{ $p['final'] ? 'final' : 'sementara' }}">{{ $p['final'] ? 'DATA FINAL' : 'DATA SEMENTARA' }}</span>
        </div>
        <table class="kpi"><tr>
            <td><div class="l">Rata-rata terakhir</div><div class="v">{{ $f($p['kpi']['rata']) }}</div></td>
            <td><div class="l">Perubahan</div><div class="v @if (($p['kpi']['perubahan'] ?? 0) < 0) merah @endif">{{ $p['kpi']['perubahan'] === null ? '–' : (($p['kpi']['perubahan'] > 0 ? '▲ +' : ($p['kpi']['perubahan'] < 0 ? '▼ ' : '')).$f($p['kpi']['perubahan'])) }}</div></td>
            <td><div class="l">Ketuntasan mapel</div><div class="v">{{ $f($p['kpi']['tuntas_persen']) }}%</div></td>
            <td><div class="l">Status EWS · total alpa</div><div class="v" style="font-size: 11pt">@include('dokumen.analitik._status', ['status' => $p['kpi']['ews']])</div><div class="l">{{ $p['kpi']['alpa'] }} hari alpa</div></td>
        </tr></table>
        <table class="dua-kol"><tr>
            <td><div class="kartu"><h3>Tren: santri vs rata-rata rombel</h3><img src="{{ G::dataUri(G::garis($p['tren']['label'], [['nama' => 'Santri', 'nilai' => $p['tren']['santri']], ['nama' => 'Rata-rata rombel', 'nilai' => $p['tren']['kelas']]], null, 360, 190)) }}" alt=""></div></td>
            <td><div class="kartu"><h3>Rumpun semester terakhir</h3><img src="{{ G::dataUri(G::radar($p['radar']['sumbu'], [['nama' => 'Santri', 'nilai' => $p['radar']['santri']], ['nama' => 'Rombel', 'nilai' => $p['radar']['kelas']]], 260)) }}" alt="" style="width: 72%"></div></td>
        </tr></table>
        <div class="kartu">
            <h3>Nilai lintas semester</h3>
            <table class="data">
                <thead><tr><th>Mata pelajaran</th><th class="n">KKM</th>@foreach ($p['tabel']['kolom'] as $k)<th class="n">{{ $k }}</th>@endforeach</tr></thead>
                @foreach ($p['tabel']['baris'] as $b)
                    <tr><td>{{ $b['nama'] }}</td><td class="n">{{ $f($b['kkm']) }}</td>
                        @foreach ($b['nilai'] as $v)<td class="n @if ($v !== null && $v < $b['kkm']) merah @endif">{{ $f($v) }}</td>@endforeach
                    </tr>
                @endforeach
            </table>
        </div>
        <div class="kartu">
            <h3>Riwayat semester & peringatan dini</h3>
            <table class="data">
                <thead><tr><th>Semester</th><th>Rombel</th><th>TA</th><th class="n">Rata</th><th class="n">Rata rombel</th><th class="n">Mapel &lt; KKM</th><th class="n">Alpa</th><th>EWS</th><th>Alasan</th></tr></thead>
                @foreach ($p['semester'] as $s)
                    <tr><td>{{ $s['label'] }}</td><td>{{ $s['kelas'] }}</td><td>{{ $s['tahun_ajaran'] }}</td><td class="n">{{ $f($s['rata']) }}</td><td class="n">{{ $f($s['rata_kelas']) }}</td>
                        <td class="n">{{ $s['bawah'] }}</td><td class="n">{{ $s['alpa'] }}</td><td>@include('dokumen.analitik._status', ['status' => $s['ews']['status']])</td><td>{{ implode('; ', $s['ews']['alasan']) }}</td></tr>
                @endforeach
            </table>
        </div>
        <x-pdf.qr-verifikasi :kode="$p['qr']['kode']" :url="$p['qr']['url']" />
    </div>
@endforeach
</body>
</html>
