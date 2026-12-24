{{-- Satu label ruang 99 × 93 mm. $k: nama, kode, gedung, qr, url. --}}
@include('dokumen.ujian._pita', ['judulPita' => 'ADA YANG RUSAK? LAPORKAN DI SINI'])
<div class="p" style="left: 4mm; top: 15mm; width: 91mm; text-align: center; font-size: {{ mb_strlen($k['nama']) > 24 ? 11 : 15 }}pt; font-weight: bold; line-height: 1.05">{{ \Illuminate\Support\Str::limit($k['nama'], 60) }}</div>
<div class="p" style="left: 4mm; top: 24.5mm; width: 91mm; text-align: center; font-size: 7.4pt; color: #5A6863">{{ $k['kode'] }}@if ($k['gedung']) · {{ $k['gedung'] }}@endif</div>
<img class="p" src="{{ $k['qr'] }}" alt="QR lapor kerusakan" style="left: 26.5mm; top: 29.5mm; width: 46mm; height: 46mm">
<div class="p" style="left: 4mm; top: 77.5mm; width: 91mm; text-align: center; font-size: 7.4pt; font-weight: bold">Pindai dengan kamera HP, boleh tanpa nama.</div>
<div class="p" style="left: 4mm; top: 82.5mm; width: 91mm; text-align: center; font-size: {{ round(min(7, 91 * 2.835 / (0.62 * mb_strlen($k['url']))), 1) }}pt; line-height: 1; color: #5A6863; white-space: nowrap">{{ $k['url'] }}</div>
