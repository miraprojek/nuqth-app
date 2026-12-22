{{-- Laporan Hasil Belajar Santri — Penilaian Akhir Semester (Indonesia). Angka = Nilai Akhir KHS (D-166). --}}
@php($P = fn (?array $p): string => $p === null ? '–' : $p['huruf'].' ('.$p['id'].')')
@include('dokumen.rapor-pondok._kop')
<div class="judul">LAPORAN HASIL BELAJAR SANTRI</div>
<div class="subjudul">Penilaian Akhir Semester</div>
@include('dokumen.rapor-pondok._kepala-id')
<table class="nilai">
    <thead>
    <tr><th style="width: 8mm">No</th><th>Mata Pelajaran</th><th style="width: 13mm">KKM</th><th style="width: 15mm">Angka</th><th style="width: 46mm">Huruf</th><th style="width: 32mm">Predikat</th></tr>
    </thead>
    <tbody>
    @foreach ($b['grup'] as $g)
        @if ($g['id'])
            <tr class="grup"><td colspan="6">{{ $g['kode'] }}. {{ mb_strtoupper($g['id']) }}</td></tr>
        @endif
        @foreach ($g['mapel'] as $m)
            <tr>
                <td class="n">{{ $m['no'] }}</td><td>{{ $m['nama'] }}</td><td class="n">{{ $m['kkm'] }}</td>
                <td class="n @if ($m['merah']) merah @endif">{{ $m['teks'] }}</td>
                <td class="miring">{{ $m['terbilang'] }}</td><td>{{ $P($m['predikat']) }}</td>
            </tr>
        @endforeach
    @endforeach
    <tr class="rekap"><td colspan="3">Jumlah Nilai</td><td class="n">{{ \App\Queries\Rapor\DataRaporPondok::teks($b['jumlah']) }}</td><td colspan="2"></td></tr>
    <tr class="rekap"><td colspan="3">Rata-rata</td><td class="n">{{ \App\Queries\Rapor\DataRaporPondok::teks($b['rata']) }}</td><td colspan="2">{{ $b['predikat_rata']['id'] ?? '' }}</td></tr>
    @if ($b['peringkat'])
        <tr class="rekap"><td colspan="3">Peringkat</td><td class="n">{{ $b['peringkat'] }} dari {{ $b['jumlah_santri'] }}</td><td colspan="2"></td></tr>
    @endif
    </tbody>
</table>
@if ($b['umum'] !== [])
    <table class="nilai" style="margin-top: 2.5mm">
        <tr class="grup"><td colspan="4">MATA PELAJARAN UMUM (dari rombel formal, baca-saja)</td></tr>
        @foreach ($b['umum'] as $u)
            <tr><td>{{ $u['nama'] }}</td><td class="n" style="width: 13mm">{{ $u['kkm'] }}</td>
                <td class="n @if ($u['nilai'] !== null && $u['nilai'] < $u['kkm']) merah @endif" style="width: 15mm">{{ \App\Queries\Rapor\DataRaporPondok::teks($u['nilai']) }}</td>
                <td style="width: 32mm">{{ $u['predikat'] ? $u['predikat'].' ('.$u['predikat_label'].')' : '–' }}</td></tr>
        @endforeach
    </table>
@endif
<table class="dua">
    <tr>
        <td>
            <table class="kotak" style="width: 100%">
                <tr><th colspan="2">Ketidakhadiran</th></tr>
                <tr><td>Sakit</td><td style="width: 22mm">{{ $b['kehadiran']['sakit'] }} hari</td></tr>
                <tr><td>Izin</td><td>{{ $b['kehadiran']['izin'] }} hari</td></tr>
                <tr><td>Tanpa Keterangan</td><td>{{ $b['kehadiran']['alpa'] }} hari</td></tr>
            </table>
        </td>
        <td>
            <table class="kotak" style="width: 100%">
                <tr><th colspan="2">Kepribadian</th></tr>
                @foreach ($b['kepribadian'] as $k)
                    <tr><td>{{ $k['id'] }}</td><td style="width: 32mm">{{ $k['nilai_id'] ?? '–' }}</td></tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>
<div class="catatan"><div class="h">Catatan Wali Kelas</div><div class="isi">{{ $b['catatan']['id'] }}</div></div>
@include('dokumen.rapor-pondok._ttd', ['bahasa' => 'id', 'qr' => $b['qr']['rapor']])
