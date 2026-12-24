{{-- Kop resmi dari $kop = DokumenAkademik::kop($unitId); null = Pondok. --}}
<x-pdf.kop :logo="$kop['logo']" :logo-kanan="$kop['logo_yayasan']" :nama="$kop['lembaga']" :atas="$kop['yayasan']" :subjudul="$kop['subjudul']" :identitas="$kop['identitas_izin']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
