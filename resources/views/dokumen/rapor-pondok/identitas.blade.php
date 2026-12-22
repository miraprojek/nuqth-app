{{-- Identitas Santri (بيانات الطالب) + pas foto 3×4 + tanda tangan Mudir. --}}
@php
    use App\Support\Dokumen\ArabPdf;
    use App\Support\Dokumen\NomorPegawai;
    $S = $b['santri'];
    $baris = [
        ['Nama Lengkap', $S['nama']],
        ['Nama (Arab)', $S['nama_arab'] ? ArabPdf::tampil($S['nama_arab']) : null],
        ['NIS', $S['nis']],
        ['NISN', $S['nisn']],
        ['Tempat, Tanggal Lahir', trim(($S['tempat_lahir'] ?? '').', '.($S['tanggal_lahir'] ?? ''), ', ')],
        ['Jenis Kelamin', $S['jk']['id']],
        ['Tahun Masuk', $S['tahun_masuk']],
        ['Kelas Saat Ini', $b['kelas']['nama']],
        ['Nama Ayah', $S['ayah']],
        ['Nama Ibu', $S['ibu']],
        ['Alamat', $S['alamat']],
    ];
@endphp
@include('dokumen.rapor-pondok._kop')
<div class="judul">IDENTITAS SANTRI</div>
<div class="judul-arab" lang="ar" dir="rtl">{{ ArabPdf::tampil('بيانات الطالب') }}</div>
@include('dokumen.rapor-pondok._daftar')
<div style="height: 6mm"></div>
<x-pdf.ttd :kolom="[['atas' => $b['tanggal']['id'], 'jabatan' => $b['lembaga']['jabatan'], 'nama' => $b['mudir']['nama'], 'nomor' => NomorPegawai::label($b['mudir']['niy'])]]">
    <x-pdf.pas-foto :src="$S['foto']" :arab="true" />
</x-pdf.ttd>
