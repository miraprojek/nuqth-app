{{-- Label nomor meja (D-232): 10 per A4, urut ruang lalu kursi. --}}
@include('dokumen.ujian._lembar', ['isi' => $peserta->all(), 'kolom' => 2, 'baris' => 5, 'lebar' => 99, 'tinggi' => 56, 'sel' => 'dokumen.ujian._sel-meja'])
