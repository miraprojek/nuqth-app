{{-- Kartu Hasil Studi (KHS): nilai mentah + sumbangan per komponen, Nilai Akhir 2 desimal (merah < KKM), kotak rumus + contoh hitung (D-166). --}}
@php
    use App\Queries\Rapor\DataRaporPondok as D;
    use App\Support\Akademik\HitungKhs;
    $K = $b['khs'];
    $bobot = $K['bobot'];
    $judul = ['ph' => 'Penilaian Harian / Tugas', 'nk' => 'Nilai Kehadiran', 'asts' => 'ASTS (Tengah Semester)', 'asas' => 'ASAS (Akhir Semester)'];
    $pct = fn (int|float $v): string => D::teks((float) $v).'%';
    $contoh = $K['contoh'];
@endphp
@include('dokumen.rapor-pondok._kop')
<div class="judul" style="font-size: 14pt">KARTU HASIL STUDI (KHS)</div>
<div class="subjudul">Semester {{ $b['semester'] }} ({{ $b['semester'] === 1 ? 'Ganjil' : 'Genap' }}), Tahun Pelajaran {{ $b['tahun_ajaran'] }}</div>
@include('dokumen.rapor-pondok._kepala-id', ['ketSemester' => $b['semester'].' ('.($b['semester'] === 1 ? 'Ganjil' : 'Genap').') — '.$b['tahun_ajaran']])
<table class="nilai khs">
    <thead>
    <tr>
        <th rowspan="2" style="width: 6mm">No</th><th rowspan="2">Mata Pelajaran</th><th rowspan="2" style="width: 8mm">KKM</th>
        @foreach (HitungKhs::KOLOM as $k)
            <th colspan="2">{{ $judul[$k] }}<br><span style="font-weight: normal">Bobot {{ $pct($bobot[$k]) }}</span></th>
        @endforeach
        <th rowspan="2" style="width: 11mm">Nilai Akhir</th><th rowspan="2" style="width: 10mm">Pre-dikat</th><th rowspan="2" style="width: 15mm">Ket.</th>
    </tr>
    <tr>
        @foreach (HitungKhs::KOLOM as $k)
            <th style="width: 8mm">Nilai</th><th style="width: 9mm">× {{ $pct($bobot[$k]) }}</th>
        @endforeach
    </tr>
    </thead>
    <tbody>
    @foreach ($b['grup'] as $g)
        @if ($g['id'])
            <tr class="grup"><td colspan="14">{{ $g['kode'] }}. {{ mb_strtoupper($g['id']) }}</td></tr>
        @endif
        @foreach ($g['mapel'] as $m)
            @php($h = $m['khs'])
            <tr>
                <td class="n">{{ $m['no'] }}</td><td>{{ $m['nama'] }}</td><td class="n">{{ $m['kkm'] }}</td>
                @foreach (HitungKhs::KOLOM as $k)
                    <td class="n">{{ $h === null ? '–' : D::teks($h['mentah'][$k]) }}</td>
                    <td class="n kecil">{{ $h === null ? '–' : D::teks($h['sumbangan'][$k]) }}</td>
                @endforeach
                <td class="n" style="font-weight: bold; background: #F3F5F4"><span class="@if ($m['merah']) merah @endif">{{ $m['teks'] }}</span></td>
                <td class="n">{{ $m['predikat']['huruf'] ?? '–' }}</td>
                <td class="n kecil">{{ $m['tuntas'] === null ? '–' : ($m['tuntas'] ? 'Tuntas' : 'Belum tuntas') }}</td>
            </tr>
        @endforeach
    @endforeach
    <tr class="rekap">
        <td colspan="11">Rata-rata nilai akhir ({{ $K['dinilai'] }} dari {{ $K['jumlah_mapel'] }} mapel)</td>
        <td class="n">{{ D::teks($b['rata']) }}</td><td class="n">{{ $b['predikat_rata']['huruf'] ?? '–' }}</td><td class="n">{{ $b['tuntas'] }} tuntas</td>
    </tr>
    </tbody>
</table>
<div class="rumus">
    <div class="h">Cara menghitung nilai akhir</div>
    <div class="besar">Nilai Akhir = (PH × {{ $pct($bobot['ph']) }}) + (NK × {{ $pct($bobot['nk']) }}) + (ASTS × {{ $pct($bobot['asts']) }}) + (ASAS × {{ $pct($bobot['asas']) }})</div>
    <table style="margin: 1.5mm 2mm; font-size: 8pt">
        @foreach (HitungKhs::KOLOM as $k)
            <tr><td style="width: 12mm"><strong>{{ HitungKhs::SINGKAT[$k] }}</strong></td><td>= {{ $judul[$k] }}, bobot {{ $pct($bobot[$k]) }}</td></tr>
        @endforeach
        <tr><td><strong>Total</strong></td><td>= {{ $pct(array_sum($bobot)) }} (sesuai Pengaturan lembaga saat KHS dicetak)</td></tr>
    </table>
    @if ($contoh)
        @php($c = $contoh['khs'])
        <div class="contoh"><strong>Contoh, {{ $contoh['nama'] }}:</strong>
            @foreach (HitungKhs::KOLOM as $i => $k){{ $i ? ' + ' : '' }}({{ D::teks($c['mentah'][$k]) }} × {{ $pct($c['bobot'][$k]) }})@endforeach
            = @foreach (HitungKhs::KOLOM as $i => $k){{ $i ? ' + ' : '' }}{{ D::teks($c['sumbangan'][$k]) }}@endforeach
            = {{ D::teks($c['akhir']) }}
        </div>
    @endif
    <div class="ket">Kolom "× bobot%" adalah sumbangan tiap komponen. Nilai akhir = jumlah seluruh sumbangan, dibulatkan 2 angka desimal. Komponen yang belum diisi dihitung 0.
        Bila belum ada catatan absensi, NK tidak dinilai dan bobotnya dibagi ke komponen lain. Nilai di bawah KKM ditandai merah.</div>
</div>
<table class="dua">
    <tr>
        <td>
            <table class="kotak" style="width: 100%">
                <tr><th colspan="2">Ketidakhadiran semester ini</th></tr>
                <tr><td>Sakit</td><td style="width: 22mm">{{ $b['kehadiran']['sakit'] }} hari</td></tr>
                <tr><td>Izin</td><td>{{ $b['kehadiran']['izin'] }} hari</td></tr>
                <tr><td>Tanpa keterangan (Alpa)</td><td>{{ $b['kehadiran']['alpa'] }} hari</td></tr>
            </table>
        </td>
        <td>
            <table class="kotak" style="width: 100%">
                <tr><th colspan="3">Skala predikat</th></tr>
                @foreach ($b['legenda'] as $l)
                    <tr><td>{{ D::teks($l['min']) }}–{{ D::teks(floor($l['maks'])) }}</td><td class="n">{{ $l['huruf'] }}</td><td>{{ $l['id'] }}</td></tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>
@include('dokumen.rapor-pondok._ttd', ['bahasa' => 'id', 'mudir' => false, 'labelOrtu' => 'Orang Tua / Wali Santri'])
<div class="qr-bawah"><x-pdf.qr-verifikasi :kode="$b['qr']['khs']['kode']" :url="$b['qr']['khs']['url']" /></div>
