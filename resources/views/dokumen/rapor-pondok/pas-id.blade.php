{{-- Laporan Hasil Belajar Santri — Penilaian Akhir Semester (Indonesia). Angka = Nilai Akhir KHS (D-166). --}}
@php
    use App\Queries\Rapor\DataRaporPondok as D;
    $P = fn (?array $p): string => $p === null ? '–' : $p['huruf'].' ('.$p['id'].')';
    $bagianGrup = D::halaman($b['grup']);
@endphp
@include('dokumen.rapor-pondok._kop')
<div class="judul">LAPORAN HASIL BELAJAR SANTRI</div>
<div class="subjudul">Penilaian Akhir Semester</div>
@include('dokumen.rapor-pondok._kepala-id')
@foreach ($bagianGrup as $h => $grup)
    @if ($h > 0) <div style="page-break-before: always"></div><div class="kecil">Lanjutan nilai: {{ $b['santri']['nama'] }} · {{ $b['kelas']['nama'] }}</div> @endif
    <table class="nilai">
        <thead>
        <tr><th style="width: 6mm">No</th><th>Mata Pelajaran</th><th style="width: 8mm">KKM</th><th style="width: 11mm">Angka</th><th style="width: 52mm">Huruf</th><th style="width: 27mm">Predikat</th></tr>
        </thead>
        <tbody>
        @foreach ($grup as $g)
            @if ($g['id'])
                <tr class="grup"><td colspan="6">{{ $g['kode'] }}. {{ mb_strtoupper($g['id']) }}</td></tr>
            @endif
            @foreach ($g['mapel'] as $m)
                <tr @if ($m['no'] % 2 === 0) class="zebra" @endif>
                    <td class="n">{{ $m['no'] }}</td><td>{{ $m['nama'] }}</td><td class="n">{{ $m['kkm'] }}</td>
                    <td class="n @if ($m['merah']) merah @endif">{{ $m['teks'] }}</td>
                    <td class="miring">{{ $m['terbilang'] ?: '–' }}</td><td class="n">{{ $P($m['predikat']) }}</td>
                </tr>
            @endforeach
        @endforeach
        @if ($loop->last)
            <tr class="rekap"><td colspan="3">Jumlah Nilai</td><td class="n">{{ D::teks($b['jumlah']) }}</td><td colspan="2">{{ $b['peringkat'] ? 'Peringkat '.$b['peringkat'].' dari '.$b['jumlah_santri'].' santri' : '' }}</td></tr>
            <tr class="rekap"><td colspan="3">Rata-rata</td><td class="n">{{ D::teks($b['rata']) }}</td><td></td><td class="n">{{ $P($b['predikat_rata']) }}</td></tr>
        @endif
        </tbody>
    </table>
@endforeach
@if ($b['umum'] !== [])
    <table class="nilai umum" style="margin-top: 2mm; font-size: 7.6pt">
        <thead>
        <tr><th colspan="6" style="text-align: left">MATA PELAJARAN UMUM (dari rombel formal, baca-saja)</th></tr>
        <tr><th style="width: 7mm">No</th><th>Mata Pelajaran</th><th style="width: 11mm">KKM</th><th style="width: 14mm">Nilai</th><th style="width: 34mm">Predikat</th><th style="width: 28mm">Sumber</th></tr>
        </thead>
        <tbody>
        @foreach ($b['umum'] as $i => $u)
            <tr @if ($i % 2) class="zebra" @endif>
                <td class="n">{{ $i + 1 }}</td><td>{{ $u['nama'] }}</td><td class="n">{{ $u['kkm'] }}</td>
                <td class="n @if ($u['nilai'] !== null && $u['nilai'] < $u['kkm']) merah @endif">{{ D::teks($u['nilai']) }}</td>
                <td class="n">{{ $u['predikat'] ? $u['predikat'].' ('.$u['predikat_label'].')' : '–' }}</td><td class="n">{{ $u['rombel'] ?? 'Rombel formal' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
<table class="dua">
    <tr>
        <td>
            <table class="kotak">
                <tr><th colspan="3">Ketidakhadiran</th></tr>
                <tr><td class="n">Sakit: {{ $b['kehadiran']['sakit'] }} hari</td><td class="n">Izin: {{ $b['kehadiran']['izin'] }} hari</td><td class="n">Alpa: {{ $b['kehadiran']['alpa'] }} hari</td></tr>
            </table>
            <table class="kotak" style="margin-top: 1.5mm">
                <tr><th>Catatan Wali Kelas</th></tr>
                <tr><td class="tulis">{{ $b['catatan']['id'] }}</td></tr>
            </table>
        </td>
        <td>
            <table class="kotak">
                <tr><th colspan="4">Kepribadian</th></tr>
                @foreach (array_chunk($b['kepribadian'], 2) as $pasang)
                    <tr>@foreach ($pasang as $k)<td>{{ $k['id'] }}</td><td class="n">{{ $k['nilai_id'] ?? '–' }}</td>@endforeach</tr>
                @endforeach
            </table>
            <table class="kotak" style="margin-top: 1.5mm">
                <tr><th>Tanggapan Orang Tua / Wali</th></tr>
                <tr><td class="tulis"></td></tr>
            </table>
        </td>
    </tr>
</table>
@include('dokumen.rapor-pondok._ttd', ['bahasa' => 'id', 'qr' => $b['qr']['rapor']])
