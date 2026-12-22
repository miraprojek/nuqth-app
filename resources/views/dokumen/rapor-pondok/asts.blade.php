{{-- Laporan Hasil Asesmen Sumatif Tengah Semester (ASTS) — sementara; nilai = kolom ASTS KHS. --}}
@php
    use App\Queries\Rapor\DataRaporPondok as D;
    $A = $b['asts'];
    $P = fn (?array $p): string => $p === null ? '–' : $p['huruf'].' ('.$p['id'].')';
@endphp
@include('dokumen.rapor-pondok._kop')
<div class="judul">LAPORAN HASIL ASESMEN SUMATIF TENGAH SEMESTER</div>
<div class="subjudul">(ASTS)</div>
@include('dokumen.rapor-pondok._kepala-id', ['ketSemester' => $b['semester'].' ('.($b['semester'] === 1 ? 'Ganjil' : 'Genap').')'])
<table class="nilai">
    <thead>
    <tr><th style="width: 8mm">No</th><th>Mata Pelajaran</th><th style="width: 13mm">KKM</th><th style="width: 15mm">Nilai ASTS</th><th style="width: 32mm">Predikat</th><th style="width: 26mm">Keterangan</th></tr>
    </thead>
    <tbody>
    @foreach ($A['grup'] as $g)
        @if ($g['id'])
            <tr class="grup"><td colspan="6">{{ $g['kode'] }}. {{ mb_strtoupper($g['id']) }}</td></tr>
        @endif
        @foreach ($g['mapel'] as $m)
            <tr>
                <td class="n">{{ $m['no'] }}</td><td>{{ $m['nama'] }}</td><td class="n">{{ $m['kkm'] }}</td>
                <td class="n @if ($m['merah']) merah @endif">{{ $m['teks'] }}</td>
                <td>{{ $P($m['predikat']) }}</td>
                <td>{{ $m['tuntas'] === null ? 'Belum dinilai' : ($m['tuntas'] ? 'Tuntas' : 'Belum tuntas') }}</td>
            </tr>
        @endforeach
    @endforeach
    <tr class="rekap"><td colspan="3">Rata-rata</td><td class="n">{{ D::teks($A['rata']) }}</td><td colspan="2">{{ $A['predikat_rata']['id'] ?? '' }}</td></tr>
    </tbody>
</table>
<table class="kotak" style="width: 50%; margin-top: 2.5mm">
    <tr><th colspan="2">Ketidakhadiran sampai tengah semester</th></tr>
    <tr><td>Sakit</td><td style="width: 22mm">{{ $A['kehadiran']['sakit'] }} hari</td></tr>
    <tr><td>Izin</td><td>{{ $A['kehadiran']['izin'] }} hari</td></tr>
    <tr><td>Tanpa Keterangan</td><td>{{ $A['kehadiran']['alpa'] }} hari</td></tr>
</table>
<div class="kecil" style="margin-top: 1.5mm">Laporan ini bersifat sementara untuk memantau perkembangan belajar santri. Nilai akhir semester tercantum pada rapor akhir semester.</div>
@include('dokumen.rapor-pondok._ttd', ['bahasa' => 'id', 'mudir' => false])
<div class="qr-bawah"><x-pdf.qr-verifikasi :kode="$b['qr']['asts']['kode']" :url="$b['qr']['asts']['url']" /></div>
