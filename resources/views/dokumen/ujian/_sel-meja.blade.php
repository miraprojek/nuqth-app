@php $no = (string) $k->no_peserta; @endphp
@include('dokumen.ujian._pita', ['judulPita' => 'NOMOR MEJA'])
<div class="p" style="left: 3mm; top: 15mm; width: 36mm; height: 32mm; background: #EBF3F0; border: .4mm solid #0B5D4B"></div>
<div class="p" style="left: 3mm; top: 20.5mm; width: 36.8mm; text-align: center; font-size: 56pt; font-weight: bold; line-height: 1; color: #0B5D4B">{{ $k->kursi }}</div>
<div class="p" style="left: 43mm; top: 15mm; width: 53mm; font-size: 11pt; font-weight: bold; line-height: 1.05">{{ \Illuminate\Support\Str::limit($k->ruang->nama, 34) }}</div>
<div class="p kode" style="left: 43mm; top: 25.6mm; width: 53mm; font-size: {{ round(min(12, 53 * 2.835 / (0.62 * max(1, mb_strlen($no)))), 1) }}pt; font-weight: bold; line-height: 1; color: #0B5D4B; white-space: nowrap">{{ $no }}</div>
<div class="p" style="left: 43mm; top: 32mm; width: 53mm; font-size: {{ mb_strlen($k->santri->nama) > 26 ? 7.4 : 9 }}pt; font-weight: bold; line-height: 1.1">{{ \Illuminate\Support\Str::limit($k->santri->nama, 60) }}</div>
<div class="p" style="left: 43mm; top: 41mm; width: 53mm; font-size: 8pt; line-height: 1.1">{{ $k->kelas->nama }}</div>
<div class="p kecil" style="left: 3mm; top: 49.4mm; width: 93mm; white-space: nowrap">{{ \Illuminate\Support\Str::limit($event->nama, 84) }}</div>
