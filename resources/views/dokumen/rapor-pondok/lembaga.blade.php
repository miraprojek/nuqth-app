{{-- Data Lembaga (بيانات المعهد). --}}
@php
    use App\Support\Dokumen\ArabPdf;
    $L = $b['lembaga'];
    $baris = [
        ['Nama Pesantren', $L['nama']],
        ['Nama (Arab)', $L['nama_arab'] ? ArabPdf::tampil($L['nama_arab']) : null],
        ['Nama (Inggris)', $L['nama_inggris']],
        ['Satuan Pendidikan', $L['unit']],
        ['NPSN', $L['npsn']],
        ['NSM / NSS', $L['nsm']],
        ['Alamat', $L['alamat']],
        ['Kabupaten / Kota', $L['kota']],
        ['Telepon', $L['telepon']],
        ['Email', $L['email']],
        ['Website', $L['website']],
        [$L['jabatan'], $L['mudir']['nama']],
        ['NIP / NIY', $L['mudir']['niy']],
    ];
@endphp
@include('dokumen.rapor-pondok._kop')
<div class="judul">DATA LEMBAGA</div>
<div class="judul-arab" lang="ar" dir="rtl">{{ ArabPdf::tampil('بيانات المعهد') }}</div>
@include('dokumen.rapor-pondok._daftar')
