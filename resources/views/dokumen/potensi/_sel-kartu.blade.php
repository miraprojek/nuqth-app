{{-- Satu kartu akses angket 99 × 70 mm. $k: nama, nis, masuk (NISN), akun. --}}
@php
    $masuk = ! $k['akun'] ? 'Akun belum dibuat, hubungi admin' : ($k['masuk'] ? 'NISN '.$k['masuk'] : 'Email akun');
    $dibuka = ($sesi->mulai?->translatedFormat('j M Y H.i') ?? 'Sekarang').($sesi->selesai ? ' s.d. '.$sesi->selesai->translatedFormat('j M Y H.i') : '');
@endphp
@include('dokumen.ujian._pita', ['judulPita' => 'KARTU AKSES ANGKET'])
<div class="p" style="left: 4mm; top: 14.4mm; width: 91mm; font-size: 6.8pt; color: #5A6863; white-space: nowrap">{{ \Illuminate\Support\Str::limit($sesi->nama, 70) }}</div>
<div class="p" style="left: 4mm; top: 19.4mm; width: 59mm; font-size: {{ mb_strlen($k['nama']) > 28 ? 8 : 9.5 }}pt; font-weight: bold; line-height: 1.05">{{ \Illuminate\Support\Str::limit($k['nama'], 60) }}</div>
<table class="p rinci" style="left: 4mm; top: 28.4mm; width: 59mm">
    <tr><td class="l" style="width: 17mm">NIS</td><td>{{ $k['nis'] }}</td></tr>
    <tr><td class="l">Kelas</td><td>{{ $kelas->nama }}</td></tr>
    <tr><td class="l">Masuk pakai</td><td>{{ $masuk }}</td></tr>
    <tr><td class="l">Dibuka</td><td>{{ $dibuka }}</td></tr>
</table>
<img class="p" src="{{ $qr }}" alt="QR halaman angket" style="left: 66mm; top: 20mm; width: 29mm; height: 29mm">
<div class="p" style="left: 4mm; top: 56mm; width: 91mm; height: 9mm; background: #F3F5F4; border-top: .5mm solid #0B5D4B"></div>
<div class="p" style="left: 6mm; top: 59.2mm; width: 87mm; font-size: 6.8pt; line-height: 1.1">Pindai QR, lalu masuk dengan kata sandi akun Anda sendiri.</div>
