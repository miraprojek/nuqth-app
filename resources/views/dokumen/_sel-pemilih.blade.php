{{-- Satu kartu pemilih 66 × 56 mm. $k: nama, kelas, kode; $e evoting, $url halaman pemilihan. --}}
@include('dokumen.ujian._pita', ['judulPita' => 'KARTU PEMILIH'])
<div class="p kecil" style="left: 3.5mm; top: 13.8mm; width: 59mm; white-space: nowrap; color: #0B5D4B; font-weight: bold">{{ \Illuminate\Support\Str::limit($e->judul, 44) }}</div>
<div class="p" style="left: 3.5mm; top: 17.6mm; width: 59mm; font-size: {{ mb_strlen($k['nama']) > 26 ? 7.6 : 9.5 }}pt; font-weight: bold; line-height: 1.05">{{ \Illuminate\Support\Str::limit($k['nama'], 56) }}</div>
<div class="p kecil" style="left: 3.5mm; top: 25mm; width: 59mm">{{ $k['kelas'] }}</div>
<div class="p" style="left: 3.5mm; top: 29mm; width: 59mm; height: 10mm; background: #EBF3F0"></div>
<div class="p kode" style="left: 3.5mm; top: 31mm; width: 59mm; text-align: center; font-size: 16pt; font-weight: bold; line-height: 1; letter-spacing: 1.5pt; color: #0B5D4B; white-space: nowrap">{{ $k['kode'] }}</div>
<div class="p kecil" style="left: 3.5mm; top: 41.4mm; width: 59mm">Buka {{ $url }} lalu masukkan kode ini. Kode hanya berlaku satu kali dan pilihan Anda rahasia.</div>
