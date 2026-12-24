{{-- Satu kartu peserta 99 × 70 mm, dipakai kartu event (ber-QR) dan kartu CBT lama. $k: judul, acara, nomor, nama, nis, rombel, foto, qr?, kotak [[label, isi]], catatan. --}}
@php
    $lebarNo = $k['qr'] ? 46 : 70;
    $ptNo = round(min(14, $lebarNo * 2.835 / (0.62 * max(1, mb_strlen($k['nomor'])))), 1);
    $lebarKotak = 66 / count($k['kotak']);
@endphp
@include('dokumen.ujian._pita', ['judulPita' => $k['judul']])
<div class="p kecil" style="left: 3.5mm; top: 13.6mm; width: 92mm; white-space: nowrap">{{ \Illuminate\Support\Str::limit($k['acara'], 82) }}</div>
<div class="p" style="left: 3.5mm; top: 17.2mm; width: 19mm; height: 25.2mm; background: #C9A227"></div>
@if ($k['foto'])
    <img class="p" src="{{ $k['foto'] }}" alt="" style="left: 3.8mm; top: 17.5mm; width: 18.4mm; height: 24.6mm">
@else
    <div class="p" style="left: 3.8mm; top: 17.5mm; width: 18.4mm; height: 24.6mm; background: #E3F1EC"></div>
    <div class="p" style="left: 3.8mm; top: 26mm; width: 18.4mm; text-align: center; font-size: 17pt; font-weight: bold; line-height: 1; color: #0B5D4B">{{ \App\Support\Dokumen\MonogramPdf::inisial($k['nama']) }}</div>
@endif
<div class="p kode" style="left: 25mm; top: 17mm; width: {{ $lebarNo }}mm; font-size: {{ $ptNo }}pt; font-weight: bold; line-height: 1; color: #0B5D4B; white-space: nowrap">{{ $k['nomor'] }}</div>
<table class="p rinci" style="left: 25mm; top: 24mm; width: {{ $lebarNo }}mm">
    <tr><td colspan="2" style="font-size: {{ mb_strlen($k['nama']) > 28 ? 6.8 : 8 }}pt; font-weight: bold; padding-bottom: 1.2mm">{{ \Illuminate\Support\Str::limit($k['nama'], 52) }}</td></tr>
    <tr><td class="l">NIS</td><td>{{ $k['nis'] }}</td></tr>
    <tr><td class="l">Rombel</td><td>{{ \Illuminate\Support\Str::limit($k['rombel'], 26) }}</td></tr>
</table>
@if ($k['qr'])<img class="p" src="{{ $k['qr'] }}" alt="QR" style="left: 72mm; top: 16mm; width: 24.5mm; height: 24.5mm">@endif
@foreach ($k['kotak'] as $i => [$label, $isi])
    <div class="p" style="left: {{ 3.5 + $i * $lebarKotak }}mm; top: 44.6mm; width: {{ $lebarKotak - 1 }}mm; height: 12.4mm; background: #F3F5F4; border-top: .5mm solid #0B5D4B"></div>
    <div class="p kotak-l" style="left: {{ 4.7 + $i * $lebarKotak }}mm; top: 46.2mm; width: {{ $lebarKotak - 3 }}mm">{{ $label }}</div>
    <div class="p" style="left: {{ 4.7 + $i * $lebarKotak }}mm; top: 49.2mm; width: {{ $lebarKotak - 3 }}mm; font-size: {{ mb_strlen($isi) > 14 ? 6.2 : (mb_strlen($isi) > 8 ? 8 : 11) }}pt; font-weight: bold; line-height: 1.05">{{ \Illuminate\Support\Str::limit($isi, 32) }}</div>
@endforeach
<div class="p" style="left: 72mm; top: 44.6mm; width: 23.4mm; height: 20.4mm; border: .3mm solid #CBD5D1"></div>
<div class="p kotak-l" style="left: 72mm; top: 46mm; width: 24mm; text-align: center">Paraf panitia</div>
<div class="p kecil" style="left: 3.5mm; top: 59mm; width: 65mm">{{ $k['catatan'] }}</div>
