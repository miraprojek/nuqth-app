{{-- Laporan Hasil Belajar Kurikulum Merdeka: nilai akhir + capaian kompetensi per kelompok, kokurikuler, ekskul, PKL (SMK), absen, catatan, tanggapan ortu. --}}
@php
    use App\Queries\Rapor\DataRaporPondok;
    use App\Support\Dokumen\NomorPegawai;
    $K = $b['kelas'];
    $kiri = [['Nama Peserta Didik', mb_strtoupper($b['peserta']['nama'])], ['NISN / NIS', ($b['peserta']['nisn'] ?: '–').' / '.$b['peserta']['nis']], ['Sekolah', $b['sekolah']['nama']]];
    $kanan = [['Kelas / Fase', $K['nama'].' / '.($K['fase'] ?: '–')], ['Semester', $b['semester'].($b['semester'] === 1 ? ' (Ganjil)' : ' (Genap)')], ['Tahun Pelajaran', $b['tahun_ajaran']]];
    if ($b['smk']) { $kiri[] = ['Program Keahlian', $K['program']]; $kanan[] = ['Konsentrasi', $K['konsentrasi']]; }
@endphp
@include('dokumen.rapor-formal._kop')
<div class="judul">LAPORAN HASIL BELAJAR</div>
<div class="tengah kecil">HASIL BELAJAR PESERTA DIDIK</div>
<x-pdf.identitas :kiri="$kiri" :kanan="$kanan" />
@foreach (DataRaporPondok::halaman($b['grup'], 10) as $h => $grup)
    @if ($h > 0) <div style="page-break-before: always"></div><div class="kecil">Lanjutan nilai: {{ $b['peserta']['nama'] }} · {{ $K['nama'] }}</div> @endif
    <table class="nilai">
        <thead><tr><th style="width: 6mm">No</th><th style="width: 42mm">Mata Pelajaran</th><th class="nw" style="width: 17mm">Nilai Akhir</th><th>Capaian Kompetensi</th></tr></thead>
        <tbody>
        @foreach ($grup as $g)
            <tr class="grup"><td colspan="4">{{ $g['label'] }}</td></tr>
            @foreach ($g['mapel'] as $m)
                <tr @if ($m['no'] % 2 === 0) class="zebra" @endif>
                    <td class="n">{{ $m['no'] }}</td><td>{{ $m['nama'] }}</td>
                    <td class="n @if ($m['merah']) merah @endif"><b>{{ $m['teks'] }}</b></td>
                    <td class="capaian">{{ $m['capaian'] }}</td>
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
@endforeach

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
    <thead><tr><th style="width: 6mm">No</th><th style="width: 42mm">Kegiatan</th><th style="width: 26mm">Predikat</th><th>Keterangan</th></tr></thead>
    @forelse ($b['ekskul'] as $i => $e)
        <tr><td class="n">{{ $i + 1 }}</td><td>{{ $e['nama'] }}</td><td class="n">{{ $e['predikat'] }}</td><td class="capaian">{{ $e['keterangan'] ?: '–' }}</td></tr>
    @empty
        <tr><td colspan="4" class="tengah">–</td></tr>
    @endforelse
</table>

@if ($b['smk'])
    <div class="sub-rf">Praktik Kerja Lapangan</div>
    <table class="nilai">
        <thead><tr><th style="width: 6mm">No</th><th style="width: 42mm">Mitra DU/DI</th><th style="width: 36mm">Lokasi</th><th class="nw" style="width: 21mm">Lama (bulan)</th><th>Keterangan</th></tr></thead>
        @forelse ($b['pkl'] as $i => $p)
            <tr><td class="n">{{ $i + 1 }}</td><td>{{ $p['mitra'] ?? '–' }}</td><td>{{ $p['lokasi'] ?? '–' }}</td><td class="n">{{ $p['bulan'] ?? '–' }}</td><td class="capaian">{{ $p['keterangan'] ?? '–' }}</td></tr>
        @empty
            <tr><td colspan="5" class="tengah">Belum ada kegiatan PKL pada semester ini.</td></tr>
        @endforelse
    </table>
@endif

<div class="utuh">
    <table class="kotak" style="margin-top: 2mm">
        <tr><th>Ketidakhadiran</th><td class="n">Sakit: {{ $b['kehadiran']['sakit'] }} hari</td><td class="n">Izin: {{ $b['kehadiran']['izin'] }} hari</td><td class="n">Tanpa Keterangan: {{ $b['kehadiran']['alpa'] }} hari</td></tr>
    </table>
    <table class="kotak" style="margin-top: 2mm">
        <tr><th style="width: 50%">Catatan Wali Kelas</th><th>Tanggapan Orang Tua/Wali Peserta Didik</th></tr>
        <tr><td class="tulis">{{ $b['catatan'] }}</td><td class="tulis"></td></tr>
    </table>
    <x-pdf.ttd :qr="$b['qr']['rapor']" :kolom="[
        ['jabatan' => 'Orang Tua/Wali'],
        ['atas' => 'Mengetahui,', 'jabatan' => 'Kepala Sekolah', 'nama' => $b['kepala']['nama'], 'nomor' => NomorPegawai::label($b['kepala']['nip'], 'NIP')],
        ['atas' => $b['tanggal'], 'jabatan' => 'Wali Kelas', 'nama' => $b['wali_kelas']['nama'], 'nomor' => NomorPegawai::label($b['wali_kelas']['nip'], 'NIP')],
    ]" />
</div>
