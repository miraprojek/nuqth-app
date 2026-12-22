{{-- Laporan Hasil Asesmen Sumatif Tengah Semester (ASTS) — sementara; nilai = kolom ASTS KHS. --}}
@php
    use App\Queries\Rapor\DataRaporPondok as D;
    $A = $b['asts'];
    $P = fn (?array $p): string => $p === null ? '–' : $p['huruf'].' ('.$p['id'].')';
    $bagianGrup = D::halaman($A['grup']);
@endphp
@include('dokumen.rapor-pondok._kop')
<div class="judul">LAPORAN HASIL ASESMEN SUMATIF TENGAH SEMESTER</div>
<div class="subjudul">(ASTS)</div>
@include('dokumen.rapor-pondok._kepala-id')
@foreach ($bagianGrup as $h => $grup)
    @if ($h > 0) <div style="page-break-before: always"></div><div class="kecil">Lanjutan nilai: {{ $b['santri']['nama'] }} · {{ $b['kelas']['nama'] }}</div> @endif
    <table class="nilai">
        <thead>
        <tr><th style="width: 7mm">No</th><th>Mata Pelajaran</th><th style="width: 12mm">KKM</th><th style="width: 22mm">Nilai ASTS</th><th style="width: 34mm">Predikat</th><th style="width: 30mm">Keterangan</th></tr>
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
                    <td class="n">{{ $P($m['predikat']) }}</td>
                    <td class="n">{{ $m['tuntas'] === null ? 'Belum dinilai' : ($m['tuntas'] ? 'Tuntas' : 'Belum tuntas') }}</td>
                </tr>
            @endforeach
        @endforeach
        @if ($loop->last)
            <tr class="rekap"><td colspan="3">Rata-rata</td><td class="n">{{ D::teks($A['rata']) }}</td><td class="n">{{ $P($A['predikat_rata']) }}</td><td></td></tr>
        @endif
        </tbody>
    </table>
@endforeach
<table class="kotak" style="margin-top: 2mm">
    <tr><th>Ketidakhadiran sampai tengah semester</th><td class="n">Sakit: {{ $A['kehadiran']['sakit'] }} hari</td><td class="n">Izin: {{ $A['kehadiran']['izin'] }} hari</td><td class="n">Alpa: {{ $A['kehadiran']['alpa'] }} hari</td></tr>
</table>
<div class="kecil" style="margin-top: 1.5mm">Laporan ini bersifat sementara untuk memantau perkembangan belajar santri. Nilai akhir semester tercantum pada rapor akhir semester.</div>
@include('dokumen.rapor-pondok._ttd', ['bahasa' => 'id', 'mudir' => false, 'qr' => $b['qr']['asts']])
