{{-- Laporan Hasil Belajar Kurikulum Merdeka: nilai akhir + capaian kompetensi per kelompok, kokurikuler, ekskul, PKL (SMK), absen, catatan, tanggapan ortu. --}}
@php
    $K = $b['kelas'];
    $kiri = [['Nama Peserta Didik', '<b>'.e(mb_strtoupper($b['peserta']['nama'])).'</b>'], ['NISN / NIS', e(($b['peserta']['nisn'] ?: '–').' / '.$b['peserta']['nis'])], ['Sekolah', e($b['sekolah']['nama'])], ['Alamat', e($b['sekolah']['alamat'] ?? '–')]];
    $kanan = [['Kelas', e($K['nama'])], ['Fase', e($K['fase'] ?? '–')], ['Semester', $b['semester'].($b['semester'] === 1 ? ' (Ganjil)' : ' (Genap)')], ['Tahun Pelajaran', e($b['tahun_ajaran'])]];
    if ($b['smk']) { $kiri[] = ['Program Keahlian', e($K['program'] ?? '–')]; $kanan[] = ['Konsentrasi', e($K['konsentrasi'] ?? '–')]; }
@endphp
@include('dokumen.rapor-formal._kop')
<div class="judul" style="margin-bottom: 3mm">LAPORAN HASIL BELAJAR</div>
<table class="identitas">
    @foreach ($kiri as $i => $l)
        <tr>
            <td class="l">{{ $l[0] }}</td><td class="t">:</td><td>{!! $l[1] !!}</td>
            <td class="l">{{ $kanan[$i][0] ?? '' }}</td><td class="t">{{ isset($kanan[$i]) ? ':' : '' }}</td><td>{!! $kanan[$i][1] ?? '' !!}</td>
        </tr>
    @endforeach
</table>
<table class="nilai">
    <thead><tr><th style="width: 7mm">No</th><th style="width: 46mm">Mata Pelajaran</th><th style="width: 13mm">Nilai Akhir</th><th>Capaian Kompetensi</th></tr></thead>
    <tbody>
    @foreach ($b['grup'] as $g)
        <tr class="grup"><td colspan="4">{{ $g['label'] }}</td></tr>
        @foreach ($g['mapel'] as $m)
            <tr>
                <td class="n">{{ $m['no'] }}</td><td>{{ $m['nama'] }}</td>
                <td class="n @if ($m['merah']) merah @endif"><b>{{ $m['teks'] }}</b></td>
                <td class="capaian">{{ $m['capaian'] }}</td>
            </tr>
        @endforeach
    @endforeach
    </tbody>
</table>

@if ($b['kokurikuler'] !== [])
    <div class="sub-rf">Kokurikuler</div>
    <table class="nilai">
        @foreach ($b['kokurikuler'] as $p)
            <tr><td style="width: 55mm"><b>{{ $p['judul'] ?? '–' }}</b>@if (! empty($p['tema']))<br><span class="kecil">Tema: {{ $p['tema'] }}</span>@endif</td><td class="capaian">{{ $p['deskripsi'] ?? '–' }}</td></tr>
        @endforeach
    </table>
@endif

<div class="sub-rf">Ekstrakurikuler</div>
<table class="nilai">
    <thead><tr><th style="width: 7mm">No</th><th style="width: 55mm">Kegiatan Ekstrakurikuler</th><th style="width: 24mm">Predikat</th><th>Keterangan</th></tr></thead>
    @forelse ($b['ekskul'] as $i => $e)
        <tr><td class="n">{{ $i + 1 }}</td><td>{{ $e['nama'] }}</td><td class="n">{{ $e['predikat'] }}</td><td class="capaian">{{ $e['keterangan'] ?? '–' }}</td></tr>
    @empty
        <tr><td colspan="4" class="tengah">–</td></tr>
    @endforelse
</table>

@if ($b['smk'])
    <div class="sub-rf">Praktik Kerja Lapangan</div>
    <table class="nilai">
        <thead><tr><th style="width: 7mm">No</th><th style="width: 45mm">Mitra DU/DI</th><th style="width: 40mm">Lokasi</th><th style="width: 16mm">Lamanya (bulan)</th><th>Keterangan</th></tr></thead>
        @forelse ($b['pkl'] as $i => $p)
            <tr><td class="n">{{ $i + 1 }}</td><td>{{ $p['mitra'] ?? '–' }}</td><td>{{ $p['lokasi'] ?? '–' }}</td><td class="n">{{ $p['bulan'] ?? '–' }}</td><td class="capaian">{{ $p['keterangan'] ?? '–' }}</td></tr>
        @empty
            <tr><td colspan="5" class="tengah">–</td></tr>
        @endforelse
    </table>
@endif

<table class="dua">
    <tr>
        <td style="width: 38%">
            <div class="sub-rf">Ketidakhadiran</div>
            <table class="kotak" style="width: 100%">
                <tr><td>Sakit</td><td class="n">{{ $b['kehadiran']['sakit'] }} hari</td></tr>
                <tr><td>Izin</td><td class="n">{{ $b['kehadiran']['izin'] }} hari</td></tr>
                <tr><td>Tanpa Keterangan</td><td class="n">{{ $b['kehadiran']['alpa'] }} hari</td></tr>
            </table>
        </td>
        <td>
            <div class="sub-rf">Catatan Wali Kelas</div>
            <table class="kotak" style="width: 100%"><tr><td style="height: 14mm; vertical-align: top">{{ $b['catatan'] ?: '–' }}</td></tr></table>
        </td>
    </tr>
</table>
<div class="sub-rf">Tanggapan Orang Tua/Wali Peserta Didik</div>
<div class="tanggapan"></div>

<table class="ttd-rp">
    <tr>
        <td><br>Orang Tua/Wali,<div class="ruang"></div><span class="tebal-garis">...................................</span></td>
        <td>Mengetahui,<br>Kepala Sekolah,<div class="ruang"></div><span class="tebal-garis">{{ $b['kepala']['nama'] ?? '...................................' }}</span><br>@if ($b['kepala']['nip']) NIP. {{ $b['kepala']['nip'] }} @endif</td>
        <td>{{ $b['tanggal'] }}<br>Wali Kelas,<div class="ruang"></div><span class="tebal-garis">{{ $b['wali_kelas']['nama'] ?? '...................................' }}</span><br>@if ($b['wali_kelas']['nip']) NIP. {{ $b['wali_kelas']['nip'] }} @endif</td>
    </tr>
</table>
<div class="qr-bawah"><x-pdf.qr-verifikasi :kode="$b['qr']['rapor']['kode']" :url="$b['qr']['rapor']['url']" /></div>
