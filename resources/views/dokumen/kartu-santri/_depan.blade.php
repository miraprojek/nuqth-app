{{-- Sisi depan. $luber (mm) = latar melewati garis potong di lembar A4 supaya tidak ada tepi putih; 0 di mode PVC. --}}
<div style="left: -{{ $luber }}mm; top: -{{ $luber }}mm; width: {{ 54 + 2 * $luber }}mm; height: {{ 47 + $luber }}mm; background: #073D31"></div>
<div style="left: 0; top: 0; width: 54mm; height: 46mm; overflow: hidden"><img src="{{ $pola }}" alt="" style="left: 0; top: 0; width: 54mm; height: 46mm"></div>
<div style="left: -{{ $luber }}mm; top: 46mm; width: {{ 54 + 2 * $luber }}mm; height: 34mm; background: #FBF8EF"></div>
<div style="left: -{{ $luber }}mm; top: 46mm; width: {{ 54 + 2 * $luber }}mm; height: .5mm; background: #C9A227"></div>
<img class="k-logo" src="{{ $k['logo'] }}" alt="">
<table class="k-kop"><tr><td>
    @if ($k['yayasan'])<span class="k-yayasan">{{ \Illuminate\Support\Str::limit($k['yayasan'], 44) }}</span><br>@endif
    <span class="k-lembaga">{{ \Illuminate\Support\Str::limit($k['lembaga'], 52) }}</span>
</td></tr></table>
<div class="k-label">KARTU IDENTITAS {{ mb_strtoupper(istilah('santri')) }}</div>
<div class="k-bingkai"></div>
<div class="k-foto"></div>
@if ($k['foto'])
    <img class="k-foto-isi" src="{{ $k['foto'] }}" alt="">
@else
    <div class="k-monogram"></div>
    <div class="k-inisial">{{ $k['inisial'] }}</div>
@endif
<table class="k-nama"><tr><td style="font-size: {{ $k['nama_pt'] }}pt">{{ $k['nama'] }}</td></tr></table>
<div class="k-nis"></div>
<div class="k-nis-teks">NIS {{ $k['nis'] }}</div>
<table class="k-data">
    <tr><td class="l">Unit</td><td style="white-space: nowrap; font-size: {{ mb_strlen($k['unit']) > 24 ? 4.4 : 5.6 }}pt">{{ \Illuminate\Support\Str::limit($k['unit'], 34) }}</td></tr>
    <tr><td class="l">Rombel</td><td>{{ \Illuminate\Support\Str::limit($k['rombel'], 34) }}</td></tr>
    <tr><td class="l">Angkatan</td><td>{{ $k['angkatan'] }}</td></tr>
</table>
<div style="left: -{{ $luber }}mm; top: 80mm; width: {{ 54 + 2 * $luber }}mm; height: {{ 5.58 + $luber }}mm; background: #0B5D4B"></div>
<div class="k-kaki-teks">{{ $k['aktif'] ? '✓ ' : '' }}{{ mb_strtoupper(istilah('santri').' '.$k['status']) }}</div>
