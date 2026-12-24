@php [$kolom, $baris] = [2 => [1, 2], 4 => [2, 2], 8 => [2, 4]][$perHalaman]; @endphp
@include('dokumen.ujian._lembar', ['isi' => $peserta->all(), 'kolom' => $kolom, 'baris' => $baris, 'lebar' => 198 / $kolom, 'tinggi' => 280 / $baris, 'sel' => 'dokumen.ujian._sel-lisan'])
