{{-- Identitas Sekolah — 12 butir (units.identitas). --}}
@php
    $sk = $b['sekolah'];
    $baris = [
        ['Nama Sekolah', $sk['nama']], ['NPSN', $sk['npsn']], ['NIS/NSS/NDS', $sk['nss']], ['Alamat Sekolah', $sk['alamat']],
        ['Kode Pos', $sk['kode_pos']], ['Telepon', $sk['telepon']], ['Kelurahan/Desa', $sk['desa']], ['Kecamatan', $sk['kecamatan']],
        ['Kabupaten/Kota', $sk['kabupaten']], ['Provinsi', $sk['provinsi']], ['Website', $sk['website']], ['E-mail', $sk['email']],
    ];
@endphp
@include('dokumen.rapor-formal._kop')
<div class="judul">IDENTITAS SEKOLAH</div>
@include('dokumen.rapor-pondok._daftar')
