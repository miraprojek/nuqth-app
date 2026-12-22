{{-- Kop sekolah rapor formal. --}}
@php $sk = $b['sekolah']; @endphp
<x-pdf.kop :logo="$pondok['logo'] ?? null" :atas="$sk['yayasan']" :nama="mb_strtoupper($sk['nama'])" :npsn="$sk['npsn']" :alamat="$sk['alamat_lengkap']" :kontak="$sk['kontak']" />
