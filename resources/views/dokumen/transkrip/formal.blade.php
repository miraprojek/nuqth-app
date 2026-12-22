{{-- Transkrip formal SMP/SMA/SMK (Tahap 12D-2), selalu dua halaman: nilai akhir, lalu lampiran nilai rapor per semester bernomor sama. --}}
@extends('dokumen._layout-dokumen')
@section('judul-berkas', 'Transkrip '.$t['santri']['nama'])
@section('kelas-body', 'padat')
@section('gaya') @include('dokumen.transkrip._gaya') @endsection
@php
    use App\Queries\Rapor\DataRaporPondok as D;
    use App\Support\Dokumen\NomorPegawai;
    $kop = $t['kop'];
    $s = $t['santri'];
    $lulus = $t['tanggal_lulus'] ? \Illuminate\Support\Carbon::parse($t['tanggal_lulus'])->translatedFormat('j F Y') : '–';
    $kiri = [['Nama Peserta Didik', mb_strtoupper($s['nama'])], ['NISN / NIS', ($s['nisn'] ?: '–').' / '.$s['nis']], ['Tempat, Tgl. Lahir', $s['ttl']]];
    $kanan = [['Tahun Pelajaran', $t['tahun_ajaran']], ['Kelas', $t['kelas']], ['Tanggal Lulus', $lulus]];
    if ($t['smk']) { $kiri[] = ['Program Keahlian', $t['program_keahlian']]; $kanan[] = ['Konsentrasi', $t['konsentrasi_keahlian']]; }
@endphp
@section('isi')
<x-pdf.kop :logo="$pondok['logo'] ?? null" :atas="$kop['yayasan']" :nama="mb_strtoupper($kop['unit'])" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
<div class="judul">TRANSKRIP NILAI</div>
<div class="subjudul">Nomor: <b>{{ $nomor }}</b></div>
<table class="tr-id"><tr>
    <td style="padding: 0"><table class="tr-id">
        @foreach ([...$kiri, ...$kanan] as $r)
            <tr><td class="l" style="width: 36mm">{{ $r[0] }}</td><td class="t">:</td><td>@if ($loop->first)<b>{{ $r[1] }}</b>@else{{ $r[1] ?: '–' }}@endif</td></tr>
        @endforeach
    </table></td>
    <td class="f"><x-pdf.pas-foto :src="$foto" /></td>
</tr></table>
<table class="nilai">
    <thead><tr><th style="width: 7mm">No</th><th>Mata Pelajaran</th><th style="width: 30mm">Rata-rata Rapor<br>Semester 1–6</th><th style="width: 30mm">Nilai Ujian Sekolah</th><th style="width: 24mm">Nilai Akhir</th></tr></thead>
    <tbody>
    @foreach ($t['grup'] as $g)
        <tr class="grup"><td colspan="5">{{ $g['label'] }}</td></tr>
        @foreach ($g['mapel'] as $m)
            <tr @if ($m['no'] % 2 === 0) class="zebra" @endif>
                <td class="n">{{ $m['no'] }}</td><td>{{ $m['nama'] }}</td><td class="n">{{ D::teks($m['rata']) }}</td>
                <td class="n @if ($m['us'] === null) us @endif">{{ $m['us'] === null ? 'tidak diujikan' : D::teks($m['us']) }}</td><td class="n"><b>{{ D::teks($m['akhir']) }}</b></td>
            </tr>
        @endforeach
    @endforeach
    <tr class="rekap"><td colspan="4" class="kanan">Rata-rata Nilai Akhir</td><td class="n">{{ D::teks($t['rata']) }}</td></tr>
    </tbody>
</table>
<div class="kecil" style="margin-top: 1mm">Nilai akhir = ({{ $t['bobot_rapor'] }} × rata-rata rapor + {{ 100 - $t['bobot_rapor'] }} × nilai ujian sekolah) ÷ 100. Mata pelajaran yang tidak diujikan memakai rata-rata rapor.</div>
<x-pdf.ttd :qr="$qr" :kolom="[['jabatan' => 'Pemilik Transkrip', 'nama' => $s['nama']], ['atas' => $tanggal, 'jabatan' => 'Kepala Sekolah', 'nama' => $kop['kepala'], 'nomor' => NomorPegawai::label($kop['nomor'], 'NIP')]]" />

<div style="page-break-before: always"></div>
<div class="judul" style="margin: 2mm 0 1.5mm">LAMPIRAN TRANSKRIP: NILAI RAPOR PER SEMESTER</div>
<x-pdf.identitas :kiri="$kiri" :kanan="$kanan" />
<table class="nilai">
    <thead><tr><th style="width: 7mm">No</th><th>Mata Pelajaran</th>@for ($i = 1; $i <= 6; $i++)<th style="width: 13mm">Sem {{ $i }}</th>@endfor<th style="width: 18mm">Rata-rata</th></tr></thead>
    <tbody>
    @foreach ($t['grup'] as $g)
        <tr class="grup"><td colspan="9">{{ $g['label'] }}</td></tr>
        @foreach ($g['mapel'] as $m)
            <tr @if ($m['no'] % 2 === 0) class="zebra" @endif>
                <td class="n">{{ $m['no'] }}</td><td>{{ $m['nama'] }}</td>
                @for ($i = 1; $i <= 6; $i++)<td class="n">{{ $m['nilai'][$i] ?? '–' }}</td>@endfor<td class="n"><b>{{ D::teks($m['rata']) }}</b></td>
            </tr>
        @endforeach
    @endforeach
    </tbody>
</table>
<div class="kecil" style="margin-top: 1mm">Lampiran transkrip nomor {{ $nomor }} · kode verifikasi <span class="qr-kode">{{ $qr['kode'] }}</span>. Memuat {{ $t['semester_terisi'] }} dari {{ $t['semester_maks'] }} semester; tanda "–" berarti mata pelajaran tidak diajarkan atau nilainya belum ada.</div>
@endsection
