{{-- Kartu akses angket (Tahap 12E-1), 8 per halaman. Tanpa kata sandi dan token: santri masuk memakai akunnya sendiri. --}}
@include('dokumen.ujian._lembar', ['judul' => 'Kartu Akses Angket', 'isi' => $peserta, 'kolom' => 2, 'baris' => 4, 'lebar' => 99, 'tinggi' => 70, 'sel' => 'dokumen.potensi._sel-kartu'])
