{{-- Label QR lapor kerusakan, 6 per A4 (docs/STANDAR-PDF.md). --}}
@include('dokumen.ujian._lembar', ['judul' => 'Label QR Lapor Kerusakan', 'isi' => $ruang, 'kolom' => 2, 'baris' => 3, 'lebar' => 99, 'tinggi' => 93, 'sel' => 'dokumen._sel-label-ruang'])
