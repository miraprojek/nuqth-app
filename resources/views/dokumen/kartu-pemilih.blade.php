{{-- Kartu pemilih e-voting, 15 per A4 (docs/STANDAR-PDF.md). Hanya pemilih yang belum memilih. --}}
@include('dokumen.ujian._lembar', ['judul' => 'Kartu Pemilih', 'isi' => $kartu, 'kolom' => 3, 'baris' => 5, 'lebar' => 66, 'tinggi' => 56, 'sel' => 'dokumen._sel-pemilih'])
